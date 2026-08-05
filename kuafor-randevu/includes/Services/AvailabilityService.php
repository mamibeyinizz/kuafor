<?php
/**
 * Müsaitlik ve slot üretimi.
 *
 * @package KuaforRandevu\Services
 */

declare( strict_types = 1 );

namespace KuaforRandevu\Services;

use KuaforRandevu\Models\Service;
use KuaforRandevu\Repositories\AppointmentRepository;
use KuaforRandevu\Repositories\ServiceRepository;
use KuaforRandevu\Repositories\StaffRepository;
use KuaforRandevu\Support\DateTimeHelper;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Hangi tarih ve saatlerin seçilebilir olduğunu hesaplar.
 *
 * Bu sınıf salt okunurdur: hiçbir yazma işlemi yapmaz. Randevu
 * oluşturma sırasındaki nihai doğrulama BookingService içinde,
 * transaction ve satır kilidiyle tekrar yapılır — buradaki sonuç
 * yalnızca kullanıcı arayüzünü besleyen bir öngörüdür.
 */
final class AvailabilityService {

	/**
	 * Ayar servisi.
	 *
	 * @var SettingsService
	 */
	private SettingsService $settings;

	/**
	 * Takvim servisi.
	 *
	 * @var ScheduleService
	 */
	private ScheduleService $schedule;

	/**
	 * Randevu deposu.
	 *
	 * @var AppointmentRepository
	 */
	private AppointmentRepository $appointments;

	/**
	 * Hizmet deposu.
	 *
	 * @var ServiceRepository
	 */
	private ServiceRepository $services;

	/**
	 * Personel deposu.
	 *
	 * @var StaffRepository
	 */
	private StaffRepository $staff;

	/**
	 * İstek ömrü boyunca geçerli meşgul aralık önbelleği.
	 *
	 * Anahtar: "staffId|date". Ay görünümü hesaplanırken tek toplu
	 * sorguyla doldurulur; böylece gün başına ayrı sorgu atılmaz.
	 *
	 * @var array<string, array<int, array{start_datetime: string, end_datetime: string}>>|null
	 */
	private ?array $interval_cache = null;

	/**
	 * Kurucu.
	 *
	 * @param SettingsService       $settings     Ayarlar.
	 * @param ScheduleService       $schedule     Takvim.
	 * @param AppointmentRepository $appointments Randevu deposu.
	 * @param ServiceRepository     $services     Hizmet deposu.
	 * @param StaffRepository       $staff        Personel deposu.
	 */
	public function __construct(
		SettingsService $settings,
		ScheduleService $schedule,
		AppointmentRepository $appointments,
		ServiceRepository $services,
		StaffRepository $staff
	) {
		$this->settings     = $settings;
		$this->schedule     = $schedule;
		$this->appointments = $appointments;
		$this->services     = $services;
		$this->staff        = $staff;
	}

	/**
	 * Randevu alınabilecek en erken tarih.
	 *
	 * @return string Y-m-d.
	 */
	public function get_min_date(): string {
		$rules = $this->settings->booking_rules();
		$lead  = max( 0, (int) ( $rules['min_lead_days'] ?? 1 ) );

		// "Aynı gün randevu alınamaz" kuralı en az 1 gün ileri iter.
		if ( empty( $rules['allow_same_day'] ) ) {
			$lead = max( 1, $lead );
		}

		return DateTimeHelper::now()->modify( '+' . $lead . ' days' )->format( DateTimeHelper::DATE_FORMAT );
	}

	/**
	 * Randevu alınabilecek en geç tarih.
	 *
	 * @return string Y-m-d.
	 */
	public function get_max_date(): string {
		$rules   = $this->settings->booking_rules();
		$advance = max( 1, (int) ( $rules['max_advance_days'] ?? 14 ) );

		return DateTimeHelper::now()->modify( '+' . $advance . ' days' )->format( DateTimeHelper::DATE_FORMAT );
	}

	/**
	 * Tarihin randevu kurallarına uygun olup olmadığını denetler.
	 *
	 * @param string $date Tarih (Y-m-d).
	 * @return array{allowed: bool, reason: string}
	 */
	public function check_date_rules( string $date ): array {
		if ( ! DateTimeHelper::is_valid_date( $date ) ) {
			return array(
				'allowed' => false,
				'reason'  => __( 'Geçersiz tarih.', 'kuafor-randevu' ),
			);
		}

		$today = DateTimeHelper::today();

		// Geçmiş tarihlere randevu oluşturulamaz.
		if ( $date < $today ) {
			return array(
				'allowed' => false,
				'reason'  => __( 'Geçmiş tarihlere randevu oluşturulamaz.', 'kuafor-randevu' ),
			);
		}

		$rules = $this->settings->booking_rules();

		// Aynı gün randevu yasağı.
		if ( $date === $today && empty( $rules['allow_same_day'] ) ) {
			return array(
				'allowed' => false,
				'reason'  => __( 'Aynı gün için randevu alınamaz.', 'kuafor-randevu' ),
			);
		}

		$min = $this->get_min_date();
		$max = $this->get_max_date();

		if ( $date < $min ) {
			return array(
				'allowed' => false,
				'reason'  => sprintf(
					/* translators: %d: gün sayısı */
					__( 'Randevular en az %d gün öncesinden alınmalıdır.', 'kuafor-randevu' ),
					max( 1, (int) ( $rules['min_lead_days'] ?? 1 ) )
				),
			);
		}

		if ( $date > $max ) {
			return array(
				'allowed' => false,
				'reason'  => sprintf(
					/* translators: %d: gün sayısı */
					__( 'En fazla %d gün sonrası için randevu alabilirsiniz.', 'kuafor-randevu' ),
					max( 1, (int) ( $rules['max_advance_days'] ?? 14 ) )
				),
			);
		}

		/**
		 * Tarih uygunluğunu geçersiz kılar.
		 *
		 * @param array{allowed: bool, reason: string} $result Sonuç.
		 * @param string                               $date   Tarih.
		 */
		return apply_filters(
			'kfr_is_date_bookable',
			array(
				'allowed' => true,
				'reason'  => '',
			),
			$date
		);
	}

	/**
	 * Bir ay içindeki uygun günleri döndürür.
	 *
	 * Takvimin ay görünümünü tek AJAX isteğiyle boyamak için kullanılır.
	 *
	 * @param int    $staff_id   Personel kimliği (0 = herhangi biri).
	 * @param int    $service_id Hizmet kimliği.
	 * @param string $month      Ay (Y-m).
	 * @return array<string, bool> Tarih => uygun mu.
	 */
	public function get_month_availability( int $staff_id, int $service_id, string $month ): array {
		$first = DateTimeHelper::create_from_format( $month . '-01' );

		if ( null === $first ) {
			return array();
		}

		$days   = (int) $first->format( 't' );
		$result = array();

		$min = $this->get_min_date();
		$max = $this->get_max_date();

		/*
		 * Ayın tamamındaki dolu aralıkları tek sorguda çek. Aksi hâlde
		 * her gün × her personel için ayrı sorgu atılırdı.
		 */
		$this->prime_interval_cache(
			$staff_id,
			$service_id,
			$first->format( 'Y-m-01' ),
			$first->format( 'Y-m-t' )
		);

		for ( $day = 1; $day <= $days; $day++ ) {
			$date = $first->setDate(
				(int) $first->format( 'Y' ),
				(int) $first->format( 'n' ),
				$day
			)->format( DateTimeHelper::DATE_FORMAT );

			// Kural dışındaki günler için pahalı slot hesabı yapılmaz.
			if ( $date < $min || $date > $max ) {
				$result[ $date ] = false;
				continue;
			}

			$rules = $this->check_date_rules( $date );

			if ( ! $rules['allowed'] ) {
				$result[ $date ] = false;
				continue;
			}

			$result[ $date ] = $this->has_any_slot( $staff_id, $service_id, $date );
		}

		$this->interval_cache = null;

		return $result;
	}

	/**
	 * Bir tarih aralığı için meşgul aralık önbelleğini doldurur.
	 *
	 * @param int    $staff_id   Personel kimliği (0 = hizmeti veren tüm personel).
	 * @param int    $service_id Hizmet kimliği.
	 * @param string $from       Başlangıç tarihi.
	 * @param string $to         Bitiş tarihi.
	 * @return void
	 */
	private function prime_interval_cache( int $staff_id, int $service_id, string $from, string $to ): void {
		$staff_ids = array();

		if ( $staff_id > 0 ) {
			$staff_ids[] = $staff_id;
		} else {
			foreach ( $this->staff->get_by_service( $service_id ) as $member ) {
				$staff_ids[] = $member->id();
			}
		}

		if ( empty( $staff_ids ) ) {
			$this->interval_cache = array();

			return;
		}

		$this->interval_cache = $this->appointments->get_blocking_intervals_range( $staff_ids, $from, $to );
	}

	/**
	 * Personelin belirli gündeki meşgul aralıklarını döndürür.
	 *
	 * Önbellek doluysa oradan okur, aksi hâlde tek günlük sorgu atar.
	 *
	 * @param int    $staff_id Personel kimliği.
	 * @param string $date     Tarih.
	 * @return array<int, array{start_datetime: string, end_datetime: string}>
	 */
	private function get_busy_intervals( int $staff_id, string $date ): array {
		if ( null !== $this->interval_cache ) {
			return $this->interval_cache[ $staff_id . '|' . $date ] ?? array();
		}

		return $this->appointments->get_blocking_intervals( $staff_id, $date, 0 );
	}

	/**
	 * O gün en az bir müsait slot var mı?
	 *
	 * @param int    $staff_id   Personel kimliği (0 = herhangi biri).
	 * @param int    $service_id Hizmet kimliği.
	 * @param string $date       Tarih.
	 * @return bool
	 */
	public function has_any_slot( int $staff_id, int $service_id, string $date ): bool {
		foreach ( $this->get_time_slots( $staff_id, $service_id, $date ) as $slot ) {
			if ( ! empty( $slot['available'] ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Bir gün için saat ızgarasını üretir.
	 *
	 * @param int    $staff_id   Personel kimliği (0 = tüm uygun personel birleşimi).
	 * @param int    $service_id Hizmet kimliği.
	 * @param string $date       Tarih (Y-m-d).
	 * @return array<int, array<string, mixed>> Slot listesi.
	 */
	public function get_time_slots( int $staff_id, int $service_id, string $date ): array {
		$service = $this->services->find( $service_id );

		if ( ! $service instanceof Service ) {
			return array();
		}

		$rules = $this->check_date_rules( $date );

		if ( ! $rules['allowed'] ) {
			return array();
		}

		// Personel seçilmediyse hizmeti verebilen tüm personelin birleşimi.
		$staff_ids = array();

		if ( $staff_id > 0 ) {
			$staff_ids[] = $staff_id;
		} else {
			foreach ( $this->staff->get_by_service( $service_id ) as $member ) {
				$staff_ids[] = $member->id();
			}
		}

		if ( empty( $staff_ids ) ) {
			return array();
		}

		$slots = array();

		foreach ( $staff_ids as $current_staff ) {
			foreach ( $this->build_slots_for_staff( (int) $current_staff, $service, $date ) as $time => $slot ) {
				/*
				 * Birden çok personel varsa: bir personelde müsaitse slot
				 * müsait sayılır; hangi personelin uygun olduğu da taşınır.
				 */
				if ( ! isset( $slots[ $time ] ) || ( ! $slots[ $time ]['available'] && $slot['available'] ) ) {
					$slots[ $time ] = $slot;
				}
			}
		}

		ksort( $slots );

		$output = array_values( $slots );

		/**
		 * Slot listesini değiştirir.
		 *
		 * @param array<int, array<string, mixed>> $output     Slotlar.
		 * @param string                           $date       Tarih.
		 * @param int                              $staff_id   Personel kimliği.
		 * @param int                              $service_id Hizmet kimliği.
		 */
		return apply_filters( 'kfr_available_slots', $output, $date, $staff_id, $service_id );
	}

	/**
	 * Tek bir personel için slotları üretir.
	 *
	 * @param int     $staff_id Personel kimliği.
	 * @param Service $service  Hizmet.
	 * @param string  $date     Tarih.
	 * @return array<string, array<string, mixed>> Saat => slot.
	 */
	private function build_slots_for_staff( int $staff_id, Service $service, string $date ): array {
		// Personelin bu hizmeti verme yetkisi yoksa slot üretilmez.
		if ( ! $this->staff->can_perform( $staff_id, $service->id() ) ) {
			return array();
		}

		$branch_id = $this->settings->branch_id();
		$windows   = $this->schedule->get_working_windows( $staff_id, $date, $branch_id );

		if ( empty( $windows ) ) {
			return array();
		}

		$override = $this->staff->get_service_override( $staff_id, $service->id() );
		$duration = ( null !== $override && null !== $override['duration_override'] )
			? (int) $override['duration_override']
			: (int) $service->get( 'duration', 30 );

		/**
		 * Hizmet süresini değiştirir (kampanya/paket modülleri için).
		 *
		 * @param int     $duration Dakika.
		 * @param Service $service  Hizmet.
		 * @param int     $staff_id Personel kimliği.
		 */
		$duration = max( 5, (int) apply_filters( 'kfr_service_duration', $duration, $service, $staff_id ) );

		$buffer_before = (int) $service->get( 'buffer_before', 0 );
		$buffer_after  = (int) $service->get( 'buffer_after', 0 );
		$blocked       = $duration + $buffer_before + $buffer_after;

		/**
		 * Slot adımını (dakika) değiştirir.
		 *
		 * @param int $interval Dakika.
		 */
		$interval = max( 5, (int) apply_filters( 'kfr_slot_interval', $this->settings->get_int( 'booking.slot_interval', 15 ) ) );

		// Mevcut randevuları dakika aralıklarına çevir.
		$busy = array();

		foreach ( $this->get_busy_intervals( $staff_id, $date ) as $interval_row ) {
			$busy[] = array(
				DateTimeHelper::time_to_minutes( substr( (string) $interval_row['start_datetime'], 11, 5 ) ),
				DateTimeHelper::time_to_minutes( substr( (string) $interval_row['end_datetime'], 11, 5 ) ),
			);
		}

		/*
		 * Bugün için geçmiş saatler kapatılır. Ayrıca "şu an + hazırlık
		 * payı" içindeki slotlar da seçilemez olmalıdır.
		 */
		$now_minutes = -1;

		if ( $date === DateTimeHelper::today() ) {
			$now         = DateTimeHelper::now();
			$now_minutes = ( (int) $now->format( 'G' ) * 60 ) + (int) $now->format( 'i' );
		}

		$slots = array();

		foreach ( $windows as $window ) {
			[ $window_start, $window_end ] = $window;

			for ( $start = $window_start; $start + $blocked <= $window_end; $start += $interval ) {
				$slot_start = $start + $buffer_before;
				$slot_end   = $slot_start + $duration;
				$block_end  = $start + $blocked;

				$time      = DateTimeHelper::minutes_to_time( $slot_start );
				$available = true;
				$reason    = '';

				if ( $slot_start <= $now_minutes ) {
					$available = false;
					$reason    = 'past';
				}

				// Mevcut randevularla çakışma (tamponlar dahil).
				if ( $available ) {
					foreach ( $busy as $busy_range ) {
						if ( $start < $busy_range[1] && $block_end > $busy_range[0] ) {
							$available = false;
							$reason    = 'booked';
							break;
						}
					}
				}

				$slots[ $time ] = array(
					'time'      => $time,
					'label'     => $time,
					'end'       => DateTimeHelper::minutes_to_time( $slot_end ),
					'staff_id'  => $staff_id,
					'available' => $available,
					'reason'    => $reason,
					'period'    => $this->period_of( $slot_start ),
				);
			}
		}

		return $slots;
	}

	/**
	 * Slotun gün içindeki dilimini döndürür (sabah/öğle/akşam gruplaması).
	 *
	 * @param int $minutes Gece yarısından itibaren dakika.
	 * @return string
	 */
	private function period_of( int $minutes ): string {
		if ( $minutes < 12 * 60 ) {
			return 'morning';
		}

		if ( $minutes < 17 * 60 ) {
			return 'afternoon';
		}

		return 'evening';
	}

	/**
	 * Sepetteki tüm hizmetlerin arka arkaya sığdığı saatleri döndürür.
	 *
	 * Her aday başlangıç saati için sepet kalemleri sırayla yerleştirilir
	 * ve her kalemin kendi personelinin o alt aralıkta müsait olup
	 * olmadığı denetlenir. Kalemlerden biri sığmıyorsa o başlangıç saati
	 * tamamen elenir.
	 *
	 * @param array<int, array<string, mixed>> $items Sepet kalemleri (CartService::build çıktısı).
	 * @param string                           $date  Tarih (Y-m-d).
	 * @return array<int, array<string, mixed>> Slot listesi.
	 */
	public function get_cart_time_slots( array $items, string $date ): array {
		if ( empty( $items ) ) {
			return array();
		}

		$rules = $this->check_date_rules( $date );

		if ( ! $rules['allowed'] ) {
			return array();
		}

		$branch_id = $this->settings->branch_id();

		/*
		 * Her kalem için aday personel listesi. "Fark etmez" (0)
		 * seçildiyse hizmeti verebilen tüm personel denenir.
		 */
		$candidates = array();

		foreach ( $items as $index => $item ) {
			$staff_id = (int) $item['staff_id'];

			if ( $staff_id > 0 ) {
				$candidates[ $index ] = array( $staff_id );
				continue;
			}

			$ids = array();

			foreach ( $this->staff->get_by_service( (int) $item['service_id'] ) as $member ) {
				$ids[] = $member->id();
			}

			if ( empty( $ids ) ) {
				return array();
			}

			$candidates[ $index ] = $ids;
		}

		// İlgili tüm personelin o güne ait meşgul aralıklarını tek seferde çek.
		$all_staff = array();

		foreach ( $candidates as $ids ) {
			foreach ( $ids as $id ) {
				$all_staff[ $id ] = true;
			}
		}

		$busy_map = $this->appointments->get_blocking_intervals_range(
			array_keys( $all_staff ),
			$date,
			$date
		);

		// Personel başına çalışma pencerelerini ve meşgul aralıkları hazırla.
		$windows = array();
		$busy    = array();

		foreach ( array_keys( $all_staff ) as $staff_id ) {
			$windows[ $staff_id ] = $this->schedule->get_working_windows( (int) $staff_id, $date, $branch_id );
			$busy[ $staff_id ]    = array();

			foreach ( $busy_map[ $staff_id . '|' . $date ] ?? array() as $row ) {
				$busy[ $staff_id ][] = array(
					DateTimeHelper::time_to_minutes( substr( (string) $row['start_datetime'], 11, 5 ) ),
					DateTimeHelper::time_to_minutes( substr( (string) $row['end_datetime'], 11, 5 ) ),
				);
			}
		}

		/**
		 * Slot adımı (dakika).
		 *
		 * @param int $interval Dakika.
		 */
		$interval = max( 5, (int) apply_filters( 'kfr_slot_interval', $this->settings->get_int( 'booking.slot_interval', 15 ) ) );

		// Bugün için geçmiş saatler kapatılır.
		$now_minutes = -1;

		if ( $date === DateTimeHelper::today() ) {
			$now         = DateTimeHelper::now();
			$now_minutes = ( (int) $now->format( 'G' ) * 60 ) + (int) $now->format( 'i' );
		}

		// Salonun o günkü açılış-kapanış aralığı tarama sınırıdır.
		$branch_window = $this->schedule->get_branch_window( $date, $branch_id );

		if ( null === $branch_window ) {
			return array();
		}

		$total = $this->cart_span( $items );
		$slots = array();

		for (
			$start = $branch_window['open'];
			$start + $total <= $branch_window['close'];
			$start += $interval
		) {
			$assignment = $this->assign_cart( $items, $candidates, $windows, $busy, $start );

			$time      = DateTimeHelper::minutes_to_time( $start );
			$available = ( null !== $assignment ) && $start > $now_minutes;

			$slots[] = array(
				'time'       => $time,
				'label'      => $time,
				'end'        => DateTimeHelper::minutes_to_time( $start + $total ),
				'available'  => $available,
				'reason'     => $available ? '' : ( $start <= $now_minutes ? 'past' : 'booked' ),
				'assignment' => $available ? $assignment : array(),
				'period'     => $this->period_of( $start ),
			);
		}

		/**
		 * Sepet slot listesini değiştirir.
		 *
		 * @param array<int, array<string, mixed>> $slots Slotlar.
		 * @param string                           $date  Tarih.
		 * @param array<int, array<string, mixed>> $items Sepet kalemleri.
		 */
		return apply_filters( 'kfr_cart_available_slots', $slots, $date, $items );
	}

	/**
	 * Sepetin takvimde kapladığı toplam süreyi döndürür.
	 *
	 * @param array<int, array<string, mixed>> $items Kalemler.
	 * @return int Dakika.
	 */
	private function cart_span( array $items ): int {
		$span = 0;
		$last = count( $items ) - 1;

		foreach ( $items as $index => $item ) {
			$span += (int) $item['duration'];

			if ( $index < $last ) {
				$span += (int) $item['buffer_after'];
			}
		}

		return $span;
	}

	/**
	 * Verilen başlangıç saati için sepete personel ataması dener.
	 *
	 * Kalemler sırayla yerleştirilir; her kalem kendi aday personelleri
	 * arasından o alt aralıkta müsait olan ilkine atanır. Aynı personel
	 * aynı sepette iki kez üst üste gelemez (kendi kendisiyle çakışma).
	 *
	 * @param array<int, array<string, mixed>>   $items      Kalemler.
	 * @param array<int, int[]>                  $candidates Kalem => aday personel.
	 * @param array<int, array<int, array{0:int,1:int}>> $windows Personel => çalışma pencereleri.
	 * @param array<int, array<int, array{0:int,1:int}>> $busy    Personel => meşgul aralıklar.
	 * @param int                                $start      Başlangıç (dakika).
	 * @return array<int, int>|null Kalem indeksi => personel kimliği; sığmıyorsa null.
	 */
	private function assign_cart(
		array $items,
		array $candidates,
		array $windows,
		array $busy,
		int $start
	): ?array {
		$assignment = array();

		// Bu sepette daha önce atanmış aralıklar (personel => aralıklar).
		$taken = array();
		$cursor = $start;

		foreach ( $items as $index => $item ) {
			$duration      = (int) $item['duration'];
			$buffer_before = (int) $item['buffer_before'];
			$buffer_after  = (int) $item['buffer_after'];

			$slot_start  = $cursor;
			$slot_end    = $cursor + $duration;
			$block_start = $slot_start - $buffer_before;
			$block_end   = $slot_end + $buffer_after;

			$chosen = null;

			foreach ( $candidates[ $index ] as $staff_id ) {
				$staff_id = (int) $staff_id;

				// Personelin çalışma penceresi bu aralığı kapsamalı.
				if ( ! $this->fits_in_windows( $windows[ $staff_id ] ?? array(), $block_start, $block_end ) ) {
					continue;
				}

				// Mevcut randevularla çakışmamalı.
				if ( $this->overlaps( $busy[ $staff_id ] ?? array(), $block_start, $block_end ) ) {
					continue;
				}

				// Aynı sepette daha önce atanan aralıklarla çakışmamalı.
				if ( $this->overlaps( $taken[ $staff_id ] ?? array(), $block_start, $block_end ) ) {
					continue;
				}

				$chosen = $staff_id;
				break;
			}

			if ( null === $chosen ) {
				return null;
			}

			$assignment[ $index ]  = $chosen;
			$taken[ $chosen ][]    = array( $block_start, $block_end );

			$cursor = $slot_end + $buffer_after;
		}

		return $assignment;
	}

	/**
	 * Aralığın çalışma pencerelerinden birine tamamen sığıp sığmadığı.
	 *
	 * @param array<int, array{0:int,1:int}> $windows Pencereler.
	 * @param int                            $start   Başlangıç.
	 * @param int                            $end     Bitiş.
	 * @return bool
	 */
	private function fits_in_windows( array $windows, int $start, int $end ): bool {
		foreach ( $windows as $window ) {
			if ( $start >= $window[0] && $end <= $window[1] ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Aralığın verilen aralıklardan biriyle çakışıp çakışmadığı.
	 *
	 * @param array<int, array{0:int,1:int}> $ranges Aralıklar.
	 * @param int                            $start  Başlangıç.
	 * @param int                            $end    Bitiş.
	 * @return bool
	 */
	private function overlaps( array $ranges, int $start, int $end ): bool {
		foreach ( $ranges as $range ) {
			if ( $start < $range[1] && $end > $range[0] ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Sepet için bir ayın uygun günlerini döndürür.
	 *
	 * @param array<int, array<string, mixed>> $items Sepet kalemleri.
	 * @param string                           $month Ay (Y-m).
	 * @return array<string, bool>
	 */
	public function get_cart_month_availability( array $items, string $month ): array {
		$first = DateTimeHelper::create_from_format( $month . '-01' );

		if ( null === $first || empty( $items ) ) {
			return array();
		}

		$days   = (int) $first->format( 't' );
		$result = array();
		$min    = $this->get_min_date();
		$max    = $this->get_max_date();

		for ( $day = 1; $day <= $days; $day++ ) {
			$date = $first->setDate(
				(int) $first->format( 'Y' ),
				(int) $first->format( 'n' ),
				$day
			)->format( DateTimeHelper::DATE_FORMAT );

			if ( $date < $min || $date > $max || ! $this->check_date_rules( $date )['allowed'] ) {
				$result[ $date ] = false;
				continue;
			}

			$found = false;

			foreach ( $this->get_cart_time_slots( $items, $date ) as $slot ) {
				if ( ! empty( $slot['available'] ) ) {
					$found = true;
					break;
				}
			}

			$result[ $date ] = $found;
		}

		return $result;
	}

	/**
	 * Belirli bir slotun hâlâ uygun olup olmadığını doğrular.
	 *
	 * Sihirbazın son adımında, kullanıcı formu doldururken slot başkası
	 * tarafından kapılmış olabilir; bu yüzden gönderim öncesi tekrar
	 * denetlenir.
	 *
	 * @param int    $staff_id   Personel kimliği.
	 * @param int    $service_id Hizmet kimliği.
	 * @param string $date       Tarih.
	 * @param string $time       Saat (H:i).
	 * @return bool
	 */
	public function is_slot_available( int $staff_id, int $service_id, string $date, string $time ): bool {
		foreach ( $this->get_time_slots( $staff_id, $service_id, $date ) as $slot ) {
			if ( $slot['time'] === $time ) {
				return ! empty( $slot['available'] );
			}
		}

		return false;
	}

	/**
	 * Slot için uygun ilk personeli seçer ("Fark etmez" seçeneği).
	 *
	 * @param int    $service_id Hizmet kimliği.
	 * @param string $date       Tarih.
	 * @param string $time       Saat.
	 * @return int Personel kimliği; bulunamazsa 0.
	 */
	public function find_available_staff( int $service_id, string $date, string $time ): int {
		foreach ( $this->staff->get_by_service( $service_id ) as $member ) {
			if ( $this->is_slot_available( $member->id(), $service_id, $date, $time ) ) {
				return $member->id();
			}
		}

		return 0;
	}

	/**
	 * Günlük doluluk oranını hesaplar.
	 *
	 * @param string $date Tarih.
	 * @return array{capacity: int, busy: int, rate: float}
	 */
	public function get_occupancy( string $date ): array {
		$branch_id = $this->settings->branch_id();
		$capacity  = 0;

		foreach ( $this->staff->get_active( $branch_id ) as $member ) {
			$capacity += $this->schedule->get_capacity_minutes( $member->id(), $date, $branch_id );
		}

		$busy_by_date = $this->appointments->get_busy_minutes_by_date( 0, $date, $date );
		$busy         = (int) ( $busy_by_date[ $date ] ?? 0 );

		return array(
			'capacity' => $capacity,
			'busy'     => $busy,
			'rate'     => $capacity > 0 ? round( ( $busy / $capacity ) * 100, 1 ) : 0.0,
		);
	}
}
