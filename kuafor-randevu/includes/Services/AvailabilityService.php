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
