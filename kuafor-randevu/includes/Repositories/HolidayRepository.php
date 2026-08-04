<?php
/**
 * Tatil günü veri erişimi.
 *
 * @package KuaforRandevu\Repositories
 */

declare( strict_types = 1 );

namespace KuaforRandevu\Repositories;

use KuaforRandevu\Models\Holiday;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Salon tatilleri ve resmi tatiller.
 */
class HolidayRepository extends AbstractRepository {

	/**
	 * Tablo son eki.
	 *
	 * @var string
	 */
	protected string $table_suffix = 'holidays';

	/**
	 * Model sınıfı.
	 *
	 * @var class-string<\KuaforRandevu\Models\AbstractModel>
	 */
	protected string $model = Holiday::class;

	/**
	 * Sıralanabilir sütunlar.
	 *
	 * @var string[]
	 */
	protected array $sortable = array( 'id', 'date', 'title' );

	/**
	 * Belirtilen tarih tatil mi?
	 *
	 * Hem sabit tarihli hem de her yıl tekrar eden kayıtları denetler.
	 *
	 * @param string $date      Tarih (Y-m-d).
	 * @param int    $branch_id Şube kimliği.
	 * @return bool
	 */
	public function is_holiday( string $date, int $branch_id = 1 ): bool {
		$table    = $this->table();
		$month_day = substr( $date, 5 ); // MM-DD.

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL
		$found = $this->db->get_var(
			$this->db->prepare(
				"SELECT id FROM {$table}
				WHERE branch_id = %d
				  AND (
					( is_recurring = 0 AND %s BETWEEN date AND COALESCE(NULLIF(end_date, '0000-00-00'), date) )
					OR
					( is_recurring = 1 AND %s BETWEEN DATE_FORMAT(date, '%%m-%%d')
						AND DATE_FORMAT(COALESCE(NULLIF(end_date, '0000-00-00'), date), '%%m-%%d') )
				  )
				LIMIT 1",
				$branch_id,
				$date,
				$month_day
			)
		);
		// phpcs:enable

		return null !== $found;
	}

	/**
	 * Bir aralıktaki tüm tatil tarihlerini düz liste olarak döndürür.
	 *
	 * Takvimin ay görünümünü boyamak için tek sorguda çalışır.
	 *
	 * @param string $from      Başlangıç (Y-m-d).
	 * @param string $to        Bitiş (Y-m-d).
	 * @param int    $branch_id Şube kimliği.
	 * @return array<string, string> Tarih => başlık.
	 */
	public function get_dates_in_range( string $from, string $to, int $branch_id = 1 ): array {
		/** @var Holiday[] $holidays */
		$holidays = $this->all( array( 'branch_id' => $branch_id ), 'date', 'ASC' );

		$dates = array();
		$start = strtotime( $from );
		$end   = strtotime( $to );

		if ( false === $start || false === $end || $start > $end ) {
			return array();
		}

		for ( $ts = $start; $ts <= $end; $ts += DAY_IN_SECONDS ) {
			$date = gmdate( 'Y-m-d', $ts );

			foreach ( $holidays as $holiday ) {
				if ( $holiday->covers( $date ) ) {
					$dates[ $date ] = (string) $holiday->get( 'title' );
					break;
				}
			}
		}

		return $dates;
	}

	/**
	 * Belirtilen tipteki tatilleri siler (resmi tatilleri tazelemek için).
	 *
	 * @param string $type      Tip.
	 * @param int    $branch_id Şube kimliği.
	 * @return int
	 */
	public function delete_by_type( string $type, int $branch_id = 1 ): int {
		return $this->delete_where(
			array(
				'type'      => $type,
				'branch_id' => $branch_id,
			)
		);
	}

	/**
	 * Yaklaşan tatiller.
	 *
	 * @param int $limit Azami kayıt.
	 * @return Holiday[]
	 */
	public function get_upcoming( int $limit = 5 ): array {
		$table = $this->table();
		$today = current_time( 'Y-m-d' );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL
		$rows = $this->db->get_results(
			$this->db->prepare(
				"SELECT * FROM {$table} WHERE date >= %s ORDER BY date ASC LIMIT %d",
				$today,
				$limit
			),
			ARRAY_A
		);
		// phpcs:enable

		/** @var Holiday[] $models */
		$models = $this->make_many( is_array( $rows ) ? $rows : array() );

		return $models;
	}
}
