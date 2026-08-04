<?php
/**
 * Çalışma takvimi çözümleme.
 *
 * @package KuaforRandevu\Services
 */

declare( strict_types = 1 );

namespace KuaforRandevu\Services;

use KuaforRandevu\Repositories\BranchRepository;
use KuaforRandevu\Repositories\StaffRepository;
use KuaforRandevu\Support\DateTimeHelper;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Salon ve personel çalışma saatlerini kesiştirir.
 *
 * Bir personelin belirli bir gündeki gerçek çalışabilir aralığı,
 * salonun açık olduğu saatler ile personelin mesaisinin kesişimidir;
 * moladan ve kısmi izinlerden arta kalan parçalar döndürülür.
 */
final class ScheduleService {

	/**
	 * Şube deposu.
	 *
	 * @var BranchRepository
	 */
	private BranchRepository $branches;

	/**
	 * Personel deposu.
	 *
	 * @var StaffRepository
	 */
	private StaffRepository $staff;

	/**
	 * Tatil servisi.
	 *
	 * @var HolidayService
	 */
	private HolidayService $holidays;

	/**
	 * Kurucu.
	 *
	 * @param BranchRepository $branches Şube deposu.
	 * @param StaffRepository  $staff    Personel deposu.
	 * @param HolidayService   $holidays Tatil servisi.
	 */
	public function __construct( BranchRepository $branches, StaffRepository $staff, HolidayService $holidays ) {
		$this->branches = $branches;
		$this->staff    = $staff;
		$this->holidays = $holidays;
	}

	/**
	 * Salon belirtilen tarihte açık mı?
	 *
	 * @param string $date      Tarih (Y-m-d).
	 * @param int    $branch_id Şube kimliği.
	 * @return bool
	 */
	public function is_branch_open( string $date, int $branch_id = 1 ): bool {
		if ( $this->holidays->is_holiday( $date, $branch_id ) ) {
			return false;
		}

		$branch = $this->branches->get_or_default( $branch_id );
		$hours  = $branch->hours_for_day( DateTimeHelper::day_of_week( $date ) );

		return empty( $hours['closed'] );
	}

	/**
	 * Salonun belirtilen gündeki açılış-kapanış aralığı.
	 *
	 * @param string $date      Tarih.
	 * @param int    $branch_id Şube kimliği.
	 * @return array{open: int, close: int, breaks: array<int, array{0: int, 1: int}>}|null
	 *         Dakika cinsinden; kapalıysa null.
	 */
	public function get_branch_window( string $date, int $branch_id = 1 ): ?array {
		if ( ! $this->is_branch_open( $date, $branch_id ) ) {
			return null;
		}

		$branch = $this->branches->get_or_default( $branch_id );
		$hours  = $branch->hours_for_day( DateTimeHelper::day_of_week( $date ) );

		$open  = DateTimeHelper::time_to_minutes( (string) ( $hours['open'] ?? '09:00' ) );
		$close = DateTimeHelper::time_to_minutes( (string) ( $hours['close'] ?? '19:00' ) );

		if ( $close <= $open ) {
			return null;
		}

		$breaks = array();

		if ( ! empty( $hours['break_start'] ) && ! empty( $hours['break_end'] ) ) {
			$breaks[] = array(
				DateTimeHelper::time_to_minutes( (string) $hours['break_start'] ),
				DateTimeHelper::time_to_minutes( (string) $hours['break_end'] ),
			);
		}

		return array(
			'open'   => $open,
			'close'  => $close,
			'breaks' => $breaks,
		);
	}

	/**
	 * Personelin belirtilen gündeki çalışabilir aralıklarını döndürür.
	 *
	 * @param int    $staff_id  Personel kimliği.
	 * @param string $date      Tarih (Y-m-d).
	 * @param int    $branch_id Şube kimliği.
	 * @return array<int, array{0: int, 1: int}> Dakika cinsinden [başlangıç, bitiş] çiftleri.
	 */
	public function get_working_windows( int $staff_id, string $date, int $branch_id = 1 ): array {
		$branch_window = $this->get_branch_window( $date, $branch_id );

		if ( null === $branch_window ) {
			return array();
		}

		// Personel o gün tamamen izinliyse hiç aralık yok.
		if ( $this->staff->is_on_leave( $staff_id, $date ) ) {
			return array();
		}

		$schedule = $this->staff->get_schedule( $staff_id );
		$day      = DateTimeHelper::day_of_week( $date );
		$config   = $schedule[ $day ] ?? null;

		/*
		 * Personel için o güne ait mesai kaydı yoksa çalışmadığı kabul
		 * edilir. "Kayıt yoksa çalışıyor" varsayımı istem dışı randevu
		 * alınmasına yol açardı.
		 */
		if ( null === $config || empty( $config['is_working'] ) ) {
			return array();
		}

		$start = DateTimeHelper::time_to_minutes( (string) $config['start_time'] );
		$end   = DateTimeHelper::time_to_minutes( (string) $config['end_time'] );

		// Salon saatleriyle kesiştir.
		$start = max( $start, $branch_window['open'] );
		$end   = min( $end, $branch_window['close'] );

		if ( $end <= $start ) {
			return array();
		}

		$windows = array( array( $start, $end ) );

		// Salon molası.
		foreach ( $branch_window['breaks'] as $break ) {
			$windows = $this->subtract( $windows, $break[0], $break[1] );
		}

		// Personel molası.
		if ( ! empty( $config['break_start'] ) && ! empty( $config['break_end'] ) ) {
			$windows = $this->subtract(
				$windows,
				DateTimeHelper::time_to_minutes( (string) $config['break_start'] ),
				DateTimeHelper::time_to_minutes( (string) $config['break_end'] )
			);
		}

		// Kısmi izinler (örn. 14:00-16:00 doktor randevusu).
		foreach ( $this->staff->get_partial_leaves( $staff_id, $date ) as $leave ) {
			$windows = $this->subtract(
				$windows,
				DateTimeHelper::time_to_minutes( $leave['start'] ),
				DateTimeHelper::time_to_minutes( $leave['end'] )
			);
		}

		/**
		 * Personelin çalışma aralıklarını değiştirir.
		 *
		 * @param array<int, array{0: int, 1: int}> $windows  Aralıklar.
		 * @param int                               $staff_id Personel kimliği.
		 * @param string                            $date     Tarih.
		 */
		return apply_filters( 'kfr_staff_working_windows', array_values( $windows ), $staff_id, $date );
	}

	/**
	 * Personelin o günkü toplam çalışma dakikası (doluluk oranı hesabı).
	 *
	 * @param int    $staff_id  Personel kimliği.
	 * @param string $date      Tarih.
	 * @param int    $branch_id Şube kimliği.
	 * @return int
	 */
	public function get_capacity_minutes( int $staff_id, string $date, int $branch_id = 1 ): int {
		$total = 0;

		foreach ( $this->get_working_windows( $staff_id, $date, $branch_id ) as $window ) {
			$total += $window[1] - $window[0];
		}

		return $total;
	}

	/**
	 * Bir aralık kümesinden verilen aralığı çıkarır.
	 *
	 * Örnek: [[540, 1140]] kümesinden 720-780 çıkarılırsa
	 * [[540, 720], [780, 1140]] döner.
	 *
	 * @param array<int, array{0: int, 1: int}> $windows Aralıklar.
	 * @param int                               $start   Çıkarılacak başlangıç.
	 * @param int                               $end     Çıkarılacak bitiş.
	 * @return array<int, array{0: int, 1: int}>
	 */
	private function subtract( array $windows, int $start, int $end ): array {
		if ( $end <= $start ) {
			return $windows;
		}

		$result = array();

		foreach ( $windows as $window ) {
			[ $w_start, $w_end ] = $window;

			// Kesişim yoksa aralık aynen korunur.
			if ( $end <= $w_start || $start >= $w_end ) {
				$result[] = $window;
				continue;
			}

			// Soldaki artık.
			if ( $start > $w_start ) {
				$result[] = array( $w_start, min( $start, $w_end ) );
			}

			// Sağdaki artık.
			if ( $end < $w_end ) {
				$result[] = array( max( $end, $w_start ), $w_end );
			}
		}

		return $result;
	}
}
