<?php
/**
 * Hizmet veri erişimi.
 *
 * @package KuaforRandevu\Repositories
 */

declare( strict_types = 1 );

namespace KuaforRandevu\Repositories;

use KuaforRandevu\Core\Installer;
use KuaforRandevu\Models\Service;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Hizmet sorguları.
 */
class ServiceRepository extends AbstractRepository {

	/**
	 * Tablo son eki.
	 *
	 * @var string
	 */
	protected string $table_suffix = 'services';

	/**
	 * Model sınıfı.
	 *
	 * @var class-string<\KuaforRandevu\Models\AbstractModel>
	 */
	protected string $model = Service::class;

	/**
	 * Sıralanabilir sütunlar.
	 *
	 * @var string[]
	 */
	protected array $sortable = array( 'id', 'name', 'price', 'duration', 'sort_order', 'created_at' );

	/**
	 * Kategoriye ait aktif hizmetler.
	 *
	 * @param int $category_id Kategori kimliği.
	 * @return Service[]
	 */
	public function get_by_category( int $category_id ): array {
		/** @var Service[] $rows */
		$rows = $this->all(
			array(
				'category_id' => $category_id,
				'is_active'   => 1,
			),
			'sort_order',
			'ASC'
		);

		return $rows;
	}

	/**
	 * Tüm aktif hizmetler.
	 *
	 * @param int $branch_id Şube kimliği.
	 * @return Service[]
	 */
	public function get_active( int $branch_id = 1 ): array {
		/** @var Service[] $rows */
		$rows = $this->all(
			array(
				'branch_id' => $branch_id,
				'is_active' => 1,
			),
			'sort_order',
			'ASC'
		);

		return $rows;
	}

	/**
	 * Hizmetleri kategori bilgisiyle birlikte döndürür (yönetim listesi).
	 *
	 * @param int $branch_id Şube kimliği.
	 * @return array<int, array<string, mixed>>
	 */
	public function get_with_category( int $branch_id = 1 ): array {
		$services   = $this->table();
		$categories = Installer::table( 'categories' );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL
		$rows = $this->db->get_results(
			$this->db->prepare(
				"SELECT s.*, c.name AS category_name, c.color AS category_color
				FROM {$services} s
				LEFT JOIN {$categories} c ON c.id = s.category_id
				WHERE s.branch_id = %d
				ORDER BY c.sort_order ASC, s.sort_order ASC, s.name ASC",
				$branch_id
			),
			ARRAY_A
		);
		// phpcs:enable

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Kategoriye ait hizmet sayısı.
	 *
	 * @param int  $category_id Kategori kimliği.
	 * @param bool $active_only Yalnızca aktifler sayılsın mı?
	 * @return int
	 */
	public function count_by_category( int $category_id, bool $active_only = true ): int {
		$where = array( 'category_id' => $category_id );

		if ( $active_only ) {
			$where['is_active'] = 1;
		}

		return $this->count( $where );
	}

	/**
	 * Hizmeti ve bağlı personel eşleşmelerini siler.
	 *
	 * @param int $id Hizmet kimliği.
	 * @return bool
	 */
	public function delete( int $id ): bool {
		if ( $id <= 0 ) {
			return false;
		}

		$this->db->delete( Installer::table( 'staff_services' ), array( 'service_id' => $id ), array( '%d' ) );

		return parent::delete( $id );
	}

	/**
	 * Hizmetin randevusu var mı?
	 *
	 * @param int $service_id Hizmet kimliği.
	 * @return bool
	 */
	public function has_appointments( int $service_id ): bool {
		$table = Installer::table( 'appointments' );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL
		$found = $this->db->get_var(
			$this->db->prepare( "SELECT id FROM {$table} WHERE service_id = %d LIMIT 1", $service_id )
		);
		// phpcs:enable

		return null !== $found;
	}

	/**
	 * En çok tercih edilen hizmetler (rapor).
	 *
	 * @param string $from  Başlangıç tarihi.
	 * @param string $to    Bitiş tarihi.
	 * @param int    $limit Azami kayıt.
	 * @return array<int, array<string, mixed>>
	 */
	public function get_popular( string $from, string $to, int $limit = 10 ): array {
		$appointments = Installer::table( 'appointments' );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL
		$rows = $this->db->get_results(
			$this->db->prepare(
				"SELECT service_id, service_name, COUNT(*) AS total, SUM(price) AS revenue
				FROM {$appointments}
				WHERE appointment_date BETWEEN %s AND %s
				  AND status NOT IN ('cancelled', 'rejected')
				GROUP BY service_id, service_name
				ORDER BY total DESC
				LIMIT %d",
				$from,
				$to,
				$limit
			),
			ARRAY_A
		);
		// phpcs:enable

		return is_array( $rows ) ? $rows : array();
	}
}
