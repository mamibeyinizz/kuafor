<?php
/**
 * Müşteri veri erişimi.
 *
 * @package KuaforRandevu\Repositories
 */

declare( strict_types = 1 );

namespace KuaforRandevu\Repositories;

use KuaforRandevu\Core\Installer;
use KuaforRandevu\Models\Customer;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Müşteri sorguları ve istatistik güncellemeleri.
 */
class CustomerRepository extends AbstractRepository {

	/**
	 * Tablo son eki.
	 *
	 * @var string
	 */
	protected string $table_suffix = 'customers';

	/**
	 * Model sınıfı.
	 *
	 * @var class-string<\KuaforRandevu\Models\AbstractModel>
	 */
	protected string $model = Customer::class;

	/**
	 * Sıralanabilir sütunlar.
	 *
	 * @var string[]
	 */
	protected array $sortable = array(
		'id',
		'first_name',
		'last_name',
		'total_appointments',
		'total_spent',
		'last_appointment_at',
		'created_at',
	);

	/**
	 * Telefona göre müşteri bulur.
	 *
	 * Telefon doğal anahtardır: aynı şubede aynı numara tek müşteridir.
	 *
	 * @param string $phone     Normalleştirilmiş telefon.
	 * @param int    $branch_id Şube kimliği.
	 * @return Customer|null
	 */
	public function find_by_phone( string $phone, int $branch_id = 1 ): ?Customer {
		if ( '' === $phone ) {
			return null;
		}

		$model = $this->find_by(
			array(
				'phone'     => $phone,
				'branch_id' => $branch_id,
			)
		);

		return $model instanceof Customer ? $model : null;
	}

	/**
	 * Arama destekli sayfalanmış müşteri listesi.
	 *
	 * @param array<string, mixed> $args Filtreler.
	 * @return array{items: array<int, array<string, mixed>>, total: int, pages: int, page: int}
	 */
	public function search( array $args ): array {
		$defaults = array(
			'search'     => '',
			'branch_id'  => 1,
			'is_blocked' => null,
			'page'       => 1,
			'per_page'   => 20,
			'order_by'   => 'last_appointment_at',
			'order'      => 'DESC',
		);

		$args = wp_parse_args( $args, $defaults );

		$table  = $this->table();
		$where  = array( 'branch_id = %d' );
		$values = array( (int) $args['branch_id'] );

		if ( '' !== $args['search'] ) {
			$like    = '%' . $this->db->esc_like( (string) $args['search'] ) . '%';
			$where[] = '(first_name LIKE %s OR last_name LIKE %s OR phone LIKE %s OR email LIKE %s
				OR CONCAT(first_name, " ", last_name) LIKE %s)';
			array_push( $values, $like, $like, $like, $like, $like );
		}

		if ( null !== $args['is_blocked'] ) {
			$where[]  = 'is_blocked = %d';
			$values[] = (int) $args['is_blocked'];
		}

		$where_sql = implode( ' AND ', $where );
		$order_by  = $this->safe_column( (string) $args['order_by'] );
		$order     = $this->safe_order( (string) $args['order'] );

		$page     = max( 1, (int) $args['page'] );
		$per_page = max( 1, min( 200, (int) $args['per_page'] ) );
		$offset   = ( $page - 1 ) * $per_page;

		$select_values = array_merge( $values, array( $per_page, $offset ) );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL
		$rows = $this->db->get_results(
			$this->db->prepare(
				"SELECT * FROM {$table} WHERE {$where_sql}
				ORDER BY {$order_by} {$order} LIMIT %d OFFSET %d",
				$select_values
			),
			ARRAY_A
		);

		$total = (int) $this->db->get_var(
			$this->db->prepare( "SELECT COUNT(*) FROM {$table} WHERE {$where_sql}", $values )
		);
		// phpcs:enable

		return array(
			'items' => is_array( $rows ) ? $rows : array(),
			'total' => $total,
			'pages' => (int) ceil( $total / $per_page ),
			'page'  => $page,
		);
	}

	/**
	 * Müşteri istatistiklerini randevu tablosundan yeniden hesaplar.
	 *
	 * Sayaçları artırmak yerine yeniden hesaplamak, elle yapılan
	 * düzenlemelerden sonra da tutarlılığı garanti eder.
	 *
	 * @param int $customer_id Müşteri kimliği.
	 * @return void
	 */
	public function refresh_stats( int $customer_id ): void {
		if ( $customer_id <= 0 ) {
			return;
		}

		$appointments = Installer::table( 'appointments' );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL
		$stats = $this->db->get_row(
			$this->db->prepare(
				"SELECT
					COUNT(*) AS total,
					SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) AS completed,
					SUM(CASE WHEN status IN ('cancelled','rejected') THEN 1 ELSE 0 END) AS cancelled,
					SUM(CASE WHEN status = 'no_show' THEN 1 ELSE 0 END) AS no_show,
					SUM(CASE WHEN status = 'completed' THEN price ELSE 0 END) AS spent,
					MAX(start_datetime) AS last_at
				FROM {$appointments}
				WHERE customer_id = %d",
				$customer_id
			),
			ARRAY_A
		);
		// phpcs:enable

		if ( null === $stats ) {
			return;
		}

		$this->update(
			$customer_id,
			array(
				'total_appointments'     => (int) $stats['total'],
				'completed_appointments' => (int) $stats['completed'],
				'cancelled_appointments' => (int) $stats['cancelled'],
				'no_show_count'          => (int) $stats['no_show'],
				'total_spent'            => (float) $stats['spent'],
				'last_appointment_at'    => $stats['last_at'] ?? null,
			)
		);
	}

	/**
	 * Müşteriyi kara listeye alır veya çıkarır.
	 *
	 * @param int  $customer_id Müşteri kimliği.
	 * @param bool $blocked     Engellensin mi?
	 * @return bool
	 */
	public function set_blocked( int $customer_id, bool $blocked ): bool {
		return $this->update( $customer_id, array( 'is_blocked' => $blocked ? 1 : 0 ) );
	}

	/**
	 * Belirtilen aralıkta yeni ve tekrar eden müşteri sayısı (rapor).
	 *
	 * @param string $from Başlangıç tarihi.
	 * @param string $to   Bitiş tarihi.
	 * @return array{new: int, returning: int}
	 */
	public function count_new_vs_returning( string $from, string $to ): array {
		$table        = $this->table();
		$appointments = Installer::table( 'appointments' );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL
		$new = (int) $this->db->get_var(
			$this->db->prepare(
				"SELECT COUNT(*) FROM {$table} WHERE DATE(created_at) BETWEEN %s AND %s",
				$from,
				$to
			)
		);

		$active = (int) $this->db->get_var(
			$this->db->prepare(
				"SELECT COUNT(DISTINCT customer_id) FROM {$appointments}
				WHERE appointment_date BETWEEN %s AND %s AND status NOT IN ('cancelled','rejected')",
				$from,
				$to
			)
		);
		// phpcs:enable

		return array(
			'new'       => $new,
			'returning' => max( 0, $active - $new ),
		);
	}

	/**
	 * En sadık müşteriler.
	 *
	 * @param int $limit Azami kayıt.
	 * @return array<int, array<string, mixed>>
	 */
	public function get_top_customers( int $limit = 10 ): array {
		$table = $this->table();

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL
		$rows = $this->db->get_results(
			$this->db->prepare(
				"SELECT id, first_name, last_name, phone, total_appointments, total_spent
				FROM {$table}
				WHERE total_appointments > 0
				ORDER BY total_spent DESC, total_appointments DESC
				LIMIT %d",
				$limit
			),
			ARRAY_A
		);
		// phpcs:enable

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Müşteriyi ve notlarını siler.
	 *
	 * @param int $id Müşteri kimliği.
	 * @return bool
	 */
	public function delete( int $id ): bool {
		if ( $id <= 0 ) {
			return false;
		}

		$this->db->delete( Installer::table( 'customer_notes' ), array( 'customer_id' => $id ), array( '%d' ) );

		return parent::delete( $id );
	}
}
