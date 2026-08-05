<?php
/**
 * Personel veri erişimi.
 *
 * @package KuaforRandevu\Repositories
 */

declare( strict_types = 1 );

namespace KuaforRandevu\Repositories;

use KuaforRandevu\Core\Installer;
use KuaforRandevu\Models\Staff;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Personel, yetkili hizmetler, haftalık mesai ve izin günleri.
 */
class StaffRepository extends AbstractRepository {

	/**
	 * Tablo son eki.
	 *
	 * @var string
	 */
	protected string $table_suffix = 'staff';

	/**
	 * Model sınıfı.
	 *
	 * @var class-string<\KuaforRandevu\Models\AbstractModel>
	 */
	protected string $model = Staff::class;

	/**
	 * Sıralanabilir sütunlar.
	 *
	 * @var string[]
	 */
	protected array $sortable = array( 'id', 'first_name', 'last_name', 'sort_order', 'created_at' );

	/**
	 * İstek ömrü boyunca geçerli önbellekler.
	 *
	 * Ay görünümü hesaplanırken aynı personelin mesaisi ve izinleri
	 * onlarca kez sorulur; bu önbellek sorgu sayısını sabitler.
	 *
	 * @var array<string, array<int, mixed>>
	 */
	private array $cache = array(
		'schedule'    => array(),
		'services'    => array(),
		'timeoff'     => array(),
	);

	/**
	 * Aktif personel listesi.
	 *
	 * @param int $branch_id Şube kimliği.
	 * @return Staff[]
	 */
	public function get_active( int $branch_id = 1 ): array {
		/** @var Staff[] $rows */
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
	 * Belirli bir hizmeti verebilen aktif personeli döndürür.
	 *
	 * @param int $service_id Hizmet kimliği.
	 * @return Staff[]
	 */
	public function get_by_service( int $service_id ): array {
		if ( $service_id <= 0 ) {
			return array();
		}

		$staff = $this->table();
		$pivot = Installer::table( 'staff_services' );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL
		$rows = $this->db->get_results(
			$this->db->prepare(
				"SELECT s.*, ss.price_override, ss.duration_override
				FROM {$staff} s
				INNER JOIN {$pivot} ss ON ss.staff_id = s.id
				WHERE ss.service_id = %d AND s.is_active = 1
				ORDER BY s.sort_order ASC, s.first_name ASC",
				$service_id
			),
			ARRAY_A
		);
		// phpcs:enable

		/** @var Staff[] $models */
		$models = $this->make_many( is_array( $rows ) ? $rows : array() );

		return $models;
	}

	/**
	 * Personelin yetkili olduğu hizmet kimlikleri.
	 *
	 * @param int $staff_id Personel kimliği.
	 * @return int[]
	 */
	public function get_service_ids( int $staff_id ): array {
		if ( isset( $this->cache['services'][ $staff_id ] ) ) {
			return $this->cache['services'][ $staff_id ];
		}

		$pivot = Installer::table( 'staff_services' );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL
		$ids = $this->db->get_col(
			$this->db->prepare( "SELECT service_id FROM {$pivot} WHERE staff_id = %d", $staff_id )
		);
		// phpcs:enable

		$this->cache['services'][ $staff_id ] = array_map( 'intval', is_array( $ids ) ? $ids : array() );

		return $this->cache['services'][ $staff_id ];
	}

	/**
	 * Personelin belirli bir hizmeti verme yetkisi var mı?
	 *
	 * @param int $staff_id   Personel kimliği.
	 * @param int $service_id Hizmet kimliği.
	 * @return bool
	 */
	public function can_perform( int $staff_id, int $service_id ): bool {
		return in_array( $service_id, $this->get_service_ids( $staff_id ), true );
	}

	/**
	 * Personel–hizmet eşleşmesindeki fiyat/süre istisnalarını döndürür.
	 *
	 * @param int $staff_id   Personel kimliği.
	 * @param int $service_id Hizmet kimliği.
	 * @return array{price_override: ?float, duration_override: ?int}|null
	 */
	public function get_service_override( int $staff_id, int $service_id ): ?array {
		$pivot = Installer::table( 'staff_services' );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL
		$row = $this->db->get_row(
			$this->db->prepare(
				"SELECT price_override, duration_override FROM {$pivot}
				WHERE staff_id = %d AND service_id = %d LIMIT 1",
				$staff_id,
				$service_id
			),
			ARRAY_A
		);
		// phpcs:enable

		if ( null === $row ) {
			return null;
		}

		return array(
			'price_override'    => null === $row['price_override'] ? null : (float) $row['price_override'],
			'duration_override' => null === $row['duration_override'] ? null : (int) $row['duration_override'],
		);
	}

	/**
	 * Personelin yetkili hizmetlerini yeniden yazar.
	 *
	 * @param int   $staff_id    Personel kimliği.
	 * @param int[] $service_ids Hizmet kimlikleri.
	 * @return void
	 */
	public function sync_services( int $staff_id, array $service_ids ): void {
		if ( $staff_id <= 0 ) {
			return;
		}

		$pivot = Installer::table( 'staff_services' );

		// Önbelleği geçersiz kıl: veri değişti.
		unset( $this->cache['services'][ $staff_id ] );

		$this->db->delete( $pivot, array( 'staff_id' => $staff_id ), array( '%d' ) );

		foreach ( array_unique( array_map( 'absint', $service_ids ) ) as $service_id ) {
			if ( $service_id <= 0 ) {
				continue;
			}

			$this->db->insert(
				$pivot,
				array(
					'staff_id'   => $staff_id,
					'service_id' => $service_id,
				),
				array( '%d', '%d' )
			);
		}
	}

	/**
	 * Personelin haftalık mesaisini döndürür.
	 *
	 * @param int $staff_id Personel kimliği.
	 * @return array<int, array<string, mixed>> Gün (0-6) => program.
	 */
	public function get_schedule( int $staff_id ): array {
		if ( isset( $this->cache['schedule'][ $staff_id ] ) ) {
			return $this->cache['schedule'][ $staff_id ];
		}

		$table = Installer::table( 'staff_schedules' );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL
		$rows = $this->db->get_results(
			$this->db->prepare( "SELECT * FROM {$table} WHERE staff_id = %d", $staff_id ),
			ARRAY_A
		);
		// phpcs:enable

		$schedule = array();

		foreach ( (array) $rows as $row ) {
			$schedule[ (int) $row['day_of_week'] ] = array(
				'is_working'  => (bool) (int) $row['is_working'],
				'start_time'  => substr( (string) $row['start_time'], 0, 5 ),
				'end_time'    => substr( (string) $row['end_time'], 0, 5 ),
				'break_start' => null === $row['break_start'] ? '' : substr( (string) $row['break_start'], 0, 5 ),
				'break_end'   => null === $row['break_end'] ? '' : substr( (string) $row['break_end'], 0, 5 ),
			);
		}

		$this->cache['schedule'][ $staff_id ] = $schedule;

		return $schedule;
	}

	/**
	 * Haftalık mesaiyi kaydeder.
	 *
	 * @param int                              $staff_id Personel kimliği.
	 * @param array<int, array<string, mixed>> $schedule Gün => program.
	 * @return void
	 */
	public function save_schedule( int $staff_id, array $schedule ): void {
		if ( $staff_id <= 0 ) {
			return;
		}

		$table = Installer::table( 'staff_schedules' );

		unset( $this->cache['schedule'][ $staff_id ] );

		for ( $day = 0; $day <= 6; $day++ ) {
			$config = $schedule[ $day ] ?? array();

			$data = array(
				'staff_id'    => $staff_id,
				'day_of_week' => $day,
				'is_working'  => ! empty( $config['is_working'] ) ? 1 : 0,
				'start_time'  => ! empty( $config['start_time'] ) ? $config['start_time'] . ':00' : '09:00:00',
				'end_time'    => ! empty( $config['end_time'] ) ? $config['end_time'] . ':00' : '19:00:00',
				'break_start' => ! empty( $config['break_start'] ) ? $config['break_start'] . ':00' : null,
				'break_end'   => ! empty( $config['break_end'] ) ? $config['break_end'] . ':00' : null,
			);

			// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL
			$existing = $this->db->get_var(
				$this->db->prepare(
					"SELECT id FROM {$table} WHERE staff_id = %d AND day_of_week = %d LIMIT 1",
					$staff_id,
					$day
				)
			);
			// phpcs:enable

			if ( null !== $existing ) {
				$this->db->update( $table, $data, array( 'id' => (int) $existing ) );
			} else {
				$this->db->insert( $table, $data );
			}
		}
	}

	/**
	 * Personelin izin aralıklarını döndürür.
	 *
	 * @param int    $staff_id Personel kimliği.
	 * @param string $from     Başlangıç filtresi (boş = tümü).
	 * @param string $to       Bitiş filtresi.
	 * @return array<int, array<string, mixed>>
	 */
	public function get_timeoff( int $staff_id, string $from = '', string $to = '' ): array {
		$table  = Installer::table( 'staff_timeoff' );
		$where  = array( 'staff_id = %d' );
		$values = array( $staff_id );

		if ( '' !== $from && '' !== $to ) {
			// Aralıkların kesişimi.
			$where[]  = 'start_date <= %s AND end_date >= %s';
			$values[] = $to;
			$values[] = $from;
		}

		$where_sql = implode( ' AND ', $where );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL
		$rows = $this->db->get_results(
			$this->db->prepare( "SELECT * FROM {$table} WHERE {$where_sql} ORDER BY start_date ASC", $values ),
			ARRAY_A
		);
		// phpcs:enable

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Personel belirtilen tarihte izinli mi?
	 *
	 * @param int    $staff_id Personel kimliği.
	 * @param string $date     Tarih (Y-m-d).
	 * @return bool
	 */
	public function is_on_leave( int $staff_id, string $date ): bool {
		foreach ( $this->get_cached_timeoff( $staff_id ) as $leave ) {
			// start_time boşsa izin tüm günü kapsar.
			if ( null !== $leave['start_time'] && '' !== $leave['start_time'] ) {
				continue;
			}

			if ( $date >= $leave['start_date'] && $date <= $leave['end_date'] ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Personelin tüm izin kayıtlarını önbellekli olarak döndürür.
	 *
	 * Ay görünümü hesaplanırken gün başına sorgu atılmasını engeller.
	 *
	 * @param int $staff_id Personel kimliği.
	 * @return array<int, array<string, mixed>>
	 */
	private function get_cached_timeoff( int $staff_id ): array {
		if ( isset( $this->cache['timeoff'][ $staff_id ] ) ) {
			return $this->cache['timeoff'][ $staff_id ];
		}

		$this->cache['timeoff'][ $staff_id ] = $this->get_timeoff( $staff_id );

		return $this->cache['timeoff'][ $staff_id ];
	}

	/**
	 * Belirtilen tarihteki kısmi izin aralıklarını döndürür.
	 *
	 * @param int    $staff_id Personel kimliği.
	 * @param string $date     Tarih.
	 * @return array<int, array{start: string, end: string}>
	 */
	public function get_partial_leaves( int $staff_id, string $date ): array {
		$out = array();

		foreach ( $this->get_cached_timeoff( $staff_id ) as $leave ) {
			if ( empty( $leave['start_time'] ) || empty( $leave['end_time'] ) ) {
				continue;
			}

			if ( $date < $leave['start_date'] || $date > $leave['end_date'] ) {
				continue;
			}

			$out[] = array(
				'start' => substr( (string) $leave['start_time'], 0, 5 ),
				'end'   => substr( (string) $leave['end_time'], 0, 5 ),
			);
		}

		return $out;
	}

	/**
	 * İzin kaydı ekler.
	 *
	 * @param array<string, mixed> $data Veri.
	 * @return int
	 */
	public function add_timeoff( array $data ): int {
		$data['created_at'] = current_time( 'mysql' );

		unset( $this->cache['timeoff'][ (int) ( $data['staff_id'] ?? 0 ) ] );

		$result = $this->db->insert( Installer::table( 'staff_timeoff' ), $data );

		return false === $result ? 0 : (int) $this->db->insert_id;
	}

	/**
	 * İzin kaydını siler.
	 *
	 * @param int $id       İzin kimliği.
	 * @param int $staff_id Personel kimliği (sahiplik doğrulaması).
	 * @return bool
	 */
	public function delete_timeoff( int $id, int $staff_id ): bool {
		unset( $this->cache['timeoff'][ $staff_id ] );

		$result = $this->db->delete(
			Installer::table( 'staff_timeoff' ),
			array(
				'id'       => $id,
				'staff_id' => $staff_id,
			),
			array( '%d', '%d' )
		);

		return false !== $result;
	}

	/**
	 * Personeli ve bağlı kayıtlarını siler.
	 *
	 * Randevular korunur (geçmiş raporlar bozulmasın diye); yalnızca
	 * personel pasife alınmalıdır. Bu metot yalnızca hiç randevusu
	 * olmayan personel için kullanılmalıdır.
	 *
	 * @param int $id Personel kimliği.
	 * @return bool
	 */
	public function delete( int $id ): bool {
		if ( $id <= 0 ) {
			return false;
		}

		$this->db->delete( Installer::table( 'staff_services' ), array( 'staff_id' => $id ), array( '%d' ) );
		$this->db->delete( Installer::table( 'staff_schedules' ), array( 'staff_id' => $id ), array( '%d' ) );
		$this->db->delete( Installer::table( 'staff_timeoff' ), array( 'staff_id' => $id ), array( '%d' ) );

		return parent::delete( $id );
	}

	/**
	 * Personelin randevusu var mı? (silme öncesi güvenlik kontrolü)
	 *
	 * @param int $staff_id Personel kimliği.
	 * @return bool
	 */
	public function has_appointments( int $staff_id ): bool {
		$table = Installer::table( 'appointments' );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL
		$found = $this->db->get_var(
			$this->db->prepare( "SELECT id FROM {$table} WHERE staff_id = %d LIMIT 1", $staff_id )
		);
		// phpcs:enable

		return null !== $found;
	}
}
