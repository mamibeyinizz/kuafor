<?php
/**
 * Yönetim paneli AJAX uçları.
 *
 * @package KuaforRandevu\Ajax
 */

declare( strict_types = 1 );

namespace KuaforRandevu\Ajax;

use KuaforRandevu\Core\Capabilities;
use KuaforRandevu\Models\Appointment;
use KuaforRandevu\Models\Customer;
use KuaforRandevu\Models\Staff;
use KuaforRandevu\Repositories\AppointmentRepository;
use KuaforRandevu\Repositories\BranchRepository;
use KuaforRandevu\Repositories\CategoryRepository;
use KuaforRandevu\Repositories\CustomerNoteRepository;
use KuaforRandevu\Repositories\CustomerRepository;
use KuaforRandevu\Repositories\HolidayRepository;
use KuaforRandevu\Repositories\NotificationRepository;
use KuaforRandevu\Repositories\ServiceRepository;
use KuaforRandevu\Repositories\StaffRepository;
use KuaforRandevu\Services\AvailabilityService;
use KuaforRandevu\Services\BookingService;
use KuaforRandevu\Services\HolidayService;
use KuaforRandevu\Services\ReportService;
use KuaforRandevu\Services\SettingsService;
use KuaforRandevu\Support\DateTimeHelper;
use KuaforRandevu\Support\Formatter;
use KuaforRandevu\Support\Sanitizer;
use KuaforRandevu\Support\Security;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Panel işlemlerinin tamamı burada toplanır.
 *
 * Her uç, işleve özgü yetkiyle korunur; özellikle gizli müşteri notları
 * ayrı bir yetkiye (kfr_view_customer_notes) bağlanmıştır.
 */
final class AdminAjaxController extends AbstractAjaxController {

	/**
	 * AJAX kancalarını bağlar.
	 *
	 * @return void
	 */
	public function register(): void {
		$this->hook_actions(
			array(
				// Randevu işlemleri.
				'kfr_admin_change_status'       => 'change_status',
				'kfr_admin_create_appointment'  => 'create_appointment',
				'kfr_admin_reschedule'          => 'reschedule',
				'kfr_admin_update_admin_note'   => 'update_admin_note',
				'kfr_admin_get_appointment'     => 'get_appointment',
				'kfr_admin_get_appointments'    => 'get_appointments',
				'kfr_admin_get_slots'           => 'get_slots',

				// Takvim ve gösterge paneli.
				'kfr_admin_get_calendar'        => 'get_calendar',
				'kfr_admin_get_dashboard'       => 'get_dashboard',

				// Müşteriler.
				'kfr_admin_get_customers'       => 'get_customers',
				'kfr_admin_get_customer'        => 'get_customer',
				'kfr_admin_save_customer'       => 'save_customer',
				'kfr_admin_block_customer'      => 'block_customer',

				// Gizli notlar (ayrı yetki).
				'kfr_admin_add_note'            => 'add_note',
				'kfr_admin_delete_note'         => 'delete_note',

				// Kategori ve hizmetler.
				'kfr_admin_save_category'       => 'save_category',
				'kfr_admin_delete_category'     => 'delete_category',
				'kfr_admin_save_service'        => 'save_service',
				'kfr_admin_delete_service'      => 'delete_service',

				// Personel.
				'kfr_admin_save_staff'          => 'save_staff',
				'kfr_admin_delete_staff'        => 'delete_staff',
				'kfr_admin_get_staff_detail'    => 'get_staff_detail',
				'kfr_admin_add_timeoff'         => 'add_timeoff',
				'kfr_admin_delete_timeoff'      => 'delete_timeoff',

				// Tatiller.
				'kfr_admin_save_holiday'        => 'save_holiday',
				'kfr_admin_delete_holiday'      => 'delete_holiday',
				'kfr_admin_import_holidays'     => 'import_holidays',

				// Hizmet toplu işlemleri ve içe aktarma.
				'kfr_admin_search_services'     => 'search_services',
				'kfr_admin_bulk_services'       => 'bulk_services',
				'kfr_admin_import_services'     => 'import_services',

				// Ayarlar.
				'kfr_admin_save_settings'       => 'save_settings',
				'kfr_admin_save_services_module' => 'save_services_module',

				// Bildirimler.
				'kfr_admin_get_notifications'   => 'get_notifications',
				'kfr_admin_read_notifications'  => 'read_notifications',

				// Raporlar.
				'kfr_admin_get_report'          => 'get_report',
			),
			false
		);
	}

	/**
	 * Nonce eylemi.
	 *
	 * @return string
	 */
	protected function nonce_action(): string {
		return Security::NONCE_ADMIN;
	}

	/* ---------------------------------------------------------------------
	 * RANDEVULAR
	 * ------------------------------------------------------------------ */

	/**
	 * Randevu durumunu değiştirir (onayla / reddet / iptal / tamamla / gelmedi).
	 *
	 * @return void
	 */
	public function change_status(): void {
		$this->verify_nonce();
		$this->verify_capability( Capabilities::MANAGE_APPOINTMENTS );

		$request = $this->request();

		$id     = Sanitizer::int( $request, 'id', 0, 0 );
		$status = Sanitizer::enum( $request, 'status', Appointment::statuses(), '' );
		$reason = Sanitizer::text( $request, 'reason' );

		if ( $id <= 0 || '' === $status ) {
			$this->fail( 'invalid_request', __( 'Geçersiz istek.', 'kuafor-randevu' ) );
		}

		/** @var BookingService $booking */
		$booking = $this->container->get( BookingService::class );

		$result = $booking->change_status( $id, $status, $reason );

		if ( ! $result['success'] ) {
			$this->fail( $result['code'], $result['message'] );
		}

		$this->success(
			array(
				'message'     => $result['message'],
				'appointment' => $this->present_appointment( $result['appointment'] ),
				'pending'     => $this->pending_count(),
			)
		);
	}

	/**
	 * Panelden manuel randevu oluşturur (telefonla gelen talepler).
	 *
	 * @return void
	 */
	public function create_appointment(): void {
		$this->verify_nonce();
		$this->verify_capability( Capabilities::MANAGE_APPOINTMENTS );

		$request = $this->request();

		$payload = array(
			'service_id'   => Sanitizer::int( $request, 'service_id', 0, 0 ),
			'staff_id'     => Sanitizer::int( $request, 'staff_id', 0, 0 ),
			'date'         => Sanitizer::date( $request, 'date' ),
			'time'         => Sanitizer::time( $request, 'time' ),
			'first_name'   => Sanitizer::text( $request, 'first_name' ),
			'last_name'    => Sanitizer::text( $request, 'last_name' ),
			'phone'        => Sanitizer::phone_field( $request, 'phone' ),
			'email'        => Sanitizer::email( $request, 'email' ),
			'note'         => Sanitizer::textarea( $request, 'note' ),
			'admin_note'   => Sanitizer::textarea( $request, 'admin_note' ),
			'kvkk_consent' => true, // Telefonla alınan randevuda onay sözlü alınır.
		);

		/** @var BookingService $booking */
		$booking = $this->container->get( BookingService::class );

		$result = $booking->create( $payload, 'admin' );

		if ( ! $result['success'] ) {
			$this->fail( $result['code'], $result['message'], $result['errors'] );
		}

		$this->success(
			array(
				'message'     => __( 'Randevu oluşturuldu.', 'kuafor-randevu' ),
				'appointment' => $this->present_appointment( $result['appointment'] ),
			)
		);
	}

	/**
	 * Randevuyu başka tarih/saat/personele taşır.
	 *
	 * @return void
	 */
	public function reschedule(): void {
		$this->verify_nonce();
		$this->verify_capability( Capabilities::MANAGE_APPOINTMENTS );

		$request = $this->request();
		$id      = Sanitizer::int( $request, 'id', 0, 0 );

		if ( $id <= 0 ) {
			$this->fail( 'invalid_request', __( 'Geçersiz randevu.', 'kuafor-randevu' ) );
		}

		/** @var BookingService $booking */
		$booking = $this->container->get( BookingService::class );

		$result = $booking->reschedule(
			$id,
			array(
				'date'     => Sanitizer::date( $request, 'date' ),
				'time'     => Sanitizer::time( $request, 'time' ),
				'staff_id' => Sanitizer::int( $request, 'staff_id', 0, 0 ),
			)
		);

		if ( ! $result['success'] ) {
			$this->fail( $result['code'], $result['message'] );
		}

		$this->success(
			array(
				'message'     => $result['message'],
				'appointment' => $this->present_appointment( $result['appointment'] ),
			)
		);
	}

	/**
	 * Randevuya yönetici notu ekler.
	 *
	 * @return void
	 */
	public function update_admin_note(): void {
		$this->verify_nonce();
		$this->verify_capability( Capabilities::MANAGE_APPOINTMENTS );

		$request = $this->request();
		$id      = Sanitizer::int( $request, 'id', 0, 0 );
		$note    = Sanitizer::textarea( $request, 'admin_note' );

		if ( $id <= 0 ) {
			$this->fail( 'invalid_request', __( 'Geçersiz randevu.', 'kuafor-randevu' ) );
		}

		/** @var AppointmentRepository $repository */
		$repository = $this->container->get( AppointmentRepository::class );

		$repository->update( $id, array( 'admin_note' => $note ) );

		$this->success( array( 'message' => __( 'Not kaydedildi.', 'kuafor-randevu' ) ) );
	}

	/**
	 * Tek randevunun ayrıntılarını döndürür.
	 *
	 * @return void
	 */
	public function get_appointment(): void {
		$this->verify_nonce();
		$this->verify_capability( Capabilities::MANAGE_APPOINTMENTS );

		$id = Sanitizer::int( $this->request(), 'id', 0, 0 );

		/** @var AppointmentRepository $repository */
		$repository = $this->container->get( AppointmentRepository::class );
		/** @var CustomerRepository $customers */
		$customers = $this->container->get( CustomerRepository::class );

		$appointment = $repository->find( $id );

		if ( ! $appointment instanceof Appointment ) {
			$this->fail( 'not_found', __( 'Randevu bulunamadı.', 'kuafor-randevu' ), array(), 404 );
		}

		$customer = $customers->find( (int) $appointment->get( 'customer_id' ) );

		$this->success(
			array(
				'appointment' => $this->present_appointment( $appointment ),
				'customer'    => $customer instanceof Customer ? $this->present_customer( $customer ) : null,
			)
		);
	}

	/**
	 * Filtrelenmiş randevu listesi döndürür.
	 *
	 * @return void
	 */
	public function get_appointments(): void {
		$this->verify_nonce();
		$this->verify_capability( Capabilities::MANAGE_APPOINTMENTS );

		$request = $this->request();

		/** @var AppointmentRepository $repository */
		$repository = $this->container->get( AppointmentRepository::class );

		$result = $repository->search(
			array(
				'status'     => Sanitizer::enum( $request, 'status', Appointment::statuses(), '' ),
				'staff_id'   => Sanitizer::int( $request, 'staff_id', 0, 0 ),
				'service_id' => Sanitizer::int( $request, 'service_id', 0, 0 ),
				'date_from'  => Sanitizer::date( $request, 'date_from' ),
				'date_to'    => Sanitizer::date( $request, 'date_to' ),
				'search'     => Sanitizer::text( $request, 'search' ),
				'page'       => Sanitizer::int( $request, 'page', 1, 1 ),
				'per_page'   => Sanitizer::int( $request, 'per_page', 20, 1, 100 ),
			)
		);

		$this->success(
			array(
				'items' => array_map( array( $this, 'present_row' ), $result['items'] ),
				'total' => $result['total'],
				'pages' => $result['pages'],
				'page'  => $result['page'],
			)
		);
	}

	/**
	 * Panelde randevu oluştururken saat ızgarasını döndürür.
	 *
	 * @return void
	 */
	public function get_slots(): void {
		$this->verify_nonce();
		$this->verify_capability( Capabilities::MANAGE_APPOINTMENTS );

		$request = $this->request();

		/** @var AvailabilityService $availability */
		$availability = $this->container->get( AvailabilityService::class );

		$this->success(
			array(
				'slots' => $availability->get_time_slots(
					Sanitizer::int( $request, 'staff_id', 0, 0 ),
					Sanitizer::int( $request, 'service_id', 0, 0 ),
					Sanitizer::date( $request, 'date' )
				),
			)
		);
	}

	/* ---------------------------------------------------------------------
	 * TAKVİM & GÖSTERGE PANELİ
	 * ------------------------------------------------------------------ */

	/**
	 * Takvim verisini döndürür.
	 *
	 * @return void
	 */
	public function get_calendar(): void {
		$this->verify_nonce();
		$this->verify_capability( Capabilities::MANAGE_APPOINTMENTS );

		$request = $this->request();

		$from     = Sanitizer::date( $request, 'from' );
		$to       = Sanitizer::date( $request, 'to' );
		$staff_id = Sanitizer::int( $request, 'staff_id', 0, 0 );

		if ( '' === $from || '' === $to ) {
			$this->fail( 'invalid_range', __( 'Geçerli bir tarih aralığı belirtiniz.', 'kuafor-randevu' ) );
		}

		/** @var AppointmentRepository $repository */
		$repository = $this->container->get( AppointmentRepository::class );
		/** @var HolidayRepository $holidays */
		$holidays = $this->container->get( HolidayRepository::class );
		/** @var StaffRepository $staff_repo */
		$staff_repo = $this->container->get( StaffRepository::class );
		/** @var SettingsService $settings */
		$settings = $this->container->get( SettingsService::class );

		$events = array();

		foreach ( $repository->get_for_calendar( $from, $to, $staff_id ) as $row ) {
			$events[] = array(
				'id'           => (int) $row['id'],
				'reference'    => (string) $row['reference_code'],
				'date'         => (string) $row['appointment_date'],
				'start'        => substr( (string) $row['start_time'], 0, 5 ),
				'end'          => substr( (string) $row['end_time'], 0, 5 ),
				'duration'     => (int) $row['duration'],
				'status'       => (string) $row['status'],
				'statusLabel'  => Formatter::status_label( (string) $row['status'] ),
				'service'      => (string) $row['service_name'],
				'staffId'      => (int) $row['staff_id'],
				'staff'        => (string) ( $row['staff_full_name'] ?? '' ),
				'customer'     => (string) ( $row['customer_name'] ?? '' ),
				'phone'        => Formatter::phone( (string) ( $row['customer_phone'] ?? '' ) ),
				'price'        => Formatter::price( (float) $row['price'] ),
				'color'        => (string) ( $row['staff_color'] ?? '#7c3aed' ),
				'note'         => (string) ( $row['customer_note'] ?? '' ),
			);
		}

		$staff_list = array();

		foreach ( $staff_repo->get_active( $settings->branch_id() ) as $member ) {
			$staff_list[] = array(
				'id'    => $member->id(),
				'name'  => $member->full_name(),
				'color' => (string) $member->get( 'color' ),
			);
		}

		$this->success(
			array(
				'events'   => $events,
				'staff'    => $staff_list,
				'holidays' => $holidays->get_dates_in_range( $from, $to, $settings->branch_id() ),
			)
		);
	}

	/**
	 * Gösterge paneli metriklerini döndürür.
	 *
	 * @return void
	 */
	public function get_dashboard(): void {
		$this->verify_nonce();
		$this->verify_capability( Capabilities::MANAGE_APPOINTMENTS );

		/** @var ReportService $reports */
		$reports = $this->container->get( ReportService::class );

		$stats = $reports->get_dashboard_stats();

		$this->success(
			array(
				'stats'   => $stats,
				'trend'   => $reports->get_daily_trend( 7 ),
				'revenue' => array(
					'today' => Formatter::price( (float) $stats['today_revenue'] ),
					'month' => Formatter::price( (float) $stats['month_revenue'] ),
				),
			)
		);
	}

	/* ---------------------------------------------------------------------
	 * MÜŞTERİLER
	 * ------------------------------------------------------------------ */

	/**
	 * Müşteri listesini döndürür.
	 *
	 * @return void
	 */
	public function get_customers(): void {
		$this->verify_nonce();
		$this->verify_capability( Capabilities::MANAGE_CUSTOMERS );

		$request = $this->request();

		/** @var CustomerRepository $repository */
		$repository = $this->container->get( CustomerRepository::class );
		/** @var SettingsService $settings */
		$settings = $this->container->get( SettingsService::class );

		$result = $repository->search(
			array(
				'search'    => Sanitizer::text( $request, 'search' ),
				'branch_id' => $settings->branch_id(),
				'page'      => Sanitizer::int( $request, 'page', 1, 1 ),
				'per_page'  => Sanitizer::int( $request, 'per_page', 20, 1, 100 ),
			)
		);

		$items = array();

		foreach ( $result['items'] as $row ) {
			$items[] = array(
				'id'            => (int) $row['id'],
				'name'          => trim( (string) $row['first_name'] . ' ' . (string) $row['last_name'] ),
				'phone'         => Formatter::phone( (string) $row['phone'] ),
				'rawPhone'      => (string) $row['phone'],
				'email'         => (string) $row['email'],
				'total'         => (int) $row['total_appointments'],
				'completed'     => (int) $row['completed_appointments'],
				'noShow'        => (int) $row['no_show_count'],
				'spent'         => Formatter::price( (float) $row['total_spent'] ),
				'lastVisit'     => empty( $row['last_appointment_at'] )
					? ''
					: Formatter::date( substr( (string) $row['last_appointment_at'], 0, 10 ), false ),
				'blocked'       => (bool) (int) $row['is_blocked'],
				'initials'      => Formatter::initials( (string) $row['first_name'], (string) $row['last_name'] ),
			);
		}

		$this->success(
			array(
				'items' => $items,
				'total' => $result['total'],
				'pages' => $result['pages'],
				'page'  => $result['page'],
			)
		);
	}

	/**
	 * Müşteri 360° görünümünü döndürür.
	 *
	 * Gizli notlar yalnızca VIEW_CUSTOMER_NOTES yetkisi varsa eklenir.
	 *
	 * @return void
	 */
	public function get_customer(): void {
		$this->verify_nonce();
		$this->verify_capability( Capabilities::MANAGE_CUSTOMERS );

		$id = Sanitizer::int( $this->request(), 'id', 0, 0 );

		/** @var CustomerRepository $customers */
		$customers = $this->container->get( CustomerRepository::class );
		/** @var AppointmentRepository $appointments */
		$appointments = $this->container->get( AppointmentRepository::class );

		$customer = $customers->find( $id );

		if ( ! $customer instanceof Customer ) {
			$this->fail( 'not_found', __( 'Müşteri bulunamadı.', 'kuafor-randevu' ), array(), 404 );
		}

		$history = array();

		foreach ( $appointments->get_customer_history( $id, 50 ) as $row ) {
			$history[] = array(
				'id'        => (int) $row['id'],
				'reference' => (string) $row['reference_code'],
				'date'      => Formatter::date( (string) $row['appointment_date'], false ),
				'time'      => substr( (string) $row['start_time'], 0, 5 ),
				'service'   => (string) $row['service_name'],
				'staff'     => (string) ( $row['staff_full_name'] ?? $row['staff_name'] ),
				'price'     => Formatter::price( (float) $row['price'] ),
				'status'    => (string) $row['status'],
				'statusLabel' => Formatter::status_label( (string) $row['status'] ),
			);
		}

		$response = array(
			'customer' => $this->present_customer( $customer ),
			'history'  => $history,
			'canViewNotes' => Security::can( Capabilities::VIEW_CUSTOMER_NOTES ),
			'notes'    => array(),
		);

		// GİZLİ NOTLAR — ayrı yetki kontrolü.
		if ( Security::can( Capabilities::VIEW_CUSTOMER_NOTES ) ) {
			/** @var CustomerNoteRepository $notes */
			$notes = $this->container->get( CustomerNoteRepository::class );

			foreach ( $notes->get_for_customer( $id ) as $note ) {
				$response['notes'][] = array(
					'id'        => $note->id(),
					'note'      => (string) $note->get( 'note' ),
					'type'      => (string) $note->get( 'type' ),
					'typeLabel' => $note->type_label(),
					'pinned'    => (bool) $note->get( 'is_pinned' ),
					'author'    => $note->author_name(),
					'date'      => Formatter::date( substr( (string) $note->get( 'created_at' ), 0, 10 ), false ),
				);
			}
		}

		$this->success( $response );
	}

	/**
	 * Müşteri bilgilerini günceller.
	 *
	 * @return void
	 */
	public function save_customer(): void {
		$this->verify_nonce();
		$this->verify_capability( Capabilities::MANAGE_CUSTOMERS );

		$request = $this->request();
		$id      = Sanitizer::int( $request, 'id', 0, 0 );

		if ( $id <= 0 ) {
			$this->fail( 'invalid_request', __( 'Geçersiz müşteri.', 'kuafor-randevu' ) );
		}

		/** @var CustomerRepository $repository */
		$repository = $this->container->get( CustomerRepository::class );

		$data = array(
			'first_name' => Sanitizer::text( $request, 'first_name' ),
			'last_name'  => Sanitizer::text( $request, 'last_name' ),
			'email'      => Sanitizer::email( $request, 'email' ),
			'birth_date' => Sanitizer::date( $request, 'birth_date' ),
		);

		if ( '' === $data['birth_date'] ) {
			$data['birth_date'] = null;
		}

		$phone = Sanitizer::phone_field( $request, 'phone' );

		if ( '' !== $phone ) {
			$data['phone'] = $phone;
		}

		if ( ! $repository->update( $id, $data ) ) {
			$this->fail( 'update_failed', __( 'Müşteri güncellenemedi. Bu telefon numarası başka bir müşteriye ait olabilir.', 'kuafor-randevu' ) );
		}

		$this->success( array( 'message' => __( 'Müşteri bilgileri güncellendi.', 'kuafor-randevu' ) ) );
	}

	/**
	 * Müşteriyi kara listeye alır / çıkarır.
	 *
	 * @return void
	 */
	public function block_customer(): void {
		$this->verify_nonce();
		$this->verify_capability( Capabilities::MANAGE_CUSTOMERS );

		$request = $this->request();
		$id      = Sanitizer::int( $request, 'id', 0, 0 );
		$blocked = Sanitizer::bool( $request, 'blocked' );

		/** @var CustomerRepository $repository */
		$repository = $this->container->get( CustomerRepository::class );

		$repository->set_blocked( $id, $blocked );

		$this->success(
			array(
				'message' => $blocked
					? __( 'Müşteri kara listeye alındı.', 'kuafor-randevu' )
					: __( 'Müşteri kara listeden çıkarıldı.', 'kuafor-randevu' ),
				'blocked' => $blocked,
			)
		);
	}

	/* ---------------------------------------------------------------------
	 * GİZLİ MÜŞTERİ NOTLARI — ayrı yetki
	 * ------------------------------------------------------------------ */

	/**
	 * Gizli not ekler.
	 *
	 * @return void
	 */
	public function add_note(): void {
		$this->verify_nonce();
		$this->verify_capability( Capabilities::VIEW_CUSTOMER_NOTES );

		$request     = $this->request();
		$customer_id = Sanitizer::int( $request, 'customer_id', 0, 0 );
		$note        = Sanitizer::textarea( $request, 'note' );
		$type        = Sanitizer::enum( $request, 'type', array_keys( Formatter::note_types() ), 'general' );
		$pinned      = Sanitizer::bool( $request, 'pinned' );

		if ( $customer_id <= 0 || '' === trim( $note ) ) {
			$this->fail( 'invalid_request', __( 'Not metni boş olamaz.', 'kuafor-randevu' ) );
		}

		/** @var CustomerNoteRepository $repository */
		$repository = $this->container->get( CustomerNoteRepository::class );

		$id = $repository->add( $customer_id, $note, $type, $pinned );

		if ( $id <= 0 ) {
			$this->fail( 'insert_failed', __( 'Not kaydedilemedi.', 'kuafor-randevu' ) );
		}

		$saved = $repository->find( $id );

		$this->success(
			array(
				'message' => __( 'Not eklendi.', 'kuafor-randevu' ),
				'note'    => array(
					'id'        => $id,
					'note'      => $note,
					'type'      => $type,
					'typeLabel' => Formatter::note_types()[ $type ] ?? $type,
					'pinned'    => $pinned,
					'author'    => null === $saved ? '' : $saved->author_name(),
					'date'      => Formatter::date( DateTimeHelper::today(), false ),
				),
			)
		);
	}

	/**
	 * Gizli notu siler.
	 *
	 * @return void
	 */
	public function delete_note(): void {
		$this->verify_nonce();
		$this->verify_capability( Capabilities::VIEW_CUSTOMER_NOTES );

		$id = Sanitizer::int( $this->request(), 'id', 0, 0 );

		/** @var CustomerNoteRepository $repository */
		$repository = $this->container->get( CustomerNoteRepository::class );

		$repository->delete( $id );

		$this->success( array( 'message' => __( 'Not silindi.', 'kuafor-randevu' ) ) );
	}

	/* ---------------------------------------------------------------------
	 * KATEGORİ & HİZMET
	 * ------------------------------------------------------------------ */

	/**
	 * Kategori ekler / günceller.
	 *
	 * @return void
	 */
	public function save_category(): void {
		$this->verify_nonce();
		$this->verify_capability( Capabilities::MANAGE_SERVICES );

		$request = $this->request();
		$id      = Sanitizer::int( $request, 'id', 0, 0 );
		$name    = Sanitizer::text( $request, 'name' );

		if ( '' === trim( $name ) ) {
			$this->fail( 'invalid_request', __( 'Kategori adı zorunludur.', 'kuafor-randevu' ), array( 'name' => __( 'Kategori adı zorunludur.', 'kuafor-randevu' ) ) );
		}

		/** @var CategoryRepository $repository */
		$repository = $this->container->get( CategoryRepository::class );
		/** @var SettingsService $settings */
		$settings = $this->container->get( SettingsService::class );

		$data = array(
			'branch_id'   => $settings->branch_id(),
			'name'        => $name,
			'slug'        => Sanitizer::slug( Sanitizer::text( $request, 'slug' ), $name ),
			'description' => Sanitizer::textarea( $request, 'description' ),
			'image_id'    => Sanitizer::int( $request, 'image_id', 0, 0 ),
			'color'       => Sanitizer::color( $request, 'color' ),
			'sort_order'  => Sanitizer::int( $request, 'sort_order', 0, 0 ),
			'is_active'   => Sanitizer::bool( $request, 'is_active' ) ? 1 : 0,
		);

		if ( $id > 0 ) {
			$repository->update( $id, $data );
		} else {
			$id = $repository->insert( $data );
		}

		if ( $id <= 0 ) {
			$this->fail( 'save_failed', __( 'Kategori kaydedilemedi.', 'kuafor-randevu' ) );
		}

		$this->success(
			array(
				'message' => __( 'Kategori kaydedildi.', 'kuafor-randevu' ),
				'id'      => $id,
			)
		);
	}

	/**
	 * Kategoriyi siler.
	 *
	 * @return void
	 */
	public function delete_category(): void {
		$this->verify_nonce();
		$this->verify_capability( Capabilities::MANAGE_SERVICES );

		$id = Sanitizer::int( $this->request(), 'id', 0, 0 );

		/** @var CategoryRepository $repository */
		$repository = $this->container->get( CategoryRepository::class );

		$repository->delete( $id );

		$this->success( array( 'message' => __( 'Kategori silindi. Bağlı hizmetler kategorisiz olarak korundu.', 'kuafor-randevu' ) ) );
	}

	/**
	 * Hizmet ekler / günceller.
	 *
	 * @return void
	 */
	public function save_service(): void {
		$this->verify_nonce();
		$this->verify_capability( Capabilities::MANAGE_SERVICES );

		$request = $this->request();
		$id      = Sanitizer::int( $request, 'id', 0, 0 );
		$name    = Sanitizer::text( $request, 'name' );

		$errors = array();

		if ( '' === trim( $name ) ) {
			$errors['name'] = __( 'Hizmet adı zorunludur.', 'kuafor-randevu' );
		}

		$duration = Sanitizer::int( $request, 'duration', 30, 5, 720 );

		if ( ! empty( $errors ) ) {
			$this->fail( 'validation_failed', reset( $errors ), $errors );
		}

		/** @var ServiceRepository $repository */
		$repository = $this->container->get( ServiceRepository::class );
		/** @var SettingsService $settings */
		$settings = $this->container->get( SettingsService::class );

		$sale_price = Sanitizer::decimal( $request, 'sale_price', 0 );

		$data = array(
			'branch_id'     => $settings->branch_id(),
			'category_id'   => Sanitizer::int( $request, 'category_id', 0, 0 ),
			'name'          => $name,
			'slug'          => Sanitizer::slug( Sanitizer::text( $request, 'slug' ), $name ),
			'description'   => Sanitizer::textarea( $request, 'description' ),
			'duration'      => $duration,
			'buffer_before' => Sanitizer::int( $request, 'buffer_before', 0, 0, 120 ),
			'buffer_after'  => Sanitizer::int( $request, 'buffer_after', 0, 0, 120 ),
			'price'         => Sanitizer::decimal( $request, 'price', 0 ),
			'sale_price'    => $sale_price > 0 ? $sale_price : null,
			'image_id'      => Sanitizer::int( $request, 'image_id', 0, 0 ),
			'color'         => Sanitizer::color( $request, 'color', '' ),
			'sort_order'    => Sanitizer::int( $request, 'sort_order', 0, 0 ),
			'is_active'     => Sanitizer::bool( $request, 'is_active' ) ? 1 : 0,
		);

		if ( $id > 0 ) {
			$repository->update( $id, $data );
		} else {
			$id = $repository->insert( $data );
		}

		if ( $id <= 0 ) {
			$this->fail( 'save_failed', __( 'Hizmet kaydedilemedi.', 'kuafor-randevu' ) );
		}

		// Hizmeti verebilecek personel eşleşmelerini güncelle.
		if ( isset( $request['staff_ids'] ) ) {
			/** @var StaffRepository $staff_repository */
			$staff_repository = $this->container->get( StaffRepository::class );

			$staff_ids = Sanitizer::id_list( $request, 'staff_ids' );

			foreach ( $staff_repository->get_active( $settings->branch_id() ) as $member ) {
				$current = $staff_repository->get_service_ids( $member->id() );
				$has     = in_array( $id, $current, true );
				$should  = in_array( $member->id(), $staff_ids, true );

				if ( $has === $should ) {
					continue;
				}

				$current = $should
					? array_merge( $current, array( $id ) )
					: array_diff( $current, array( $id ) );

				$staff_repository->sync_services( $member->id(), $current );
			}
		}

		$this->success(
			array(
				'message' => __( 'Hizmet kaydedildi.', 'kuafor-randevu' ),
				'id'      => $id,
			)
		);
	}

	/**
	 * Hizmeti siler veya pasife alır.
	 *
	 * @return void
	 */
	public function delete_service(): void {
		$this->verify_nonce();
		$this->verify_capability( Capabilities::MANAGE_SERVICES );

		$id = Sanitizer::int( $this->request(), 'id', 0, 0 );

		/** @var ServiceRepository $repository */
		$repository = $this->container->get( ServiceRepository::class );

		/*
		 * Randevusu olan hizmet silinmez, pasife alınır: geçmiş
		 * randevuların raporları bozulmasın.
		 */
		if ( $repository->has_appointments( $id ) ) {
			$repository->update( $id, array( 'is_active' => 0 ) );

			$this->success(
				array(
					'message'     => __( 'Bu hizmete ait randevu kayıtları bulunduğu için hizmet silinmedi, pasife alındı.', 'kuafor-randevu' ),
					'deactivated' => true,
				)
			);
		}

		$repository->delete( $id );

		$this->success(
			array(
				'message'     => __( 'Hizmet silindi.', 'kuafor-randevu' ),
				'deactivated' => false,
			)
		);
	}

	/**
	 * Canlı arama ve kategori filtresiyle hizmet listesi döndürür.
	 *
	 * @return void
	 */
	public function search_services(): void {
		$this->verify_nonce();
		$this->verify_capability( Capabilities::MANAGE_SERVICES );

		$request = $this->request();

		$term        = mb_strtolower( Sanitizer::text( $request, 'search' ), 'UTF-8' );
		$category_id = Sanitizer::int( $request, 'category_id', 0, 0 );
		$status      = Sanitizer::enum( $request, 'status', array( 'all', 'active', 'inactive' ), 'all' );

		/** @var ServiceRepository $services */
		$services = $this->container->get( ServiceRepository::class );
		/** @var StaffRepository $staff */
		$staff = $this->container->get( StaffRepository::class );
		/** @var SettingsService $settings */
		$settings = $this->container->get( SettingsService::class );

		$branch_id = $settings->branch_id();

		// Personel eşleşmelerini tek seferde yükle (N+1 önlenir).
		$staff_map = array();

		foreach ( $staff->get_active( $branch_id ) as $member ) {
			foreach ( $staff->get_service_ids( $member->id() ) as $service_id ) {
				$staff_map[ $service_id ][] = $member->id();
			}
		}

		$items = array();

		foreach ( $services->get_with_category( $branch_id ) as $row ) {
			$service_id = (int) $row['id'];

			if ( $category_id > 0 && (int) $row['category_id'] !== $category_id ) {
				continue;
			}

			if ( 'active' === $status && empty( $row['is_active'] ) ) {
				continue;
			}

			if ( 'inactive' === $status && ! empty( $row['is_active'] ) ) {
				continue;
			}

			if ( '' !== $term ) {
				$haystack = mb_strtolower(
					(string) $row['name'] . ' ' . (string) ( $row['category_name'] ?? '' ) . ' ' . (string) $row['description'],
					'UTF-8'
				);

				if ( false === mb_strpos( $haystack, $term ) ) {
					continue;
				}
			}

			$sale = ( null !== $row['sale_price'] && (float) $row['sale_price'] > 0 );

			$items[] = array(
				'id'            => $service_id,
				'name'          => (string) $row['name'],
				'description'   => (string) $row['description'],
				'categoryId'    => (int) $row['category_id'],
				'categoryName'  => (string) ( $row['category_name'] ?? __( 'Kategorisiz', 'kuafor-randevu' ) ),
				'categoryColor' => (string) ( $row['category_color'] ?? '#e5e7eb' ),
				'duration'      => (int) $row['duration'],
				'durationLabel' => Formatter::duration( (int) $row['duration'] ),
				'bufferBefore'  => (int) $row['buffer_before'],
				'bufferAfter'   => (int) $row['buffer_after'],
				'price'         => (float) $row['price'],
				'priceLabel'    => Formatter::price( (float) $row['price'] ),
				'salePrice'     => $sale ? (float) $row['sale_price'] : null,
				'salePriceLabel' => $sale ? Formatter::price( (float) $row['sale_price'] ) : '',
				'imageId'       => (int) $row['image_id'],
				'imageUrl'      => (int) $row['image_id'] > 0
					? (string) wp_get_attachment_image_url( (int) $row['image_id'], 'thumbnail' )
					: '',
				'color'         => (string) $row['color'],
				'isActive'      => ! empty( $row['is_active'] ),
				'staffIds'      => $staff_map[ $service_id ] ?? array(),
				'staffCount'    => count( $staff_map[ $service_id ] ?? array() ),
			);
		}

		$this->success(
			array(
				'items' => $items,
				'total' => count( $items ),
			)
		);
	}

	/**
	 * Hizmetlerde toplu işlem uygular.
	 *
	 * Desteklenen işlemler: delete, activate, deactivate, price, duration.
	 *
	 * @return void
	 */
	public function bulk_services(): void {
		$this->verify_nonce();
		$this->verify_capability( Capabilities::MANAGE_SERVICES );

		$request = $this->request();

		$operation = Sanitizer::enum(
			$request,
			'operation',
			array( 'delete', 'activate', 'deactivate', 'price', 'duration' ),
			''
		);

		$ids = Sanitizer::id_list( $request, 'ids' );

		if ( '' === $operation || empty( $ids ) ) {
			$this->fail( 'invalid_request', __( 'Lütfen işlem ve en az bir hizmet seçiniz.', 'kuafor-randevu' ) );
		}

		/** @var ServiceRepository $services */
		$services = $this->container->get( ServiceRepository::class );

		$affected    = 0;
		$deactivated = 0;

		switch ( $operation ) {
			case 'delete':
				foreach ( $ids as $id ) {
					/*
					 * Randevusu olan hizmet silinmez, pasife alınır:
					 * geçmiş raporların bozulmaması için.
					 */
					if ( $services->has_appointments( $id ) ) {
						$services->update( $id, array( 'is_active' => 0 ) );
						++$deactivated;
						continue;
					}

					if ( $services->delete( $id ) ) {
						++$affected;
					}
				}
				break;

			case 'activate':
			case 'deactivate':
				$value = ( 'activate' === $operation ) ? 1 : 0;

				foreach ( $ids as $id ) {
					if ( $services->update( $id, array( 'is_active' => $value ) ) ) {
						++$affected;
					}
				}
				break;

			case 'price':
				$mode   = Sanitizer::enum( $request, 'mode', array( 'set', 'increase', 'decrease' ), 'set' );
				$amount = Sanitizer::decimal( $request, 'amount', 0 );
				$is_pct = Sanitizer::bool( $request, 'percent' );

				foreach ( $ids as $id ) {
					$service = $services->find( $id );

					if ( null === $service ) {
						continue;
					}

					$current = (float) $service->get( 'price', 0 );
					$next    = $this->apply_bulk_amount( $current, $mode, $amount, $is_pct );

					if ( $services->update( $id, array( 'price' => round( max( 0, $next ), 2 ) ) ) ) {
						++$affected;
					}
				}
				break;

			case 'duration':
				$mode   = Sanitizer::enum( $request, 'mode', array( 'set', 'increase', 'decrease' ), 'set' );
				$amount = Sanitizer::decimal( $request, 'amount', 0 );
				$is_pct = Sanitizer::bool( $request, 'percent' );

				foreach ( $ids as $id ) {
					$service = $services->find( $id );

					if ( null === $service ) {
						continue;
					}

					$current = (float) $service->get( 'duration', 30 );
					$next    = $this->apply_bulk_amount( $current, $mode, $amount, $is_pct );

					// Süre 5-720 dakika aralığında ve 1 dakika çözünürlüğünde tutulur.
					$next = max( 5, min( 720, (int) round( $next ) ) );

					if ( $services->update( $id, array( 'duration' => $next ) ) ) {
						++$affected;
					}
				}
				break;
		}

		$messages = array(
			'delete'     => __( '%d hizmet silindi.', 'kuafor-randevu' ),
			'activate'   => __( '%d hizmet aktifleştirildi.', 'kuafor-randevu' ),
			'deactivate' => __( '%d hizmet pasife alındı.', 'kuafor-randevu' ),
			'price'      => __( '%d hizmetin fiyatı güncellendi.', 'kuafor-randevu' ),
			'duration'   => __( '%d hizmetin süresi güncellendi.', 'kuafor-randevu' ),
		);

		/* translators: %d: etkilenen hizmet sayısı */
		$message = sprintf( $messages[ $operation ], $affected );

		if ( $deactivated > 0 ) {
			$message .= ' ' . sprintf(
				/* translators: %d: pasife alınan hizmet sayısı */
				__( '%d hizmet randevu kaydı bulunduğu için silinmedi, pasife alındı.', 'kuafor-randevu' ),
				$deactivated
			);
		}

		$this->success(
			array(
				'message'     => $message,
				'affected'    => $affected,
				'deactivated' => $deactivated,
			)
		);
	}

	/**
	 * Toplu fiyat/süre güncellemesinde yeni değeri hesaplar.
	 *
	 * @param float  $current Mevcut değer.
	 * @param string $mode    set | increase | decrease.
	 * @param float  $amount  Miktar.
	 * @param bool   $percent Yüzde mi?
	 * @return float
	 */
	private function apply_bulk_amount( float $current, string $mode, float $amount, bool $percent ): float {
		if ( 'set' === $mode ) {
			return $amount;
		}

		$delta = $percent ? ( $current * $amount / 100 ) : $amount;

		return ( 'increase' === $mode ) ? $current + $delta : $current - $delta;
	}

	/**
	 * CSV içeriğinden hizmet içe aktarır.
	 *
	 * Beklenen sütunlar (başlık satırı zorunlu):
	 *   kategori;hizmet;sure;fiyat;indirimli_fiyat;aciklama;aktif
	 *
	 * @return void
	 */
	public function import_services(): void {
		$this->verify_nonce();
		$this->verify_capability( Capabilities::MANAGE_SERVICES );

		$request = $this->request();

		// Ham CSV metni; dosya istemcide okunup gönderilir.
		$raw = isset( $request['csv'] ) && is_string( $request['csv'] )
			? sanitize_textarea_field( wp_unslash( $request['csv'] ) )
			: '';

		if ( '' === trim( $raw ) ) {
			$this->fail( 'empty_csv', __( 'CSV içeriği boş.', 'kuafor-randevu' ) );
		}

		/** @var ServiceRepository $services */
		$services = $this->container->get( ServiceRepository::class );
		/** @var CategoryRepository $categories */
		$categories = $this->container->get( CategoryRepository::class );
		/** @var SettingsService $settings */
		$settings = $this->container->get( SettingsService::class );

		$branch_id = $settings->branch_id();

		// Mevcut kategorileri ada göre indeksle.
		$category_index = array();

		foreach ( $categories->get_all_with_counts( $branch_id ) as $row ) {
			$category_index[ mb_strtolower( (string) $row['name'], 'UTF-8' ) ] = (int) $row['id'];
		}

		$lines = preg_split( '/\r\n|\r|\n/', trim( $raw ) );

		if ( ! is_array( $lines ) || count( $lines ) < 2 ) {
			$this->fail( 'invalid_csv', __( 'CSV en az bir başlık ve bir veri satırı içermelidir.', 'kuafor-randevu' ) );
		}

		// Ayırıcıyı başlık satırından tespit et (noktalı virgül veya virgül).
		$header    = array_shift( $lines );
		$delimiter = ( substr_count( $header, ';' ) >= substr_count( $header, ',' ) ) ? ';' : ',';

		$created            = 0;
		$updated            = 0;
		$created_categories = 0;
		$skipped            = 0;

		foreach ( $lines as $line ) {
			if ( '' === trim( $line ) ) {
				continue;
			}

			$cells = str_getcsv( $line, $delimiter );

			$category_name = isset( $cells[0] ) ? trim( (string) $cells[0] ) : '';
			$service_name  = isset( $cells[1] ) ? trim( (string) $cells[1] ) : '';

			if ( '' === $service_name ) {
				++$skipped;
				continue;
			}

			// Kategori yoksa oluştur.
			$category_id = 0;

			if ( '' !== $category_name ) {
				$key = mb_strtolower( $category_name, 'UTF-8' );

				if ( isset( $category_index[ $key ] ) ) {
					$category_id = $category_index[ $key ];
				} else {
					$category_id = $categories->insert(
						array(
							'branch_id' => $branch_id,
							'name'      => $category_name,
							'slug'      => Sanitizer::slug( '', $category_name ),
							'color'     => '#c2185b',
							'is_active' => 1,
						)
					);

					if ( $category_id > 0 ) {
						$category_index[ $key ] = $category_id;
						++$created_categories;
					}
				}
			}

			$duration = isset( $cells[2] ) ? (int) preg_replace( '/[^0-9]/', '', (string) $cells[2] ) : 30;
			$duration = max( 5, min( 720, $duration > 0 ? $duration : 30 ) );

			$price      = isset( $cells[3] ) ? Sanitizer::to_float( (string) $cells[3] ) : 0.0;
			$sale_price = isset( $cells[4] ) ? Sanitizer::to_float( (string) $cells[4] ) : 0.0;

			$description = isset( $cells[5] ) ? sanitize_textarea_field( (string) $cells[5] ) : '';

			$active = true;

			if ( isset( $cells[6] ) ) {
				$flag   = mb_strtolower( trim( (string) $cells[6] ), 'UTF-8' );
				$active = ! in_array( $flag, array( '0', 'hayır', 'hayir', 'no', 'pasif', 'false' ), true );
			}

			$data = array(
				'branch_id'   => $branch_id,
				'category_id' => $category_id,
				'name'        => sanitize_text_field( $service_name ),
				'slug'        => Sanitizer::slug( '', $service_name ),
				'description' => $description,
				'duration'    => $duration,
				'price'       => $price,
				'sale_price'  => $sale_price > 0 ? $sale_price : null,
				'is_active'   => $active ? 1 : 0,
			);

			// Aynı ada sahip hizmet varsa güncelle, yoksa oluştur.
			$existing = $services->find_by(
				array(
					'branch_id' => $branch_id,
					'name'      => $data['name'],
				)
			);

			if ( null !== $existing ) {
				$services->update( $existing->id(), $data );
				++$updated;
				continue;
			}

			if ( $services->insert( $data ) > 0 ) {
				++$created;
			} else {
				++$skipped;
			}
		}

		$this->success(
			array(
				'message' => sprintf(
					/* translators: 1: eklenen, 2: güncellenen, 3: yeni kategori, 4: atlanan */
					__( '%1$d hizmet eklendi, %2$d hizmet güncellendi, %3$d yeni kategori oluşturuldu, %4$d satır atlandı.', 'kuafor-randevu' ),
					$created,
					$updated,
					$created_categories,
					$skipped
				),
				'created' => $created,
				'updated' => $updated,
				'skipped' => $skipped,
			)
		);
	}

	/**
	 * Hizmet vitrini (modül) ayarlarını kaydeder.
	 *
	 * @return void
	 */
	public function save_services_module(): void {
		$this->verify_nonce();
		$this->verify_capability( Capabilities::MANAGE_SETTINGS );

		$request = $this->request();

		/** @var SettingsService $settings */
		$settings = $this->container->get( SettingsService::class );

		$template = Sanitizer::int( $request, 'template', 1, 1, 3 );

		$settings->update_section(
			'services_module',
			array(
				'template'         => $template,
				'title'            => Sanitizer::text( $request, 'title' ),
				'subtitle'         => Sanitizer::text( $request, 'subtitle' ),
				'description'      => Sanitizer::textarea( $request, 'description' ),
				'show_header'      => Sanitizer::bool( $request, 'show_header' ),
				'show_image'       => Sanitizer::bool( $request, 'show_image' ),
				'show_category'    => Sanitizer::bool( $request, 'show_category' ),
				'show_price'       => Sanitizer::bool( $request, 'show_price' ),
				'show_duration'    => Sanitizer::bool( $request, 'show_duration' ),
				'show_staff'       => Sanitizer::bool( $request, 'show_staff' ),
				'show_description' => Sanitizer::bool( $request, 'show_description' ),
				'show_button'      => Sanitizer::bool( $request, 'show_button' ),
				'button_text'      => Sanitizer::text( $request, 'button_text' ),
				'button_link'      => Sanitizer::url( $request, 'button_link' ),
				'hover_effect'     => Sanitizer::enum( $request, 'hover_effect', array( 'none', 'lift', 'zoom', 'glow' ), 'lift' ),
				'animation'        => Sanitizer::enum( $request, 'animation', array( 'none', 'fade', 'fade-up', 'scale' ), 'fade-up' ),
				'card_radius'      => Sanitizer::int( $request, 'card_radius', 18, 0, 40 ),
				'card_shadow'      => Sanitizer::enum( $request, 'card_shadow', array( 'none', 'soft', 'medium', 'strong' ), 'soft' ),
				'columns'          => Sanitizer::int( $request, 'columns', 3, 1, 6 ),
				'columns_mobile'   => Sanitizer::int( $request, 'columns_mobile', 1, 1, 3 ),
				'padding'          => Sanitizer::int( $request, 'padding', 24, 0, 80 ),
				'margin'           => Sanitizer::int( $request, 'margin', 0, 0, 120 ),
				'limit'            => Sanitizer::int( $request, 'limit', 0, 0, 200 ),
				'orderby'          => Sanitizer::enum(
					$request,
					'orderby',
					array( 'sort_order', 'name', 'price', 'duration', 'id' ),
					'sort_order'
				),
				'order'            => Sanitizer::enum( $request, 'order', array( 'ASC', 'DESC' ), 'ASC' ),
			)
		);

		$this->success( array( 'message' => __( 'Hizmet tasarımı kaydedildi.', 'kuafor-randevu' ) ) );
	}

	/* ---------------------------------------------------------------------
	 * PERSONEL
	 * ------------------------------------------------------------------ */

	/**
	 * Personel ekler / günceller (yetkili hizmetler ve mesai dahil).
	 *
	 * @return void
	 */
	public function save_staff(): void {
		$this->verify_nonce();
		$this->verify_capability( Capabilities::MANAGE_STAFF );

		$request = $this->request();
		$id      = Sanitizer::int( $request, 'id', 0, 0 );

		$first = Sanitizer::text( $request, 'first_name' );
		$last  = Sanitizer::text( $request, 'last_name' );

		if ( '' === trim( $first ) ) {
			$this->fail(
				'validation_failed',
				__( 'Personel adı zorunludur.', 'kuafor-randevu' ),
				array( 'first_name' => __( 'Personel adı zorunludur.', 'kuafor-randevu' ) )
			);
		}

		/** @var StaffRepository $repository */
		$repository = $this->container->get( StaffRepository::class );
		/** @var SettingsService $settings */
		$settings = $this->container->get( SettingsService::class );

		$data = array(
			'branch_id'  => $settings->branch_id(),
			'first_name' => $first,
			'last_name'  => $last,
			'phone'      => Sanitizer::phone_field( $request, 'phone' ),
			'email'      => Sanitizer::email( $request, 'email' ),
			'title'      => Sanitizer::text( $request, 'title' ),
			'specialty'  => Sanitizer::text( $request, 'specialty' ),
			'bio'        => Sanitizer::textarea( $request, 'bio' ),
			'photo_id'   => Sanitizer::int( $request, 'photo_id', 0, 0 ),
			'color'      => Sanitizer::color( $request, 'color', '#7c3aed' ),
			'sort_order' => Sanitizer::int( $request, 'sort_order', 0, 0 ),
			'is_active'  => Sanitizer::bool( $request, 'is_active' ) ? 1 : 0,
		);

		if ( $id > 0 ) {
			$repository->update( $id, $data );
		} else {
			$id = $repository->insert( $data );
		}

		if ( $id <= 0 ) {
			$this->fail( 'save_failed', __( 'Personel kaydedilemedi.', 'kuafor-randevu' ) );
		}

		// Yetkili olduğu hizmetler.
		if ( isset( $request['service_ids'] ) ) {
			$repository->sync_services( $id, Sanitizer::id_list( $request, 'service_ids' ) );
		}

		// Haftalık mesai.
		if ( isset( $request['schedule'] ) && is_array( $request['schedule'] ) ) {
			$repository->save_schedule( $id, $this->sanitize_schedule( $request['schedule'] ) );
		}

		$this->success(
			array(
				'message' => __( 'Personel kaydedildi.', 'kuafor-randevu' ),
				'id'      => $id,
			)
		);
	}

	/**
	 * Personeli siler veya pasife alır.
	 *
	 * @return void
	 */
	public function delete_staff(): void {
		$this->verify_nonce();
		$this->verify_capability( Capabilities::MANAGE_STAFF );

		$id = Sanitizer::int( $this->request(), 'id', 0, 0 );

		/** @var StaffRepository $repository */
		$repository = $this->container->get( StaffRepository::class );

		if ( $repository->has_appointments( $id ) ) {
			$repository->update( $id, array( 'is_active' => 0 ) );

			$this->success(
				array(
					'message'     => __( 'Bu personele ait randevu kayıtları bulunduğu için personel silinmedi, pasife alındı.', 'kuafor-randevu' ),
					'deactivated' => true,
				)
			);
		}

		$repository->delete( $id );

		$this->success(
			array(
				'message'     => __( 'Personel silindi.', 'kuafor-randevu' ),
				'deactivated' => false,
			)
		);
	}

	/**
	 * Personel ayrıntılarını döndürür (hizmetler, mesai, izinler).
	 *
	 * @return void
	 */
	public function get_staff_detail(): void {
		$this->verify_nonce();
		$this->verify_capability( Capabilities::MANAGE_STAFF );

		$id = Sanitizer::int( $this->request(), 'id', 0, 0 );

		/** @var StaffRepository $repository */
		$repository = $this->container->get( StaffRepository::class );

		$member = $repository->find( $id );

		if ( ! $member instanceof Staff ) {
			$this->fail( 'not_found', __( 'Personel bulunamadı.', 'kuafor-randevu' ), array(), 404 );
		}

		$this->success(
			array(
				'staff'      => array_merge(
					$member->to_public_array(),
					array(
						'firstName' => (string) $member->get( 'first_name' ),
						'lastName'  => (string) $member->get( 'last_name' ),
						'phone'     => Formatter::phone( (string) $member->get( 'phone' ) ),
						'email'     => (string) $member->get( 'email' ),
						'photoId'   => (int) $member->get( 'photo_id' ),
						'isActive'  => (bool) $member->get( 'is_active' ),
					)
				),
				'serviceIds' => $repository->get_service_ids( $id ),
				'schedule'   => $repository->get_schedule( $id ),
				'timeoff'    => $repository->get_timeoff( $id ),
			)
		);
	}

	/**
	 * Personel izni ekler.
	 *
	 * @return void
	 */
	public function add_timeoff(): void {
		$this->verify_nonce();
		$this->verify_capability( Capabilities::MANAGE_STAFF );

		$request  = $this->request();
		$staff_id = Sanitizer::int( $request, 'staff_id', 0, 0 );
		$start    = Sanitizer::date( $request, 'start_date' );
		$end      = Sanitizer::date( $request, 'end_date' );

		if ( $staff_id <= 0 || '' === $start ) {
			$this->fail( 'invalid_request', __( 'Geçerli bir izin tarihi giriniz.', 'kuafor-randevu' ) );
		}

		if ( '' === $end || $end < $start ) {
			$end = $start;
		}

		$start_time = Sanitizer::time( $request, 'start_time' );
		$end_time   = Sanitizer::time( $request, 'end_time' );

		/** @var StaffRepository $repository */
		$repository = $this->container->get( StaffRepository::class );

		$id = $repository->add_timeoff(
			array(
				'staff_id'   => $staff_id,
				'start_date' => $start,
				'end_date'   => $end,
				// Saat girilmemişse tam gün izin.
				'start_time' => '' !== $start_time ? $start_time . ':00' : null,
				'end_time'   => '' !== $end_time ? $end_time . ':00' : null,
				'reason'     => Sanitizer::text( $request, 'reason' ),
			)
		);

		if ( $id <= 0 ) {
			$this->fail( 'save_failed', __( 'İzin kaydedilemedi.', 'kuafor-randevu' ) );
		}

		$this->success(
			array(
				'message' => __( 'İzin eklendi.', 'kuafor-randevu' ),
				'id'      => $id,
			)
		);
	}

	/**
	 * Personel iznini siler.
	 *
	 * @return void
	 */
	public function delete_timeoff(): void {
		$this->verify_nonce();
		$this->verify_capability( Capabilities::MANAGE_STAFF );

		$request = $this->request();

		/** @var StaffRepository $repository */
		$repository = $this->container->get( StaffRepository::class );

		$repository->delete_timeoff(
			Sanitizer::int( $request, 'id', 0, 0 ),
			Sanitizer::int( $request, 'staff_id', 0, 0 )
		);

		$this->success( array( 'message' => __( 'İzin silindi.', 'kuafor-randevu' ) ) );
	}

	/* ---------------------------------------------------------------------
	 * TATİLLER
	 * ------------------------------------------------------------------ */

	/**
	 * Tatil ekler / günceller.
	 *
	 * @return void
	 */
	public function save_holiday(): void {
		$this->verify_nonce();
		$this->verify_capability( Capabilities::MANAGE_SETTINGS );

		$request = $this->request();
		$id      = Sanitizer::int( $request, 'id', 0, 0 );
		$title   = Sanitizer::text( $request, 'title' );
		$date    = Sanitizer::date( $request, 'date' );

		if ( '' === trim( $title ) || '' === $date ) {
			$this->fail( 'invalid_request', __( 'Tatil adı ve tarihi zorunludur.', 'kuafor-randevu' ) );
		}

		$end = Sanitizer::date( $request, 'end_date' );

		/** @var HolidayRepository $repository */
		$repository = $this->container->get( HolidayRepository::class );
		/** @var SettingsService $settings */
		$settings = $this->container->get( SettingsService::class );

		$data = array(
			'branch_id'    => $settings->branch_id(),
			'title'        => $title,
			'date'         => $date,
			'end_date'     => ( '' !== $end && $end >= $date ) ? $end : null,
			'is_recurring' => Sanitizer::bool( $request, 'is_recurring' ) ? 1 : 0,
			'type'         => 'custom',
		);

		if ( $id > 0 ) {
			$repository->update( $id, $data );
		} else {
			$id = $repository->insert( $data );
		}

		$this->success(
			array(
				'message' => __( 'Tatil günü kaydedildi.', 'kuafor-randevu' ),
				'id'      => $id,
			)
		);
	}

	/**
	 * Tatili siler.
	 *
	 * @return void
	 */
	public function delete_holiday(): void {
		$this->verify_nonce();
		$this->verify_capability( Capabilities::MANAGE_SETTINGS );

		/** @var HolidayRepository $repository */
		$repository = $this->container->get( HolidayRepository::class );

		$repository->delete( Sanitizer::int( $this->request(), 'id', 0, 0 ) );

		$this->success( array( 'message' => __( 'Tatil günü silindi.', 'kuafor-randevu' ) ) );
	}

	/**
	 * Resmi tatilleri içe aktarır.
	 *
	 * @return void
	 */
	public function import_holidays(): void {
		$this->verify_nonce();
		$this->verify_capability( Capabilities::MANAGE_SETTINGS );

		/** @var HolidayService $service */
		$service = $this->container->get( HolidayService::class );
		/** @var SettingsService $settings */
		$settings = $this->container->get( SettingsService::class );

		$count = $service->import_official( $settings->branch_id(), 3 );

		$this->success(
			array(
				'message' => sprintf(
					/* translators: %d: eklenen tatil sayısı */
					__( '%d resmi tatil günü eklendi.', 'kuafor-randevu' ),
					$count
				),
				'count'   => $count,
			)
		);
	}

	/* ---------------------------------------------------------------------
	 * AYARLAR
	 * ------------------------------------------------------------------ */

	/**
	 * Ayarları kaydeder.
	 *
	 * @return void
	 */
	public function save_settings(): void {
		$this->verify_nonce();
		$this->verify_capability( Capabilities::MANAGE_SETTINGS );

		$request = $this->request();
		$section = Sanitizer::enum( $request, 'section', array( 'business', 'booking', 'wizard', 'notify' ), '' );

		if ( '' === $section ) {
			$this->fail( 'invalid_section', __( 'Geçersiz ayar bölümü.', 'kuafor-randevu' ) );
		}

		/** @var SettingsService $settings */
		$settings = $this->container->get( SettingsService::class );

		switch ( $section ) {
			case 'business':
				$this->save_business_settings( $request );
				break;

			case 'booking':
				$settings->update_section(
					'booking',
					array(
						'min_lead_days'            => Sanitizer::int( $request, 'min_lead_days', 1, 0, 90 ),
						'max_advance_days'         => Sanitizer::int( $request, 'max_advance_days', 14, 1, 365 ),
						'allow_same_day'           => Sanitizer::bool( $request, 'allow_same_day' ),
						'slot_interval'            => Sanitizer::int( $request, 'slot_interval', 15, 5, 120 ),
						'require_admin_approval'   => Sanitizer::bool( $request, 'require_admin_approval' ),
						'customer_can_cancel'      => Sanitizer::bool( $request, 'customer_can_cancel' ),
						'customer_can_reschedule'  => Sanitizer::bool( $request, 'customer_can_reschedule' ),
						'hold_pending_slots'       => true, // Beklemede olan saat her zaman rezerve edilir.
						'max_pending_per_customer' => Sanitizer::int( $request, 'max_pending_per_customer', 2, 0, 20 ),
						'block_after_no_show'      => Sanitizer::int( $request, 'block_after_no_show', 3, 0, 20 ),
						'auto_assign_staff'        => Sanitizer::bool( $request, 'auto_assign_staff' ),
					)
				);
				break;

			case 'wizard':
				$settings->update_section(
					'wizard',
					array(
						'show_prices'     => Sanitizer::bool( $request, 'show_prices' ),
						'show_staff_step' => Sanitizer::bool( $request, 'show_staff_step' ),
						'require_email'   => Sanitizer::bool( $request, 'require_email' ),
						'terms_required'  => Sanitizer::bool( $request, 'terms_required' ),
						'primary_color'   => Sanitizer::color( $request, 'primary_color' ),
						'accent_color'    => Sanitizer::color( $request, 'accent_color', '#7c3aed' ),
						'radius'          => Sanitizer::int( $request, 'radius', 16, 0, 40 ),
						'theme'           => Sanitizer::enum( $request, 'theme', array( 'light', 'dark' ), 'light' ),
						'kvkk_page_id'    => Sanitizer::int( $request, 'kvkk_page_id', 0, 0 ),
						'kvkk_text'       => Sanitizer::rich_text( $request, 'kvkk_text' ),
						'success_message' => Sanitizer::textarea( $request, 'success_message' ),
					)
				);
				break;

			case 'notify':
				$settings->update_section(
					'notify',
					array(
						'admin_panel' => true, // Panel bildirimi kapatılamaz.
						'email'       => Sanitizer::bool( $request, 'email' ),
						'sms'         => Sanitizer::bool( $request, 'sms' ),
						'whatsapp'    => Sanitizer::bool( $request, 'whatsapp' ),
						'admin_email' => Sanitizer::email( $request, 'admin_email' ),
						'providers'   => array(
							'sms'      => array(
								'driver'  => Sanitizer::text( $request, 'sms_driver' ),
								'api_key' => Sanitizer::text( $request, 'sms_api_key' ),
								'sender'  => Sanitizer::text( $request, 'sms_sender' ),
							),
							'whatsapp' => array(
								'driver'   => Sanitizer::text( $request, 'whatsapp_driver' ),
								'api_key'  => Sanitizer::text( $request, 'whatsapp_api_key' ),
								'phone_id' => Sanitizer::text( $request, 'whatsapp_phone_id' ),
							),
						),
					)
				);
				break;
		}

		$this->success( array( 'message' => __( 'Ayarlar kaydedildi.', 'kuafor-randevu' ) ) );
	}

	/* ---------------------------------------------------------------------
	 * BİLDİRİMLER
	 * ------------------------------------------------------------------ */

	/**
	 * Okunmamış bildirimleri döndürür (panel rozeti).
	 *
	 * @return void
	 */
	public function get_notifications(): void {
		$this->verify_nonce();
		$this->verify_capability( Capabilities::MANAGE_APPOINTMENTS );

		/** @var NotificationRepository $repository */
		$repository = $this->container->get( NotificationRepository::class );

		$items = array();

		foreach ( $repository->get_recent( 15, false ) as $row ) {
			$items[] = array(
				'id'      => (int) $row['id'],
				'title'   => (string) $row['title'],
				'message' => (string) $row['message'],
				'read'    => (bool) (int) $row['is_read'],
				'appointmentId' => (int) $row['appointment_id'],
				'time'    => human_time_diff(
					(int) strtotime( (string) $row['created_at'] ),
					(int) current_time( 'timestamp' ) // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp
				),
			);
		}

		$this->success(
			array(
				'items'  => $items,
				'unread' => $repository->count_unread(),
				'pending' => $this->pending_count(),
			)
		);
	}

	/**
	 * Bildirimleri okundu olarak işaretler.
	 *
	 * @return void
	 */
	public function read_notifications(): void {
		$this->verify_nonce();
		$this->verify_capability( Capabilities::MANAGE_APPOINTMENTS );

		/** @var NotificationRepository $repository */
		$repository = $this->container->get( NotificationRepository::class );

		$repository->mark_read( Sanitizer::int( $this->request(), 'id', 0, 0 ) );

		$this->success( array( 'unread' => $repository->count_unread() ) );
	}

	/* ---------------------------------------------------------------------
	 * RAPORLAR
	 * ------------------------------------------------------------------ */

	/**
	 * Rapor verisini döndürür.
	 *
	 * @return void
	 */
	public function get_report(): void {
		$this->verify_nonce();
		$this->verify_capability( Capabilities::VIEW_REPORTS );

		$request = $this->request();

		$from = Sanitizer::date( $request, 'from' );
		$to   = Sanitizer::date( $request, 'to' );

		if ( '' === $from ) {
			$from = DateTimeHelper::now()->modify( '-30 days' )->format( DateTimeHelper::DATE_FORMAT );
		}

		if ( '' === $to ) {
			$to = DateTimeHelper::today();
		}

		/** @var ReportService $reports */
		$reports = $this->container->get( ReportService::class );

		$report = $reports->get_report( $from, $to );

		$report['totals']['revenue_label'] = Formatter::price( (float) $report['totals']['revenue'] );
		$report['trend']                   = $reports->get_daily_trend( 30 );

		$this->success( $report );
	}

	/* ---------------------------------------------------------------------
	 * YARDIMCI METOTLAR
	 * ------------------------------------------------------------------ */

	/**
	 * İşletme ayarlarını kaydeder.
	 *
	 * @param array<string, mixed> $request İstek verisi.
	 * @return void
	 */
	private function save_business_settings( array $request ): void {
		/** @var BranchRepository $branches */
		$branches = $this->container->get( BranchRepository::class );
		/** @var SettingsService $settings */
		$settings = $this->container->get( SettingsService::class );

		$branch_id = $settings->branch_id();

		$hours = array();

		if ( isset( $request['hours'] ) && is_array( $request['hours'] ) ) {
			$hours = $this->sanitize_business_hours( $request['hours'] );
		}

		$data = array(
			'name'     => Sanitizer::text( $request, 'name' ),
			'phone'    => Sanitizer::phone_field( $request, 'phone' ),
			'whatsapp' => Sanitizer::phone_field( $request, 'whatsapp' ),
			'email'    => Sanitizer::email( $request, 'email' ),
			'address'  => Sanitizer::textarea( $request, 'address' ),
			'map_url'  => Sanitizer::url( $request, 'map_url' ),
			'logo_id'  => Sanitizer::int( $request, 'logo_id', 0, 0 ),
			'timezone' => wp_timezone_string(),
		);

		if ( ! empty( $hours ) ) {
			$data['business_hours'] = wp_json_encode( $hours );
		}

		$branches->update( $branch_id, $data );
	}

	/**
	 * Çalışma saatleri dizisini temizler.
	 *
	 * @param array<mixed> $raw Ham veri.
	 * @return array<int, array<string, mixed>>
	 */
	private function sanitize_business_hours( array $raw ): array {
		$hours = array();

		for ( $day = 0; $day <= 6; $day++ ) {
			$config = isset( $raw[ $day ] ) && is_array( $raw[ $day ] ) ? $raw[ $day ] : array();

			/*
			 * Form "open_day" anahtarını gönderir (açık = 1). Şemada ise
			 * "closed" tutulur; burada tersine çevrilir.
			 */
			$hours[ $day ] = array(
				'closed'      => ! Sanitizer::bool( $config, 'open_day' ),
				'open'        => Sanitizer::time( $config, 'open' ) ?: '09:00',
				'close'       => Sanitizer::time( $config, 'close' ) ?: '19:00',
				'break_start' => Sanitizer::time( $config, 'break_start' ),
				'break_end'   => Sanitizer::time( $config, 'break_end' ),
			);
		}

		return $hours;
	}

	/**
	 * Personel mesai dizisini temizler.
	 *
	 * @param array<mixed> $raw Ham veri.
	 * @return array<int, array<string, mixed>>
	 */
	private function sanitize_schedule( array $raw ): array {
		$schedule = array();

		for ( $day = 0; $day <= 6; $day++ ) {
			$config = isset( $raw[ $day ] ) && is_array( $raw[ $day ] ) ? $raw[ $day ] : array();

			$working = ! empty( $config['is_working'] ) && 'false' !== $config['is_working'];

			$schedule[ $day ] = array(
				'is_working'  => $working,
				'start_time'  => Sanitizer::time( $config, 'start_time' ) ?: '09:00',
				'end_time'    => Sanitizer::time( $config, 'end_time' ) ?: '19:00',
				'break_start' => Sanitizer::time( $config, 'break_start' ),
				'break_end'   => Sanitizer::time( $config, 'break_end' ),
			);
		}

		return $schedule;
	}

	/**
	 * Randevuyu JS'e uygun biçime dönüştürür.
	 *
	 * @param Appointment|null $appointment Randevu.
	 * @return array<string, mixed>
	 */
	private function present_appointment( ?Appointment $appointment ): array {
		if ( ! $appointment instanceof Appointment ) {
			return array();
		}

		return array(
			'id'          => $appointment->id(),
			'reference'   => (string) $appointment->get( 'reference_code' ),
			'date'        => (string) $appointment->get( 'appointment_date' ),
			'dateLabel'   => Formatter::date( (string) $appointment->get( 'appointment_date' ) ),
			'start'       => substr( (string) $appointment->get( 'start_time' ), 0, 5 ),
			'end'         => substr( (string) $appointment->get( 'end_time' ), 0, 5 ),
			'duration'    => $appointment->formatted_duration(),
			'price'       => $appointment->formatted_price(),
			'service'     => (string) $appointment->get( 'service_name' ),
			'staff'       => (string) $appointment->get( 'staff_name' ),
			'staffId'     => (int) $appointment->get( 'staff_id' ),
			'serviceId'   => (int) $appointment->get( 'service_id' ),
			'customerId'  => (int) $appointment->get( 'customer_id' ),
			'status'      => (string) $appointment->get( 'status' ),
			'statusLabel' => $appointment->status_label(),
			'customerNote' => (string) $appointment->get( 'customer_note' ),
			'adminNote'   => (string) $appointment->get( 'admin_note' ),
			'source'      => (string) $appointment->get( 'source' ),
		);
	}

	/**
	 * Ham randevu satırını JS biçimine dönüştürür.
	 *
	 * @param array<string, mixed> $row Satır.
	 * @return array<string, mixed>
	 */
	private function present_row( array $row ): array {
		return array(
			'id'          => (int) $row['id'],
			'reference'   => (string) $row['reference_code'],
			'date'        => (string) $row['appointment_date'],
			'dateLabel'   => Formatter::date( (string) $row['appointment_date'], false ),
			'start'       => substr( (string) $row['start_time'], 0, 5 ),
			'end'         => substr( (string) $row['end_time'], 0, 5 ),
			'service'     => (string) $row['service_name'],
			'staff'       => (string) $row['staff_name'],
			'customer'    => trim( (string) ( $row['customer_first_name'] ?? '' ) . ' ' . (string) ( $row['customer_last_name'] ?? '' ) ),
			'phone'       => Formatter::phone( (string) ( $row['customer_phone'] ?? '' ) ),
			'price'       => Formatter::price( (float) $row['price'] ),
			'status'      => (string) $row['status'],
			'statusLabel' => Formatter::status_label( (string) $row['status'] ),
			'source'      => (string) $row['source'],
			'note'        => (string) ( $row['customer_note'] ?? '' ),
		);
	}

	/**
	 * Müşteriyi JS biçimine dönüştürür.
	 *
	 * @param Customer $customer Müşteri.
	 * @return array<string, mixed>
	 */
	private function present_customer( Customer $customer ): array {
		return array(
			'id'         => $customer->id(),
			'firstName'  => (string) $customer->get( 'first_name' ),
			'lastName'   => (string) $customer->get( 'last_name' ),
			'name'       => $customer->full_name(),
			'phone'      => $customer->formatted_phone(),
			'rawPhone'   => (string) $customer->get( 'phone' ),
			'whatsapp'   => $customer->whatsapp_url(),
			'email'      => (string) $customer->get( 'email' ),
			'birthDate'  => (string) $customer->get( 'birth_date' ),
			'initials'   => $customer->initials(),
			'total'      => (int) $customer->get( 'total_appointments' ),
			'completed'  => (int) $customer->get( 'completed_appointments' ),
			'cancelled'  => (int) $customer->get( 'cancelled_appointments' ),
			'noShow'     => (int) $customer->get( 'no_show_count' ),
			'spent'      => Formatter::price( (float) $customer->get( 'total_spent', 0 ) ),
			'blocked'    => (bool) $customer->get( 'is_blocked' ),
			'lastVisit'  => empty( $customer->get( 'last_appointment_at' ) )
				? ''
				: Formatter::date( substr( (string) $customer->get( 'last_appointment_at' ), 0, 10 ) ),
		);
	}

	/**
	 * Bekleyen randevu sayısı.
	 *
	 * @return int
	 */
	private function pending_count(): int {
		/** @var AppointmentRepository $repository */
		$repository = $this->container->get( AppointmentRepository::class );

		return $repository->count_pending();
	}
}
