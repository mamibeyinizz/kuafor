<?php
/**
 * Randevu iş mantığı.
 *
 * @package KuaforRandevu\Services
 */

declare( strict_types = 1 );

namespace KuaforRandevu\Services;

use KuaforRandevu\Core\Installer;
use KuaforRandevu\Models\Appointment;
use KuaforRandevu\Models\Customer;
use KuaforRandevu\Models\Service;
use KuaforRandevu\Models\Staff;
use KuaforRandevu\Notifications\NotificationEvent;
use KuaforRandevu\Notifications\NotificationManager;
use KuaforRandevu\Repositories\AppointmentRepository;
use KuaforRandevu\Repositories\ServiceRepository;
use KuaforRandevu\Repositories\StaffRepository;
use KuaforRandevu\Support\DateTimeHelper;
use KuaforRandevu\Support\Logger;
use KuaforRandevu\Support\Security;
use KuaforRandevu\Support\Validator;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Randevu oluşturma, onaylama, reddetme ve iptal işlemleri.
 *
 * Çift rezervasyon iki katmanda engellenir:
 *   1. Uygulama: transaction içinde SELECT ... FOR UPDATE ile aralık kilidi.
 *   2. Veritabanı: appointments.slot_hash üzerindeki UNIQUE indeks.
 *
 * İkinci katman, uygulama mantığı herhangi bir sebeple atlansa dahi
 * (doğrudan SQL, eşzamanlı istek, kod hatası) aynı personele aynı
 * saatte ikinci randevu yazılmasını fiziksel olarak imkânsız kılar.
 */
final class BookingService {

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
	 * Müsaitlik servisi.
	 *
	 * @var AvailabilityService
	 */
	private AvailabilityService $availability;

	/**
	 * Müşteri servisi.
	 *
	 * @var CustomerService
	 */
	private CustomerService $customers;

	/**
	 * Ayar servisi.
	 *
	 * @var SettingsService
	 */
	private SettingsService $settings;

	/**
	 * Bildirim yöneticisi.
	 *
	 * @var NotificationManager
	 */
	private NotificationManager $notifications;

	/**
	 * Sepet servisi.
	 *
	 * @var CartService
	 */
	private CartService $cart;

	/**
	 * Kurucu.
	 *
	 * @param AppointmentRepository $appointments  Randevu deposu.
	 * @param ServiceRepository     $services      Hizmet deposu.
	 * @param StaffRepository       $staff         Personel deposu.
	 * @param AvailabilityService   $availability  Müsaitlik servisi.
	 * @param CustomerService       $customers     Müşteri servisi.
	 * @param SettingsService       $settings      Ayarlar.
	 * @param NotificationManager   $notifications Bildirim yöneticisi.
	 * @param CartService           $cart          Sepet servisi.
	 */
	public function __construct(
		AppointmentRepository $appointments,
		ServiceRepository $services,
		StaffRepository $staff,
		AvailabilityService $availability,
		CustomerService $customers,
		SettingsService $settings,
		NotificationManager $notifications,
		CartService $cart
	) {
		$this->appointments  = $appointments;
		$this->services      = $services;
		$this->staff         = $staff;
		$this->availability  = $availability;
		$this->customers     = $customers;
		$this->settings      = $settings;
		$this->notifications = $notifications;
		$this->cart          = $cart;
	}

	/**
	 * Yeni randevu oluşturur.
	 *
	 * @param array<string, mixed> $data    Temizlenmiş randevu verisi.
	 * @param string               $context "frontend" veya "admin".
	 * @return array{success: bool, code: string, message: string, errors: array<string, string>, appointment: ?Appointment}
	 */
	public function create( array $data, string $context = 'frontend' ): array {
		global $wpdb;

		/**
		 * Randevu oluşturulmadan hemen önce tetiklenir.
		 *
		 * @param array<string, mixed> $data    Randevu verisi.
		 * @param string               $context Bağlam.
		 */
		do_action( 'kfr_before_booking_create', $data, $context );

		$branch_id  = $this->settings->branch_id();
		$service_id = (int) ( $data['service_id'] ?? 0 );
		$staff_id   = (int) ( $data['staff_id'] ?? 0 );
		$date       = (string) ( $data['date'] ?? '' );
		$time       = (string) ( $data['time'] ?? '' );

		// 1) Alan doğrulaması.
		$validator = $this->validate_payload( $data, $context );

		if ( $validator->fails() ) {
			return $this->error( 'validation_failed', $validator->first_error(), $validator->errors() );
		}

		// 2) Hizmet ve tarih kuralları.
		$service = $this->services->find( $service_id );

		if ( ! $service instanceof Service || ! $service->get( 'is_active' ) ) {
			return $this->error( 'service_not_found', __( 'Seçilen hizmet bulunamadı.', 'kuafor-randevu' ) );
		}

		$date_check = $this->availability->check_date_rules( $date );

		if ( ! $date_check['allowed'] ) {
			return $this->error( 'date_not_allowed', $date_check['reason'] );
		}

		// 3) Personel ataması: "Fark etmez" seçildiyse ilk uygun personel.
		if ( $staff_id <= 0 ) {
			$staff_id = $this->availability->find_available_staff( $service_id, $date, $time );

			if ( $staff_id <= 0 ) {
				return $this->error( 'no_staff_available', __( 'Seçtiğiniz saat için müsait personel bulunmuyor.', 'kuafor-randevu' ) );
			}
		}

		$staff_member = $this->staff->find( $staff_id );

		if ( ! $staff_member instanceof Staff || ! $staff_member->get( 'is_active' ) ) {
			return $this->error( 'staff_not_found', __( 'Seçilen personel bulunamadı.', 'kuafor-randevu' ) );
		}

		// 4) Personel bu hizmeti verebiliyor mu?
		if ( ! $this->staff->can_perform( $staff_id, $service_id ) ) {
			return $this->error( 'staff_service_mismatch', __( 'Seçilen personel bu hizmeti vermemektedir.', 'kuafor-randevu' ) );
		}

		// 5) Slot personelin mesaisi ve mevcut randevularına göre uygun mu?
		if ( ! $this->availability->is_slot_available( $staff_id, $service_id, $date, $time ) ) {
			return $this->error(
				'slot_taken',
				__( 'Seçtiğiniz saat maalesef dolmuş. Lütfen başka bir saat seçiniz.', 'kuafor-randevu' )
			);
		}

		// 6) Hız sınırı (yalnızca frontend).
		$phone = (string) ( $data['phone'] ?? '' );

		if ( 'frontend' === $context && ! $this->customers->check_rate_limit( $phone ) ) {
			return $this->error(
				'rate_limited',
				__( 'Çok fazla randevu talebi gönderdiniz. Lütfen bir süre sonra tekrar deneyiniz.', 'kuafor-randevu' )
			);
		}

		// 7) Süre ve fiyat hesabı (personel istisnaları dahil).
		$pricing  = $this->resolve_pricing( $service, $staff_id );
		$duration = $pricing['duration'];
		$price    = $pricing['price'];

		$start_minutes = DateTimeHelper::time_to_minutes( $time );
		$start_dt      = $date . ' ' . DateTimeHelper::minutes_to_time( $start_minutes ) . ':00';
		$end_dt        = $date . ' ' . DateTimeHelper::minutes_to_time( $start_minutes + $duration ) . ':00';

		/*
		 * Çakışma kontrolünde tamponlar da hesaba katılır: bir önceki
		 * randevunun temizlik payı bitmeden yenisi başlayamaz.
		 */
		$buffer_before = (int) $service->get( 'buffer_before', 0 );
		$buffer_after  = (int) $service->get( 'buffer_after', 0 );
		$block_start   = $date . ' ' . DateTimeHelper::minutes_to_time( $start_minutes - $buffer_before ) . ':00';
		$block_end     = $date . ' ' . DateTimeHelper::minutes_to_time( $start_minutes + $duration + $buffer_after ) . ':00';

		// 8) Transaction: müşteri + randevu atomik olarak yazılır.
		$wpdb->query( 'START TRANSACTION' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		try {
			// 8a) Müşteriyi bul / oluştur.
			$customer = $this->customers->find_or_create(
				array(
					'branch_id'    => $branch_id,
					'first_name'   => (string) ( $data['first_name'] ?? '' ),
					'last_name'    => (string) ( $data['last_name'] ?? '' ),
					'phone'        => $phone,
					'email'        => (string) ( $data['email'] ?? '' ),
					'kvkk_consent' => ! empty( $data['kvkk_consent'] ),
				)
			);

			if ( ! $customer instanceof Customer ) {
				throw new \RuntimeException( 'customer_failed' );
			}

			// 8b) Müşteri engelli mi / bekleyen randevu limitini aştı mı?
			$eligibility = $this->customers->check_booking_eligibility( $customer );

			if ( ! $eligibility['allowed'] ) {
				throw new \RuntimeException( 'customer_blocked|' . $eligibility['reason'] );
			}

			$pending_limit = $this->settings->get_int( 'booking.max_pending_per_customer', 2 );

			if ( 'frontend' === $context && $pending_limit > 0 ) {
				$pending = $this->appointments->count_pending_for_customer( $customer->id() );

				if ( $pending >= $pending_limit ) {
					throw new \RuntimeException(
						'pending_limit|' . sprintf(
							/* translators: %d: bekleyen randevu limiti */
							__( 'Onay bekleyen en fazla %d randevunuz olabilir. Mevcut randevularınız onaylandıktan sonra yeni talep oluşturabilirsiniz.', 'kuafor-randevu' ),
							$pending_limit
						)
					);
				}
			}

			// 8c) Satır kilidiyle son çakışma kontrolü.
			if ( $this->appointments->has_conflict_for_update( $staff_id, $block_start, $block_end, 0 ) ) {
				throw new \RuntimeException( 'slot_taken' );
			}

			// 8d) Randevuyu yaz.
			$status = $this->settings->get_bool( 'booking.require_admin_approval', true )
				? Appointment::STATUS_PENDING
				: Appointment::STATUS_CONFIRMED;

			$now  = current_time( 'mysql' );
			$hash = Security::slot_hash( $branch_id, $staff_id, $start_dt );

			$appointment_id = $this->appointments->insert(
				array(
					'reference_code'   => $this->generate_unique_reference(),
					'branch_id'        => $branch_id,
					'customer_id'      => $customer->id(),
					'staff_id'         => $staff_id,
					'service_id'       => $service_id,
					'category_id'      => (int) $service->get( 'category_id', 0 ),
					'appointment_date' => $date,
					'start_time'       => DateTimeHelper::minutes_to_time( $start_minutes ) . ':00',
					'end_time'         => DateTimeHelper::minutes_to_time( $start_minutes + $duration ) . ':00',
					'start_datetime'   => $start_dt,
					'end_datetime'     => $end_dt,
					'duration'         => $duration,
					'price'            => $price,
					// Anlık kopya: hizmet sonradan değişse de geçmiş rapor bozulmaz.
					'service_name'     => (string) $service->get( 'name' ),
					'staff_name'       => $staff_member->full_name(),
					'status'           => $status,
					'slot_hash'        => $hash,
					'customer_note'    => (string) ( $data['note'] ?? '' ),
					'admin_note'       => (string) ( $data['admin_note'] ?? '' ),
					'source'           => 'admin' === $context ? 'admin' : 'frontend',
					'kvkk_consent'     => ! empty( $data['kvkk_consent'] ) ? 1 : 0,
					'kvkk_consent_at'  => ! empty( $data['kvkk_consent'] ) ? $now : null,
					'ip_address'       => Security::get_ip(),
					'created_by'       => get_current_user_id(),
					'approved_by'      => Appointment::STATUS_CONFIRMED === $status ? get_current_user_id() : 0,
					'approved_at'      => Appointment::STATUS_CONFIRMED === $status ? $now : null,
				)
			);

			/*
			 * INSERT başarısızsa neredeyse kesinlikle slot_hash UNIQUE
			 * ihlali olmuştur: aynı anda başka bir istek slotu kapmış.
			 */
			if ( $appointment_id <= 0 ) {
				throw new \RuntimeException( 'slot_taken' );
			}

			// 8e) Randevu kalemi (çoklu hizmet desteği için hazır yapı).
			$wpdb->insert(
				Installer::table( 'appointment_items' ),
				array(
					'appointment_id' => $appointment_id,
					'service_id'     => $service_id,
					'staff_id'       => $staff_id,
					'service_name'   => (string) $service->get( 'name' ),
					'duration'       => $duration,
					'price'          => $price,
					'sort_order'     => 0,
				),
				array( '%d', '%d', '%d', '%s', '%d', '%f', '%d' )
			);

			$wpdb->query( 'COMMIT' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		} catch ( \Throwable $e ) {
			$wpdb->query( 'ROLLBACK' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

			return $this->handle_create_exception( $e );
		}

		// 9) Transaction dışı işler: log, istatistik, bildirim.
		$appointment = $this->appointments->find( $appointment_id );

		if ( ! $appointment instanceof Appointment ) {
			return $this->error( 'unknown_error', __( 'Randevu oluşturuldu ancak okunamadı. Lütfen panelden kontrol ediniz.', 'kuafor-randevu' ) );
		}

		Logger::appointment( $appointment_id, 'created', '', (string) $appointment->get( 'status' ) );
		$this->customers->refresh_stats( (int) $appointment->get( 'customer_id' ) );

		/**
		 * Randevu oluşturulduktan sonra tetiklenir.
		 *
		 * @param Appointment $appointment Randevu.
		 * @param string      $context     Bağlam.
		 */
		do_action( 'kfr_appointment_created', $appointment, $context );

		$this->notifications->dispatch(
			new NotificationEvent( NotificationEvent::APPOINTMENT_CREATED, $appointment )
		);

		return array(
			'success'     => true,
			'code'        => 'created',
			'message'     => __( 'Randevu talebiniz alındı.', 'kuafor-randevu' ),
			'errors'      => array(),
			'appointment' => $appointment,
		);
	}

	/**
	 * Çoklu hizmet (sepet) randevusu oluşturur.
	 *
	 * Her hizmet için ayrı bir randevu satırı yazılır; satırlar arka
	 * arkaya zamanlanır ve ortak takip kodu önekiyle gruplanır
	 * (KFR-A1B2C3, KFR-A1B2C3.2, KFR-A1B2C3.3 …). Böylece her hizmetin
	 * kendi personeli kendi takviminde doğru şekilde bloke olur ve
	 * mevcut çakışma/rapor sorguları değişmeden çalışmaya devam eder.
	 *
	 * @param array<string, mixed>             $data    Müşteri ve tarih bilgileri.
	 * @param array<int, array<string, mixed>> $items   Doğrulanmış sepet kalemleri.
	 * @param array<int, int>                  $assign  Kalem indeksi => personel kimliği.
	 * @param string                           $context "frontend" veya "admin".
	 * @return array{success: bool, code: string, message: string, errors: array<string, string>, appointment: ?Appointment, group: array<int, Appointment>}
	 */
	public function create_cart( array $data, array $items, array $assign, string $context = 'frontend' ): array {
		global $wpdb;

		/** @see kfr_before_booking_create */
		do_action( 'kfr_before_booking_create', $data, $context );

		$branch_id = $this->settings->branch_id();
		$date      = (string) ( $data['date'] ?? '' );
		$time      = (string) ( $data['time'] ?? '' );

		// 1) Ortak alan doğrulaması (hizmet kimliği sepette olduğu için atlanır).
		$validator = $this->validate_payload(
			array_merge( $data, array( 'service_id' => (int) ( $items[0]['service_id'] ?? 0 ) ) ),
			$context
		);

		if ( $validator->fails() ) {
			return $this->cart_error( 'validation_failed', $validator->first_error(), $validator->errors() );
		}

		if ( empty( $items ) ) {
			return $this->cart_error( 'empty_cart', __( 'Lütfen en az bir hizmet seçiniz.', 'kuafor-randevu' ) );
		}

		$date_check = $this->availability->check_date_rules( $date );

		if ( ! $date_check['allowed'] ) {
			return $this->cart_error( 'date_not_allowed', $date_check['reason'] );
		}

		// 2) Hız sınırı (yalnızca frontend).
		$phone = (string) ( $data['phone'] ?? '' );

		if ( 'frontend' === $context && ! $this->customers->check_rate_limit( $phone ) ) {
			return $this->cart_error(
				'rate_limited',
				__( 'Çok fazla randevu talebi gönderdiniz. Lütfen bir süre sonra tekrar deneyiniz.', 'kuafor-randevu' )
			);
		}

		// 3) Personel ataması: istemciden gelen atama güvenilmezdir, sunucuda yeniden hesaplanır.
		$slots    = $this->availability->get_cart_time_slots( $items, $date );
		$resolved = null;

		foreach ( $slots as $slot ) {
			if ( $slot['time'] === $time && ! empty( $slot['available'] ) ) {
				$resolved = $slot['assignment'];
				break;
			}
		}

		if ( null === $resolved ) {
			return $this->cart_error(
				'slot_taken',
				__( 'Seçtiğiniz saat maalesef dolmuş. Lütfen başka bir saat seçiniz.', 'kuafor-randevu' )
			);
		}

		unset( $assign );

		// 4) Kalemleri zamanla.
		$start_minutes = DateTimeHelper::time_to_minutes( $time );
		$scheduled     = $this->cart->schedule( $items, $start_minutes );

		$wpdb->query( 'START TRANSACTION' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		$created = array();

		try {
			// 4a) Müşteriyi bul / oluştur.
			$customer = $this->customers->find_or_create(
				array(
					'branch_id'    => $branch_id,
					'first_name'   => (string) ( $data['first_name'] ?? '' ),
					'last_name'    => (string) ( $data['last_name'] ?? '' ),
					'phone'        => $phone,
					'email'        => (string) ( $data['email'] ?? '' ),
					'kvkk_consent' => ! empty( $data['kvkk_consent'] ),
				)
			);

			if ( ! $customer instanceof Customer ) {
				throw new \RuntimeException( 'customer_failed' );
			}

			$eligibility = $this->customers->check_booking_eligibility( $customer );

			if ( ! $eligibility['allowed'] ) {
				throw new \RuntimeException( 'customer_blocked|' . $eligibility['reason'] );
			}

			$pending_limit = $this->settings->get_int( 'booking.max_pending_per_customer', 2 );

			if ( 'frontend' === $context && $pending_limit > 0 ) {
				$pending = $this->appointments->count_pending_for_customer( $customer->id() );

				if ( $pending >= $pending_limit ) {
					throw new \RuntimeException(
						'pending_limit|' . sprintf(
							/* translators: %d: bekleyen randevu limiti */
							__( 'Onay bekleyen en fazla %d randevunuz olabilir.', 'kuafor-randevu' ),
							$pending_limit
						)
					);
				}
			}

			$base_code = $this->generate_unique_reference();
			$status    = $this->settings->get_bool( 'booking.require_admin_approval', true )
				? Appointment::STATUS_PENDING
				: Appointment::STATUS_CONFIRMED;

			$now = current_time( 'mysql' );

			foreach ( $scheduled as $index => $item ) {
				$staff_id     = (int) $resolved[ $index ];
				$staff_member = $this->staff->find( $staff_id );

				if ( ! $staff_member instanceof Staff ) {
					throw new \RuntimeException( 'staff_not_found' );
				}

				$item_start = $date . ' ' . DateTimeHelper::minutes_to_time( (int) $item['start_minutes'] ) . ':00';
				$item_end   = $date . ' ' . DateTimeHelper::minutes_to_time( (int) $item['end_minutes'] ) . ':00';

				$block_start = $date . ' ' . DateTimeHelper::minutes_to_time( (int) $item['block_start'] ) . ':00';
				$block_end   = $date . ' ' . DateTimeHelper::minutes_to_time( (int) $item['block_end'] ) . ':00';

				// Satır kilidiyle son çakışma kontrolü.
				if ( $this->appointments->has_conflict_for_update( $staff_id, $block_start, $block_end, 0 ) ) {
					throw new \RuntimeException( 'slot_taken' );
				}

				// Grup üyeleri ortak önekle bağlanır; ilk satır çıplak kodu alır.
				$reference = 0 === $index ? $base_code : $base_code . '.' . ( $index + 1 );

				$appointment_id = $this->appointments->insert(
					array(
						'reference_code'   => $reference,
						'branch_id'        => $branch_id,
						'customer_id'      => $customer->id(),
						'staff_id'         => $staff_id,
						'service_id'       => (int) $item['service_id'],
						'category_id'      => (int) $item['service']->get( 'category_id', 0 ),
						'appointment_date' => $date,
						'start_time'       => DateTimeHelper::minutes_to_time( (int) $item['start_minutes'] ) . ':00',
						'end_time'         => DateTimeHelper::minutes_to_time( (int) $item['end_minutes'] ) . ':00',
						'start_datetime'   => $item_start,
						'end_datetime'     => $item_end,
						'duration'         => (int) $item['duration'],
						'price'            => (float) $item['price'],
						'service_name'     => (string) $item['service_name'],
						'staff_name'       => $staff_member->full_name(),
						'status'           => $status,
						'slot_hash'        => Security::slot_hash( $branch_id, $staff_id, $item_start ),
						'customer_note'    => 0 === $index ? (string) ( $data['note'] ?? '' ) : '',
						'admin_note'       => 0 === $index ? (string) ( $data['admin_note'] ?? '' ) : '',
						'source'           => 'admin' === $context ? 'admin' : 'frontend',
						'kvkk_consent'     => ! empty( $data['kvkk_consent'] ) ? 1 : 0,
						'kvkk_consent_at'  => ! empty( $data['kvkk_consent'] ) ? $now : null,
						'ip_address'       => Security::get_ip(),
						'created_by'       => get_current_user_id(),
						'approved_by'      => Appointment::STATUS_CONFIRMED === $status ? get_current_user_id() : 0,
						'approved_at'      => Appointment::STATUS_CONFIRMED === $status ? $now : null,
					)
				);

				/*
				 * INSERT başarısızsa neredeyse kesinlikle slot_hash UNIQUE
				 * ihlalidir: aynı anda başka bir istek slotu kapmış.
				 */
				if ( $appointment_id <= 0 ) {
					throw new \RuntimeException( 'slot_taken' );
				}

				$wpdb->insert(
					Installer::table( 'appointment_items' ),
					array(
						'appointment_id' => $appointment_id,
						'service_id'     => (int) $item['service_id'],
						'staff_id'       => $staff_id,
						'service_name'   => (string) $item['service_name'],
						'duration'       => (int) $item['duration'],
						'price'          => (float) $item['price'],
						'sort_order'     => (int) $index,
					),
					array( '%d', '%d', '%d', '%s', '%d', '%f', '%d' )
				);

				$created[] = $appointment_id;
			}

			$wpdb->query( 'COMMIT' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		} catch ( \Throwable $e ) {
			$wpdb->query( 'ROLLBACK' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

			$failure = $this->handle_create_exception( $e );

			return $this->cart_error( $failure['code'], $failure['message'], $failure['errors'] );
		}

		// 5) Transaction dışı işler.
		$group = array();

		foreach ( $created as $appointment_id ) {
			$appointment = $this->appointments->find( $appointment_id );

			if ( ! $appointment instanceof Appointment ) {
				continue;
			}

			$group[] = $appointment;

			Logger::appointment( $appointment_id, 'created', '', (string) $appointment->get( 'status' ) );

			/** @see kfr_appointment_created */
			do_action( 'kfr_appointment_created', $appointment, $context );
		}

		if ( empty( $group ) ) {
			return $this->cart_error( 'unknown_error', __( 'Randevu oluşturuldu ancak okunamadı.', 'kuafor-randevu' ) );
		}

		$this->customers->refresh_stats( (int) $group[0]->get( 'customer_id' ) );

		/**
		 * Çoklu hizmet randevusu oluşturulduğunda tetiklenir.
		 *
		 * @param Appointment[] $group   Gruptaki randevular.
		 * @param string        $context Bağlam.
		 */
		do_action( 'kfr_appointment_group_created', $group, $context );

		// Bildirim grup başına tek sefer gönderilir (ilk randevu temsilcidir).
		$this->notifications->dispatch(
			new NotificationEvent(
				NotificationEvent::APPOINTMENT_CREATED,
				$group[0],
				array( 'group_size' => count( $group ) )
			)
		);

		return array(
			'success'     => true,
			'code'        => 'created',
			'message'     => __( 'Randevu talebiniz alındı.', 'kuafor-randevu' ),
			'errors'      => array(),
			'appointment' => $group[0],
			'group'       => $group,
		);
	}

	/**
	 * Sepet akışı için standart hata yanıtı.
	 *
	 * @param string                $code    Hata kodu.
	 * @param string                $message Mesaj.
	 * @param array<string, string> $errors  Alan hataları.
	 * @return array{success: bool, code: string, message: string, errors: array<string, string>, appointment: null, group: array}
	 */
	private function cart_error( string $code, string $message, array $errors = array() ): array {
		return array(
			'success'     => false,
			'code'        => $code,
			'message'     => $message,
			'errors'      => $errors,
			'appointment' => null,
			'group'       => array(),
		);
	}

	/**
	 * Bir randevu grubunun özetini üretir.
	 *
	 * @param Appointment[] $group Grup.
	 * @return array<string, mixed>
	 */
	public function build_group_summary( array $group ): array {
		if ( empty( $group ) ) {
			return array();
		}

		$first    = $group[0];
		$lines    = array();
		$total    = 0.0;
		$minutes  = 0;
		$end_time = substr( (string) $first->get( 'end_time' ), 0, 5 );

		foreach ( $group as $appointment ) {
			$lines[] = array(
				'service'  => (string) $appointment->get( 'service_name' ),
				'staff'    => (string) $appointment->get( 'staff_name' ),
				'start'    => substr( (string) $appointment->get( 'start_time' ), 0, 5 ),
				'end'      => substr( (string) $appointment->get( 'end_time' ), 0, 5 ),
				'duration' => $appointment->formatted_duration(),
				'price'    => $appointment->formatted_price(),
			);

			$total   += (float) $appointment->get( 'price', 0 );
			$minutes += (int) $appointment->get( 'duration', 0 );

			$candidate = substr( (string) $appointment->get( 'end_time' ), 0, 5 );

			if ( $candidate > $end_time ) {
				$end_time = $candidate;
			}
		}

		return array(
			'reference_code' => (string) $first->get( 'reference_code' ),
			'date'           => (string) $first->get( 'appointment_date' ),
			'date_label'     => \KuaforRandevu\Support\Formatter::date( (string) $first->get( 'appointment_date' ) ),
			'time'           => substr( (string) $first->get( 'start_time' ), 0, 5 ),
			'end_time'       => $end_time,
			'status'         => (string) $first->get( 'status' ),
			'status_label'   => $first->status_label(),
			'items'          => $lines,
			'count'          => count( $lines ),
			'duration'       => \KuaforRandevu\Support\Formatter::duration( $minutes ),
			'price'          => \KuaforRandevu\Support\Formatter::price( $total ),
		);
	}

	/**
	 * Randevu durumunu değiştirir (onay, red, iptal, tamamlama).
	 *
	 * @param int    $appointment_id Randevu kimliği.
	 * @param string $new_status     Hedef durum.
	 * @param string $reason         Açıklama / sebep.
	 * @return array{success: bool, code: string, message: string, appointment: ?Appointment}
	 */
	public function change_status( int $appointment_id, string $new_status, string $reason = '' ): array {
		$appointment = $this->appointments->find( $appointment_id );

		if ( ! $appointment instanceof Appointment ) {
			return array(
				'success'     => false,
				'code'        => 'not_found',
				'message'     => __( 'Randevu bulunamadı.', 'kuafor-randevu' ),
				'appointment' => null,
			);
		}

		$current = (string) $appointment->get( 'status' );

		if ( $current === $new_status ) {
			return array(
				'success'     => true,
				'code'        => 'unchanged',
				'message'     => __( 'Randevu zaten bu durumda.', 'kuafor-randevu' ),
				'appointment' => $appointment,
			);
		}

		if ( ! Appointment::can_transition( $current, $new_status ) ) {
			return array(
				'success'     => false,
				'code'        => 'invalid_transition',
				'message'     => sprintf(
					/* translators: 1: mevcut durum, 2: hedef durum */
					__( '"%1$s" durumundaki bir randevu "%2$s" durumuna geçirilemez.', 'kuafor-randevu' ),
					\KuaforRandevu\Support\Formatter::status_label( $current ),
					\KuaforRandevu\Support\Formatter::status_label( $new_status )
				),
				'appointment' => $appointment,
			);
		}

		$now     = current_time( 'mysql' );
		$user_id = get_current_user_id();
		$update  = array( 'status' => $new_status );

		switch ( $new_status ) {
			case Appointment::STATUS_CONFIRMED:
				$update['approved_by'] = $user_id;
				$update['approved_at'] = $now;
				break;

			case Appointment::STATUS_REJECTED:
			case Appointment::STATUS_CANCELLED:
				$update['cancelled_by']  = $user_id;
				$update['cancelled_at']  = $now;
				$update['cancel_reason'] = $reason;
				/*
				 * Slot kilidini bırak: reddedilen/iptal edilen saat
				 * anında yeniden seçilebilir hâle gelir.
				 */
				$update['slot_hash'] = null;
				break;

			case Appointment::STATUS_COMPLETED:
				$update['completed_at'] = $now;
				break;
		}

		if ( ! $this->appointments->update( $appointment_id, $update ) ) {
			return array(
				'success'     => false,
				'code'        => 'update_failed',
				'message'     => __( 'Randevu güncellenemedi.', 'kuafor-randevu' ),
				'appointment' => $appointment,
			);
		}

		/*
		 * $wpdb->update() null değeri doğrudan yazamadığı durumlar için
		 * slot kilidi ayrıca temizlenir.
		 */
		if ( array_key_exists( 'slot_hash', $update ) && null === $update['slot_hash'] ) {
			$this->appointments->set_slot_hash( $appointment_id, null );
		}

		$appointment = $this->appointments->find( $appointment_id );

		Logger::appointment( $appointment_id, $new_status, $current, $new_status, $reason );
		$this->customers->refresh_stats( (int) $appointment->get( 'customer_id' ) );

		/**
		 * Randevu durumu değiştiğinde tetiklenir.
		 *
		 * Google Takvim senkronu, SMS bildirimi gibi entegrasyonlar
		 * için ana genişleme noktasıdır.
		 *
		 * @param Appointment $appointment Randevu.
		 * @param string      $from        Önceki durum.
		 * @param string      $to          Yeni durum.
		 */
		do_action( 'kfr_appointment_status_changed', $appointment, $current, $new_status );

		$event_map = array(
			Appointment::STATUS_CONFIRMED => NotificationEvent::APPOINTMENT_APPROVED,
			Appointment::STATUS_REJECTED  => NotificationEvent::APPOINTMENT_REJECTED,
			Appointment::STATUS_CANCELLED => NotificationEvent::APPOINTMENT_CANCELLED,
			Appointment::STATUS_COMPLETED => NotificationEvent::APPOINTMENT_COMPLETED,
			Appointment::STATUS_NO_SHOW   => NotificationEvent::APPOINTMENT_NO_SHOW,
		);

		if ( isset( $event_map[ $new_status ] ) ) {
			$this->notifications->dispatch(
				new NotificationEvent( $event_map[ $new_status ], $appointment, array( 'reason' => $reason ) )
			);
		}

		return array(
			'success'     => true,
			'code'        => 'status_changed',
			'message'     => __( 'Randevu durumu güncellendi.', 'kuafor-randevu' ),
			'appointment' => $appointment,
		);
	}

	/**
	 * Randevunun tarih/saat/personel bilgisini değiştirir.
	 *
	 * Yalnızca yönetim tarafından kullanılır; çakışma kontrolü yeni
	 * randevu oluşturmayla aynı sıkılıkta tekrarlanır.
	 *
	 * @param int                  $appointment_id Randevu kimliği.
	 * @param array<string, mixed> $data           Yeni değerler.
	 * @return array{success: bool, code: string, message: string, appointment: ?Appointment}
	 */
	public function reschedule( int $appointment_id, array $data ): array {
		global $wpdb;

		$appointment = $this->appointments->find( $appointment_id );

		if ( ! $appointment instanceof Appointment ) {
			return array(
				'success'     => false,
				'code'        => 'not_found',
				'message'     => __( 'Randevu bulunamadı.', 'kuafor-randevu' ),
				'appointment' => null,
			);
		}

		if ( in_array( (string) $appointment->get( 'status' ), Appointment::RELEASING_STATUSES, true ) ) {
			return array(
				'success'     => false,
				'code'        => 'invalid_status',
				'message'     => __( 'İptal edilmiş veya reddedilmiş randevu taşınamaz.', 'kuafor-randevu' ),
				'appointment' => $appointment,
			);
		}

		$date     = (string) ( $data['date'] ?? $appointment->get( 'appointment_date' ) );
		$time     = (string) ( $data['time'] ?? substr( (string) $appointment->get( 'start_time' ), 0, 5 ) );
		$staff_id = (int) ( $data['staff_id'] ?? $appointment->get( 'staff_id' ) );

		if ( ! DateTimeHelper::is_valid_date( $date ) || ! DateTimeHelper::is_valid_time( $time ) ) {
			return array(
				'success'     => false,
				'code'        => 'invalid_input',
				'message'     => __( 'Geçerli bir tarih ve saat giriniz.', 'kuafor-randevu' ),
				'appointment' => $appointment,
			);
		}

		$service_id = (int) $appointment->get( 'service_id' );

		if ( ! $this->staff->can_perform( $staff_id, $service_id ) ) {
			return array(
				'success'     => false,
				'code'        => 'staff_service_mismatch',
				'message'     => __( 'Seçilen personel bu hizmeti vermemektedir.', 'kuafor-randevu' ),
				'appointment' => $appointment,
			);
		}

		$service  = $this->services->find( $service_id );
		$duration = (int) $appointment->get( 'duration', 30 );

		$buffer_before = $service instanceof Service ? (int) $service->get( 'buffer_before', 0 ) : 0;
		$buffer_after  = $service instanceof Service ? (int) $service->get( 'buffer_after', 0 ) : 0;

		$start_minutes = DateTimeHelper::time_to_minutes( $time );
		$start_dt      = $date . ' ' . DateTimeHelper::minutes_to_time( $start_minutes ) . ':00';
		$end_dt        = $date . ' ' . DateTimeHelper::minutes_to_time( $start_minutes + $duration ) . ':00';
		$block_start   = $date . ' ' . DateTimeHelper::minutes_to_time( $start_minutes - $buffer_before ) . ':00';
		$block_end     = $date . ' ' . DateTimeHelper::minutes_to_time( $start_minutes + $duration + $buffer_after ) . ':00';

		$wpdb->query( 'START TRANSACTION' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		try {
			if ( $this->appointments->has_conflict_for_update( $staff_id, $block_start, $block_end, $appointment_id ) ) {
				throw new \RuntimeException( 'slot_taken' );
			}

			$staff_member = $this->staff->find( $staff_id );

			$updated = $this->appointments->update(
				$appointment_id,
				array(
					'staff_id'         => $staff_id,
					'staff_name'       => $staff_member instanceof Staff ? $staff_member->full_name() : (string) $appointment->get( 'staff_name' ),
					'appointment_date' => $date,
					'start_time'       => DateTimeHelper::minutes_to_time( $start_minutes ) . ':00',
					'end_time'         => DateTimeHelper::minutes_to_time( $start_minutes + $duration ) . ':00',
					'start_datetime'   => $start_dt,
					'end_datetime'     => $end_dt,
					'slot_hash'        => Security::slot_hash( (int) $appointment->get( 'branch_id' ), $staff_id, $start_dt ),
				)
			);

			if ( ! $updated ) {
				throw new \RuntimeException( 'slot_taken' );
			}

			$wpdb->query( 'COMMIT' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		} catch ( \Throwable $e ) {
			$wpdb->query( 'ROLLBACK' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

			return array(
				'success'     => false,
				'code'        => 'slot_taken',
				'message'     => __( 'Seçtiğiniz saat dolu. Lütfen başka bir saat seçiniz.', 'kuafor-randevu' ),
				'appointment' => $appointment,
			);
		}

		$appointment = $this->appointments->find( $appointment_id );

		Logger::appointment(
			$appointment_id,
			'rescheduled',
			(string) $appointment->get( 'status' ),
			(string) $appointment->get( 'status' ),
			$date . ' ' . $time
		);

		do_action( 'kfr_appointment_rescheduled', $appointment );

		return array(
			'success'     => true,
			'code'        => 'rescheduled',
			'message'     => __( 'Randevu güncellendi.', 'kuafor-randevu' ),
			'appointment' => $appointment,
		);
	}

	/**
	 * Randevu özetini hazırlar (onay ekranı ve bildirimler için).
	 *
	 * @param Appointment $appointment Randevu.
	 * @return array<string, mixed>
	 */
	public function build_summary( Appointment $appointment ): array {
		return array(
			'reference_code' => (string) $appointment->get( 'reference_code' ),
			'service'        => (string) $appointment->get( 'service_name' ),
			'staff'          => (string) $appointment->get( 'staff_name' ),
			'date'           => (string) $appointment->get( 'appointment_date' ),
			'date_label'     => \KuaforRandevu\Support\Formatter::date( (string) $appointment->get( 'appointment_date' ) ),
			'time'           => substr( (string) $appointment->get( 'start_time' ), 0, 5 ),
			'end_time'       => substr( (string) $appointment->get( 'end_time' ), 0, 5 ),
			'duration'       => $appointment->formatted_duration(),
			'price'          => $appointment->formatted_price(),
			'status'         => (string) $appointment->get( 'status' ),
			'status_label'   => $appointment->status_label(),
		);
	}

	/**
	 * Randevu verisini doğrular.
	 *
	 * @param array<string, mixed> $data    Veri.
	 * @param string               $context Bağlam.
	 * @return Validator
	 */
	private function validate_payload( array $data, string $context ): Validator {
		$validator = new Validator();

		$validator
			->id( 'service_id', (int) ( $data['service_id'] ?? 0 ), __( 'hizmet', 'kuafor-randevu' ) )
			->required( 'first_name', $data['first_name'] ?? '', __( 'Ad', 'kuafor-randevu' ) )
			->length( 'first_name', (string) ( $data['first_name'] ?? '' ), __( 'Ad', 'kuafor-randevu' ), 2, 100 )
			->required( 'last_name', $data['last_name'] ?? '', __( 'Soyad', 'kuafor-randevu' ) )
			->length( 'last_name', (string) ( $data['last_name'] ?? '' ), __( 'Soyad', 'kuafor-randevu' ), 2, 100 )
			->required( 'phone', $data['phone'] ?? '', __( 'Telefon', 'kuafor-randevu' ) )
			->phone( 'phone', (string) ( $data['phone'] ?? '' ) )
			->required( 'date', $data['date'] ?? '', __( 'Tarih', 'kuafor-randevu' ) )
			->date( 'date', (string) ( $data['date'] ?? '' ) )
			->required( 'time', $data['time'] ?? '', __( 'Saat', 'kuafor-randevu' ) )
			->time( 'time', (string) ( $data['time'] ?? '' ) );

		$email_required = $this->settings->get_bool( 'wizard.require_email', false );
		$validator->email( 'email', (string) ( $data['email'] ?? '' ), $email_required );

		// KVKK onayı yalnızca frontend'de zorunludur; panelden telefonla
		// alınan randevularda onay sözlü olarak alınmış sayılır.
		if ( 'frontend' === $context && $this->settings->get_bool( 'wizard.terms_required', true ) ) {
			$validator->assert(
				! empty( $data['kvkk_consent'] ),
				'kvkk_consent',
				__( 'Devam edebilmek için KVKK aydınlatma metnini onaylamanız gerekmektedir.', 'kuafor-randevu' )
			);
		}

		/**
		 * Ek doğrulama kuralları eklenmesini sağlar.
		 *
		 * @param array<string, string> $errors Mevcut hatalar.
		 * @param array<string, mixed>  $data   Randevu verisi.
		 */
		$extra = apply_filters( 'kfr_booking_validation_errors', array(), $data );

		foreach ( (array) $extra as $field => $message ) {
			$validator->add( (string) $field, (string) $message );
		}

		return $validator;
	}

	/**
	 * Hizmet fiyat ve süresini personel istisnalarıyla çözümler.
	 *
	 * @param Service $service  Hizmet.
	 * @param int     $staff_id Personel kimliği.
	 * @return array{duration: int, price: float}
	 */
	private function resolve_pricing( Service $service, int $staff_id ): array {
		$override = $this->staff->get_service_override( $staff_id, $service->id() );

		$duration = ( null !== $override && null !== $override['duration_override'] )
			? (int) $override['duration_override']
			: (int) $service->get( 'duration', 30 );

		$price = ( null !== $override && null !== $override['price_override'] )
			? (float) $override['price_override']
			: $service->effective_price();

		/** Bu filtreler kampanya/indirim modülünün ana bağlantı noktasıdır. */
		$duration = max( 5, (int) apply_filters( 'kfr_service_duration', $duration, $service, $staff_id ) );
		$price    = max( 0.0, (float) apply_filters( 'kfr_service_price', $price, $service, $staff_id ) );

		return array(
			'duration' => $duration,
			'price'    => $price,
		);
	}

	/**
	 * Benzersiz takip kodu üretir.
	 *
	 * @return string
	 */
	private function generate_unique_reference(): string {
		for ( $attempt = 0; $attempt < 10; $attempt++ ) {
			$code = Security::generate_reference_code();

			if ( null === $this->appointments->find_by_reference( $code ) ) {
				return $code;
			}
		}

		// Olağandışı çakışma serisi: zaman damgasıyla garanti benzersizlik.
		return 'KFR-' . strtoupper( substr( (string) time(), -6 ) );
	}

	/**
	 * Oluşturma sırasında oluşan istisnayı kullanıcı mesajına çevirir.
	 *
	 * @param \Throwable $e İstisna.
	 * @return array{success: bool, code: string, message: string, errors: array<string, string>, appointment: null}
	 */
	private function handle_create_exception( \Throwable $e ): array {
		$parts   = explode( '|', $e->getMessage(), 2 );
		$code    = $parts[0];
		$custom  = $parts[1] ?? '';

		$messages = array(
			'slot_taken'       => __( 'Seçtiğiniz saat az önce dolmuş. Lütfen başka bir saat seçiniz.', 'kuafor-randevu' ),
			'customer_failed'  => __( 'Müşteri kaydı oluşturulamadı. Lütfen bilgilerinizi kontrol ediniz.', 'kuafor-randevu' ),
			'customer_blocked' => __( 'Randevu talebiniz alınamadı. Lütfen salonumuzla iletişime geçiniz.', 'kuafor-randevu' ),
			'pending_limit'    => __( 'Onay bekleyen randevu limitinize ulaştınız.', 'kuafor-randevu' ),
		);

		Logger::error( 'Randevu oluşturulamadı: ' . $e->getMessage() );

		return $this->error(
			$code,
			'' !== $custom ? $custom : ( $messages[ $code ] ?? __( 'Randevu oluşturulurken bir hata oluştu. Lütfen tekrar deneyiniz.', 'kuafor-randevu' ) )
		);
	}

	/**
	 * Standart hata yanıtı üretir.
	 *
	 * @param string                $code    Hata kodu.
	 * @param string                $message Mesaj.
	 * @param array<string, string> $errors  Alan hataları.
	 * @return array{success: bool, code: string, message: string, errors: array<string, string>, appointment: null}
	 */
	private function error( string $code, string $message, array $errors = array() ): array {
		return array(
			'success'     => false,
			'code'        => $code,
			'message'     => $message,
			'errors'      => $errors,
			'appointment' => null,
		);
	}
}
