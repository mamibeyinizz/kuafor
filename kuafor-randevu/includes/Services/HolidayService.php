<?php
/**
 * Resmi tatil hesaplama.
 *
 * @package KuaforRandevu\Services
 */

declare( strict_types = 1 );

namespace KuaforRandevu\Services;

use KuaforRandevu\Models\Holiday;
use KuaforRandevu\Repositories\HolidayRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Türkiye resmi tatillerini üretir ve veritabanına aktarır.
 *
 * Sabit tarihli tatiller doğrudan hesaplanır. Dini bayramlar hicri
 * takvime bağlı olduğu için 2024-2030 aralığı için tablolanmıştır;
 * `kfr_official_holidays` filtresiyle genişletilebilir.
 */
final class HolidayService {

	/**
	 * Tatil deposu.
	 *
	 * @var HolidayRepository
	 */
	private HolidayRepository $repository;

	/**
	 * Kurucu.
	 *
	 * @param HolidayRepository $repository Tatil deposu.
	 */
	public function __construct( HolidayRepository $repository ) {
		$this->repository = $repository;
	}

	/**
	 * Sabit tarihli resmi tatiller (her yıl aynı gün).
	 *
	 * @return array<string, string> "MM-DD" => başlık.
	 */
	public static function fixed_holidays(): array {
		return array(
			'01-01' => __( 'Yılbaşı', 'kuafor-randevu' ),
			'04-23' => __( 'Ulusal Egemenlik ve Çocuk Bayramı', 'kuafor-randevu' ),
			'05-01' => __( 'Emek ve Dayanışma Günü', 'kuafor-randevu' ),
			'05-19' => __( 'Atatürk\'ü Anma, Gençlik ve Spor Bayramı', 'kuafor-randevu' ),
			'07-15' => __( 'Demokrasi ve Millî Birlik Günü', 'kuafor-randevu' ),
			'08-30' => __( 'Zafer Bayramı', 'kuafor-randevu' ),
			'10-29' => __( 'Cumhuriyet Bayramı', 'kuafor-randevu' ),
		);
	}

	/**
	 * Dini bayram tarihleri (hicri takvime bağlı, yıla göre değişir).
	 *
	 * Her giriş: [başlangıç Y-m-d, bitiş Y-m-d, başlık].
	 *
	 * @param int $year Yıl.
	 * @return array<int, array{0: string, 1: string, 2: string}>
	 */
	public static function religious_holidays( int $year ): array {
		$ramazan = __( 'Ramazan Bayramı', 'kuafor-randevu' );
		$kurban  = __( 'Kurban Bayramı', 'kuafor-randevu' );

		$table = array(
			2024 => array(
				array( '2024-04-10', '2024-04-12', $ramazan ),
				array( '2024-06-16', '2024-06-19', $kurban ),
			),
			2025 => array(
				array( '2025-03-30', '2025-04-01', $ramazan ),
				array( '2025-06-06', '2025-06-09', $kurban ),
			),
			2026 => array(
				array( '2026-03-20', '2026-03-22', $ramazan ),
				array( '2026-05-27', '2026-05-30', $kurban ),
			),
			2027 => array(
				array( '2027-03-09', '2027-03-11', $ramazan ),
				array( '2027-05-16', '2027-05-19', $kurban ),
			),
			2028 => array(
				array( '2028-02-26', '2028-02-28', $ramazan ),
				array( '2028-05-05', '2028-05-08', $kurban ),
			),
			2029 => array(
				array( '2029-02-14', '2029-02-16', $ramazan ),
				array( '2029-04-24', '2029-04-27', $kurban ),
			),
			2030 => array(
				array( '2030-02-04', '2030-02-06', $ramazan ),
				array( '2030-04-13', '2030-04-16', $kurban ),
			),
		);

		/**
		 * Resmi tatil listesini değiştirir.
		 *
		 * Dini bayram tarihleri Diyanet takvimine göre yıllık olarak
		 * güncellenir; bu filtre ile yeni yıllar eklenebilir.
		 *
		 * @param array<int, array{0: string, 1: string, 2: string}> $holidays Tatiller.
		 * @param int                                                $year     Yıl.
		 */
		return apply_filters( 'kfr_official_holidays', $table[ $year ] ?? array(), $year );
	}

	/**
	 * Belirtilen yıl aralığı için resmi tatilleri veritabanına aktarır.
	 *
	 * Mevcut resmi tatil kayıtları önce silinir; salonun kendi eklediği
	 * "custom" tatillere dokunulmaz.
	 *
	 * @param int $branch_id  Şube kimliği.
	 * @param int $year_count Kaç yıl ileriye üretilsin.
	 * @return int Eklenen kayıt sayısı.
	 */
	public function import_official( int $branch_id = 1, int $year_count = 3 ): int {
		$this->repository->delete_by_type( Holiday::TYPE_OFFICIAL, $branch_id );

		$added        = 0;
		$current_year = (int) current_time( 'Y' );

		// Sabit tarihliler her yıl tekrar ettiği için tek kayıt yeterli.
		foreach ( self::fixed_holidays() as $month_day => $title ) {
			$inserted = $this->repository->insert(
				array(
					'branch_id'    => $branch_id,
					'title'        => $title,
					'date'         => $current_year . '-' . $month_day,
					'end_date'     => null,
					'is_recurring' => 1,
					'type'         => Holiday::TYPE_OFFICIAL,
				)
			);

			if ( $inserted > 0 ) {
				++$added;
			}
		}

		// Dini bayramlar yıla özgüdür; tekrar etmez.
		for ( $i = 0; $i < max( 1, $year_count ); $i++ ) {
			foreach ( self::religious_holidays( $current_year + $i ) as $entry ) {
				$inserted = $this->repository->insert(
					array(
						'branch_id'    => $branch_id,
						'title'        => $entry[2],
						'date'         => $entry[0],
						'end_date'     => $entry[1],
						'is_recurring' => 0,
						'type'         => Holiday::TYPE_OFFICIAL,
					)
				);

				if ( $inserted > 0 ) {
					++$added;
				}
			}
		}

		return $added;
	}

	/**
	 * Tarih tatil mi?
	 *
	 * @param string $date      Tarih (Y-m-d).
	 * @param int    $branch_id Şube kimliği.
	 * @return bool
	 */
	public function is_holiday( string $date, int $branch_id = 1 ): bool {
		return $this->repository->is_holiday( $date, $branch_id );
	}
}
