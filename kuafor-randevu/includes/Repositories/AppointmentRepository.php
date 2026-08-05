<?php
/**
 * Randevu veri erişimi.
 *
 * @package KuaforRandevu\Repositories
 */

declare( strict_types = 1 );

namespace KuaforRandevu\Repositories;

use KuaforRandevu\Core\Installer;
use KuaforRandevu\Models\Appointment;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Randevu sorguları — çakışma denetimi, takvim ve rapor beslemeleri.
 */
class AppointmentRepository extends AbstractRepository {

	/**
	 * Tablo son eki.
	 *
	 * @var string
	 */
	protected string $table_suffix = 'appointments';

	/**
	 * Model sınıfı.
	 *
	 * @var class-string<\KuaforRandevu\Models\AbstractModel>
	 */
	protected string $model = Appointment::class;

	/**
	 * Sıralanabilir sütunlar.
	 *
	 * @var string[]
	 */
	protected array $sortable = array(
		'id',
		'appointment_date',
		'start_datetime',
		'created_at',
		'status',
		'price',
		'staff_id',
	);

	/**
	 * Takip koduna göre randevu bulur.
	 *
	 * @param string $code Takip kodu.
	 * @return Appointment|null
	 */
	public function find_by_reference( string $code ): ?Appointment {
		$model = $this->find_by( array( 'reference_code' => $code ) );

		return $model instanceof Appointment ? $model : null;
	}

	/**
	 * Belirli bir personel ve tarih için slotu meşgul eden randevuları döndürür.
	 *
	 * Beklemede olan randevular da dahildir: müşteri randevu oluşturduğu
	 * anda saat rezerve edilir.
	 *
	 * @param int    $staff_id Personel kimliği.
	 * @param string $date     Tarih (Y-m-d).
	 * @param int    $exclude  Hariç tutulacak randevu kimliği (düzenlemede).
	 * @return array<int, array{start_datetime: string, end_datetime: string}>
	 */
	public function get_blocking_intervals( int $staff_id, string $date, int $exclude = 0 ): array {
		$table    = $this->table();
		$statuses = Appointment::BLOCKING_STATUSES;

		$placeholders = implode( ', ', array_fill( 0, count( $statuses ), '%s' ) );
		$values       = array_merge( array( $staff_id, $date ), $statuses );

		$sql = "SELECT start_datetime, end_datetime
			FROM {$table}
			WHERE staff_id = %d
			  AND appointment_date = %s
			  AND status IN ({$placeholders})";

		if ( $exclude > 0 ) {
			$sql     .= ' AND id != %d';
			$values[] = $exclude;
		}

		$sql .= ' ORDER BY start_datetime ASC';

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL
		$rows = $this->db->get_results( $this->db->prepare( $sql, $values ), ARRAY_A );
		// phpcs:enable

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Bir tarih aralığındaki tüm meşgul aralıkları tek sorguda döndürür.
	 *
	 * Ay görünümü hesaplanırken gün gün sorgu atmak yerine kullanılır;
	 * 30 gün × N personel yerine tek sorgu yapılır.
	 *
	 * @param int[]  $staff_ids Personel kimlikleri.
	 * @param string $from      Başlangıç tarihi (Y-m-d).
	 * @param string $to        Bitiş tarihi (Y-m-d).
	 * @return array<string, array<int, array{start_datetime: string, end_datetime: string}>>
	 *         "staffId|date" => aralıklar.
	 */
	public function get_blocking_intervals_range( array $staff_ids, string $from, string $to ): array {
		$staff_ids = array_values( array_filter( array_map( 'absint', $staff_ids ) ) );

		if ( empty( $staff_ids ) ) {
			return array();
		}

		$table    = $this->table();
		$statuses = Appointment::BLOCKING_STATUSES;

		$staff_placeholders  = implode( ', ', array_fill( 0, count( $staff_ids ), '%d' ) );
		$status_placeholders = implode( ', ', array_fill( 0, count( $statuses ), '%s' ) );

		$values = array_merge( $staff_ids, array( $from, $to ), $statuses );

		$sql = "SELECT staff_id, appointment_date, start_datetime, end_datetime
			FROM {$table}
			WHERE staff_id IN ({$staff_placeholders})
			  AND appointment_date BETWEEN %s AND %s
			  AND status IN ({$status_placeholders})
			ORDER BY start_datetime ASC";

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL
		$rows = $this->db->get_results( $this->db->prepare( $sql, $values ), ARRAY_A );
		// phpcs:enable

		$grouped = array();

		foreach ( (array) $rows as $row ) {
			$key = (int) $row['staff_id'] . '|' . (string) $row['appointment_date'];

			$grouped[ $key ][] = array(
				'start_datetime' => (string) $row['start_datetime'],
				'end_datetime'   => (string) $row['end_datetime'],
			);
		}

		return $grouped;
	}

	/**
	 * Bir tarih aralığında personelin dolu olduğu günleri döndürür.
	 *
	 * Takvimde ay görünümünü boyamak için toplu sorgu — gün gün sorgu
	 * atmak yerine tek seferde çeker.
	 *
	 * @param int    $staff_id Personel kimliği (0 = tüm personel).
	 * @param string $from     Başlangıç tarihi.
	 * @param string $to       Bitiş tarihi.
	 * @return array<string, int> Tarih => dakika cinsinden dolu süre.
	 */
	public function get_busy_minutes_by_date( int $staff_id, string $from, string $to ): array {
		$table    = $this->table();
		$statuses = Appointment::BLOCKING_STATUSES;

		$placeholders = implode( ', ', array_fill( 0, count( $statuses ), '%s' ) );
		$values       = array( $from, $to );
		$staff_sql    = '';

		if ( $staff_id > 0 ) {
			$staff_sql = ' AND staff_id = %d';
			$values[]  = $staff_id;
		}

		$values = array_merge( $values, $statuses );

		$sql = "SELECT appointment_date, SUM(TIMESTAMPDIFF(MINUTE, start_datetime, end_datetime)) AS busy
			FROM {$table}
			WHERE appointment_date BETWEEN %s AND %s
			{$staff_sql}
			AND status IN ({$placeholders})
			GROUP BY appointment_date";

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL
		$rows = $this->db->get_results( $this->db->prepare( $sql, $values ), ARRAY_A );
		// phpcs:enable

		$out = array();

		foreach ( (array) $rows as $row ) {
			$out[ (string) $row['appointment_date'] ] = (int) $row['busy'];
		}

		return $out;
	}

	/**
	 * Aralık çakışması olup olmadığını satır kilidiyle denetler.
	 *
	 * ÖNEMLİ: Yalnızca açık bir transaction içinde çağrılmalıdır.
	 * `FOR UPDATE` eşzamanlı isteklerin aynı slotu okumasını serileştirir.
	 *
	 * @param int    $staff_id Personel kimliği.
	 * @param string $start    Başlangıç (Y-m-d H:i:s).
	 * @param string $end      Bitiş (Y-m-d H:i:s).
	 * @param int    $exclude  Hariç tutulacak randevu kimliği.
	 * @return bool Çakışma varsa true.
	 */
	public function has_conflict_for_update( int $staff_id, string $start, string $end, int $exclude = 0 ): bool {
		$table    = $this->table();
		$statuses = Appointment::BLOCKING_STATUSES;

		$placeholders = implode( ', ', array_fill( 0, count( $statuses ), '%s' ) );

		/*
		 * Çakışma koşulu: (yeni_baslangic < mevcut_bitis) VE (yeni_bitis > mevcut_baslangic).
		 * Sınırların eşit olduğu durum (bir randevu bitiminde diğerinin
		 * başlaması) çakışma sayılmaz.
		 */
		$sql = "SELECT id FROM {$table}
			WHERE staff_id = %d
			  AND status IN ({$placeholders})
			  AND start_datetime < %s
			  AND end_datetime > %s";

		$values = array_merge( array( $staff_id ), $statuses, array( $end, $start ) );

		if ( $exclude > 0 ) {
			$sql     .= ' AND id != %d';
			$values[] = $exclude;
		}

		$sql .= ' LIMIT 1 FOR UPDATE';

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL
		$found = $this->db->get_var( $this->db->prepare( $sql, $values ) );
		// phpcs:enable

		return null !== $found;
	}

	/**
	 * Filtrelenmiş, birleştirilmiş randevu listesi (yönetim paneli).
	 *
	 * @param array<string, mixed> $args Filtreler.
	 * @return array{items: array<int, array<string, mixed>>, total: int, pages: int, page: int}
	 */
	public function search( array $args ): array {
		$defaults = array(
			'status'     => '',
			'staff_id'   => 0,
			'service_id' => 0,
			'customer_id' => 0,
			'date_from'  => '',
			'date_to'    => '',
			'search'     => '',
			'page'       => 1,
			'per_page'   => 20,
			'order_by'   => 'start_datetime',
			'order'      => 'DESC',
		);

		$args = wp_parse_args( $args, $defaults );

		$appointments = $this->table();
		$customers    = Installer::table( 'customers' );

		$where  = array( '1 = 1' );
		$values = array();

		if ( '' !== $args['status'] && in_array( $args['status'], Appointment::statuses(), true ) ) {
			$where[]  = 'a.status = %s';
			$values[] = $args['status'];
		}

		foreach ( array( 'staff_id', 'service_id', 'customer_id' ) as $column ) {
			if ( (int) $args[ $column ] > 0 ) {
				$where[]  = "a.{$column} = %d";
				$values[] = (int) $args[ $column ];
			}
		}

		if ( '' !== $args['date_from'] ) {
			$where[]  = 'a.appointment_date >= %s';
			$values[] = $args['date_from'];
		}

		if ( '' !== $args['date_to'] ) {
			$where[]  = 'a.appointment_date <= %s';
			$values[] = $args['date_to'];
		}

		if ( '' !== $args['search'] ) {
			$like     = '%' . $this->db->esc_like( (string) $args['search'] ) . '%';
			$where[]  = '(a.reference_code LIKE %s OR c.first_name LIKE %s OR c.last_name LIKE %s
				OR c.phone LIKE %s OR CONCAT(c.first_name, " ", c.last_name) LIKE %s)';
			array_push( $values, $like, $like, $like, $like, $like );
		}

		$where_sql = implode( ' AND ', $where );

		// Sıralama sütunu beyaz listeden geçer.
		$order_by = $this->safe_column( (string) $args['order_by'] );
		$order    = $this->safe_order( (string) $args['order'] );

		$page     = max( 1, (int) $args['page'] );
		$per_page = max( 1, min( 200, (int) $args['per_page'] ) );
		$offset   = ( $page - 1 ) * $per_page;

		$select = "SELECT a.*,
				c.first_name AS customer_first_name,
				c.last_name AS customer_last_name,
				c.phone AS customer_phone,
				c.email AS customer_email,
				c.is_blocked AS customer_blocked,
				c.total_appointments AS customer_total
			FROM {$appointments} a
			LEFT JOIN {$customers} c ON c.id = a.customer_id
			WHERE {$where_sql}
			ORDER BY a.{$order_by} {$order}
			LIMIT %d OFFSET %d";

		$select_values = array_merge( $values, array( $per_page, $offset ) );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL
		$rows = $this->db->get_results( $this->db->prepare( $select, $select_values ), ARRAY_A );

		$total = (int) $this->db->get_var(
			$this->db->prepare(
				"SELECT COUNT(*) FROM {$appointments} a
				LEFT JOIN {$customers} c ON c.id = a.customer_id
				WHERE {$where_sql}",
				$values
			)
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
	 * Takvim görünümü için tarih aralığındaki randevular.
	 *
	 * @param string $from     Başlangıç tarihi (Y-m-d).
	 * @param string $to       Bitiş tarihi (Y-m-d).
	 * @param int    $staff_id Personel filtresi (0 = tümü).
	 * @return array<int, array<string, mixed>>
	 */
	public function get_for_calendar( string $from, string $to, int $staff_id = 0 ): array {
		$appointments = $this->table();
		$customers    = Installer::table( 'customers' );
		$staff        = Installer::table( 'staff' );

		$values    = array( $from, $to );
		$staff_sql = '';

		if ( $staff_id > 0 ) {
			$staff_sql = ' AND a.staff_id = %d';
			$values[]  = $staff_id;
		}

		$sql = "SELECT a.id, a.reference_code, a.appointment_date, a.start_time, a.end_time,
				a.start_datetime, a.end_datetime, a.duration, a.price, a.status,
				a.service_name, a.staff_id, a.service_id, a.customer_note,
				s.color AS staff_color,
				CONCAT(s.first_name, ' ', s.last_name) AS staff_full_name,
				CONCAT(c.first_name, ' ', c.last_name) AS customer_name,
				c.phone AS customer_phone
			FROM {$appointments} a
			LEFT JOIN {$customers} c ON c.id = a.customer_id
			LEFT JOIN {$staff} s ON s.id = a.staff_id
			WHERE a.appointment_date BETWEEN %s AND %s
			{$staff_sql}
			AND a.status NOT IN ('cancelled', 'rejected')
			ORDER BY a.start_datetime ASC";

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL
		$rows = $this->db->get_results( $this->db->prepare( $sql, $values ), ARRAY_A );
		// phpcs:enable

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Durum bazlı sayım.
	 *
	 * @param string $date_from Başlangıç (boş = sınırsız).
	 * @param string $date_to   Bitiş.
	 * @return array<string, int>
	 */
	public function count_by_status( string $date_from = '', string $date_to = '' ): array {
		$table  = $this->table();
		$where  = array( '1 = 1' );
		$values = array();

		if ( '' !== $date_from ) {
			$where[]  = 'appointment_date >= %s';
			$values[] = $date_from;
		}

		if ( '' !== $date_to ) {
			$where[]  = 'appointment_date <= %s';
			$values[] = $date_to;
		}

		$where_sql = implode( ' AND ', $where );
		$sql       = "SELECT status, COUNT(*) AS total FROM {$table} WHERE {$where_sql} GROUP BY status";

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL
		$rows = empty( $values )
			? $this->db->get_results( $sql, ARRAY_A )
			: $this->db->get_results( $this->db->prepare( $sql, $values ), ARRAY_A );
		// phpcs:enable

		$out = array_fill_keys( Appointment::statuses(), 0 );

		foreach ( (array) $rows as $row ) {
			$out[ (string) $row['status'] ] = (int) $row['total'];
		}

		return $out;
	}

	/**
	 * Bekleyen randevu sayısı (menü rozeti için).
	 *
	 * @return int
	 */
	public function count_pending(): int {
		return $this->count( array( 'status' => Appointment::STATUS_PENDING ) );
	}

	/**
	 * Bir müşterinin bekleyen randevu sayısı.
	 *
	 * Sahte toplu randevu gönderimini sınırlamak için kullanılır.
	 *
	 * @param int $customer_id Müşteri kimliği.
	 * @return int
	 */
	public function count_pending_for_customer( int $customer_id ): int {
		if ( $customer_id <= 0 ) {
			return 0;
		}

		$table = $this->table();

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL
		return (int) $this->db->get_var(
			$this->db->prepare(
				"SELECT COUNT(*) FROM {$table}
				WHERE customer_id = %d AND status = %s AND end_datetime >= %s",
				$customer_id,
				Appointment::STATUS_PENDING,
				current_time( 'mysql' )
			)
		);
		// phpcs:enable
	}

	/**
	 * Bir müşterinin randevu geçmişi.
	 *
	 * @param int $customer_id Müşteri kimliği.
	 * @param int $limit       Azami kayıt.
	 * @return array<int, array<string, mixed>>
	 */
	public function get_customer_history( int $customer_id, int $limit = 50 ): array {
		$table = $this->table();
		$staff = Installer::table( 'staff' );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL
		$rows = $this->db->get_results(
			$this->db->prepare(
				"SELECT a.*, CONCAT(s.first_name, ' ', s.last_name) AS staff_full_name
				FROM {$table} a
				LEFT JOIN {$staff} s ON s.id = a.staff_id
				WHERE a.customer_id = %d
				ORDER BY a.start_datetime DESC
				LIMIT %d",
				$customer_id,
				$limit
			),
			ARRAY_A
		);
		// phpcs:enable

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Bugünün programı.
	 *
	 * @param string $date Tarih (boş = bugün).
	 * @return array<int, array<string, mixed>>
	 */
	public function get_day_schedule( string $date = '' ): array {
		$date = '' !== $date ? $date : current_time( 'Y-m-d' );

		return $this->get_for_calendar( $date, $date );
	}

	/**
	 * Yaklaşan randevular.
	 *
	 * @param int $days  Kaç gün ileriye bakılacak.
	 * @param int $limit Azami kayıt.
	 * @return array<int, array<string, mixed>>
	 */
	public function get_upcoming( int $days = 7, int $limit = 10 ): array {
		$table = $this->table();
		$now   = current_time( 'mysql' );
		$until = gmdate( 'Y-m-d H:i:s', strtotime( $now . ' +' . max( 1, $days ) . ' days' ) );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL
		$rows = $this->db->get_results(
			$this->db->prepare(
				"SELECT * FROM {$table}
				WHERE start_datetime BETWEEN %s AND %s
				  AND status IN (%s, %s)
				ORDER BY start_datetime ASC
				LIMIT %d",
				$now,
				$until,
				Appointment::STATUS_PENDING,
				Appointment::STATUS_CONFIRMED,
				$limit
			),
			ARRAY_A
		);
		// phpcs:enable

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Son oluşturulan randevular (dashboard).
	 *
	 * @param int $limit Azami kayıt.
	 * @return array<int, array<string, mixed>>
	 */
	public function get_recent( int $limit = 10 ): array {
		return $this->search(
			array(
				'per_page' => $limit,
				'order_by' => 'created_at',
				'order'    => 'DESC',
			)
		)['items'];
	}

	/**
	 * Slot kilidini serbest bırakır veya yeniden kurar.
	 *
	 * Durum iptal/redde geçtiğinde slot_hash NULL yapılır; böylece saat
	 * yeniden seçilebilir hâle gelir.
	 *
	 * @param int         $id   Randevu kimliği.
	 * @param string|null $hash Yeni karma (null = serbest bırak).
	 * @return bool
	 */
	public function set_slot_hash( int $id, ?string $hash ): bool {
		$table = $this->table();

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL
		if ( null === $hash ) {
			$result = $this->db->query(
				$this->db->prepare( "UPDATE {$table} SET slot_hash = NULL WHERE id = %d", $id )
			);
		} else {
			$result = $this->db->query(
				$this->db->prepare( "UPDATE {$table} SET slot_hash = %s WHERE id = %d", $hash, $id )
			);
		}
		// phpcs:enable

		return false !== $result;
	}

	/**
	 * Geçmişte kalan onaylı randevuları otomatik tamamlar.
	 *
	 * @return int Etkilenen satır sayısı.
	 */
	public function auto_complete_past(): int {
		$table = $this->table();
		$now   = current_time( 'mysql' );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL
		$result = $this->db->query(
			$this->db->prepare(
				"UPDATE {$table}
				SET status = %s, completed_at = %s, updated_at = %s
				WHERE status = %s AND end_datetime < %s",
				Appointment::STATUS_COMPLETED,
				$now,
				$now,
				Appointment::STATUS_CONFIRMED,
				$now
			)
		);
		// phpcs:enable

		return false === $result ? 0 : (int) $result;
	}

	/**
	 * Geçmişte kalmış ama hiç onaylanmamış randevuların kilidini bırakır.
	 *
	 * @return int Etkilenen satır sayısı.
	 */
	public function expire_stale_pending(): int {
		$table = $this->table();
		$now   = current_time( 'mysql' );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL
		$result = $this->db->query(
			$this->db->prepare(
				"UPDATE {$table}
				SET status = %s, slot_hash = NULL, cancel_reason = %s, cancelled_at = %s, updated_at = %s
				WHERE status = %s AND end_datetime < %s",
				Appointment::STATUS_CANCELLED,
				__( 'Onaylanmadan süresi doldu', 'kuafor-randevu' ),
				$now,
				$now,
				Appointment::STATUS_PENDING,
				$now
			)
		);
		// phpcs:enable

		return false === $result ? 0 : (int) $result;
	}

	/**
	 * Eski okunmuş bildirimleri temizler.
	 *
	 * @param int $days Kaç günden eski kayıtlar silinsin.
	 * @return int
	 */
	public function purge_old_notifications( int $days = 365 ): int {
		$table  = Installer::table( 'notifications' );
		$cutoff = gmdate( 'Y-m-d H:i:s', strtotime( current_time( 'mysql' ) . ' -' . max( 1, $days ) . ' days' ) );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL
		$result = $this->db->query(
			$this->db->prepare( "DELETE FROM {$table} WHERE is_read = 1 AND created_at < %s", $cutoff )
		);
		// phpcs:enable

		return false === $result ? 0 : (int) $result;
	}

	/**
	 * Belirtilen tarih aralığında toplam ciro.
	 *
	 * @param string   $from     Başlangıç tarihi.
	 * @param string   $to       Bitiş tarihi.
	 * @param string[] $statuses Sayılacak durumlar.
	 * @return float
	 */
	public function sum_revenue( string $from, string $to, array $statuses = array( Appointment::STATUS_COMPLETED ) ): float {
		if ( empty( $statuses ) ) {
			return 0.0;
		}

		$table        = $this->table();
		$placeholders = implode( ', ', array_fill( 0, count( $statuses ), '%s' ) );
		$values       = array_merge( array( $from, $to ), $statuses );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL
		$total = $this->db->get_var(
			$this->db->prepare(
				"SELECT SUM(price) FROM {$table}
				WHERE appointment_date BETWEEN %s AND %s AND status IN ({$placeholders})",
				$values
			)
		);
		// phpcs:enable

		return null === $total ? 0.0 : (float) $total;
	}
}
