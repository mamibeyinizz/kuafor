<?php
/**
 * Frontend sihirbaz AJAX uçları.
 *
 * @package KuaforRandevu\Ajax
 */

declare( strict_types = 1 );

namespace KuaforRandevu\Ajax;

use KuaforRandevu\Models\Service;
use KuaforRandevu\Repositories\BranchRepository;
use KuaforRandevu\Repositories\CategoryRepository;
use KuaforRandevu\Repositories\ServiceRepository;
use KuaforRandevu\Repositories\StaffRepository;
use KuaforRandevu\Services\AvailabilityService;
use KuaforRandevu\Services\BookingService;
use KuaforRandevu\Services\CartService;
use KuaforRandevu\Services\SettingsService;
use KuaforRandevu\Support\Sanitizer;
use KuaforRandevu\Support\Security;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Randevu sihirbazının veri uçları.
 *
 * GÜVENLİK NOTU: Bu uçlar giriş yapmamış ziyaretçilere de açıktır.
 * Bu yüzden:
 *   - Yalnızca herkese açık veriler döndürülür (Model::to_public_array).
 *   - Müşteri kayıtları ve gizli notlar bu katmandan ASLA okunmaz.
 *   - Yazma yapan tek uç (randevu oluşturma) hız sınırına tabidir.
 */
final class PublicAjaxController extends AbstractAjaxController {

	/**
	 * AJAX kancalarını bağlar.
	 *
	 * @return void
	 */
	public function register(): void {
		$this->hook_actions(
			array(
				'kfr_get_categories'      => 'get_categories',
				'kfr_get_services'        => 'get_services',
				'kfr_get_staff'           => 'get_staff',
				'kfr_get_available_dates' => 'get_available_dates',
				'kfr_get_time_slots'      => 'get_time_slots',
				'kfr_create_appointment'  => 'create_appointment',

				// Çoklu hizmet (sepet) akışı.
				'kfr_cart_validate'       => 'cart_validate',
				'kfr_cart_dates'          => 'cart_dates',
				'kfr_cart_slots'          => 'cart_slots',
				'kfr_cart_create'         => 'cart_create',
			),
			true
		);
	}

	/* ---------------------------------------------------------------------
	 * ÇOKLU HİZMET (SEPET) AKIŞI
	 * ------------------------------------------------------------------ */

	/**
	 * Sepeti doğrular; toplam süre/ücret ve personel seçeneklerini döndürür.
	 *
	 * @return void
	 */
	public function cart_validate(): void {
		$this->verify_nonce();

		$build = $this->build_cart();

		if ( ! empty( $build['errors'] ) ) {
			$this->fail( 'invalid_cart', (string) reset( $build['errors'] ) );
		}

		/** @var CartService $cart */
		$cart = $this->container->get( CartService::class );
		/** @var StaffRepository $staff_repo */
		$staff_repo = $this->container->get( StaffRepository::class );
		/** @var SettingsService $settings */
		$settings = $this->container->get( SettingsService::class );

		$allow_any = $settings->get_bool( 'booking.auto_assign_staff', true );

		// Her kalem için seçilebilecek personel listesi.
		$options = array();

		foreach ( $build['items'] as $index => $item ) {
			$people = array();

			foreach ( $staff_repo->get_by_service( (int) $item['service_id'] ) as $member ) {
				$people[] = array(
					'id'        => $member->id(),
					'name'      => $member->full_name(),
					'title'     => (string) $member->get( 'title' ),
					'specialty' => (string) $member->get( 'specialty' ),
					'photo'     => $member->photo_url( 'thumbnail' ),
					'initials'  => $member->initials(),
				);
			}

			$options[] = array(
				'index'      => $index,
				'service_id' => (int) $item['service_id'],
				'name'       => (string) $item['service_name'],
				'duration'   => (int) $item['duration'],
				'staff'      => $people,
				'allowAny'   => $allow_any || count( $people ) > 1,
			);
		}

		$this->success(
			array(
				'summary' => $cart->summarize( $build['items'] ),
				'options' => $options,
			)
		);
	}

	/**
	 * Sepet için bir ayın uygun günlerini döndürür.
	 *
	 * @return void
	 */
	public function cart_dates(): void {
		$this->verify_nonce();

		$build = $this->build_cart();

		if ( ! empty( $build['errors'] ) ) {
			$this->fail( 'invalid_cart', (string) reset( $build['errors'] ) );
		}

		$month = Sanitizer::text( $this->request(), 'month' );

		if ( 1 !== preg_match( '/^\d{4}-(0[1-9]|1[0-2])$/', $month ) ) {
			$month = substr( \KuaforRandevu\Support\DateTimeHelper::today(), 0, 7 );
		}

		/** @var AvailabilityService $availability */
		$availability = $this->container->get( AvailabilityService::class );

		$this->success(
			array(
				'dates'   => $availability->get_cart_month_availability( $build['items'], $month ),
				'minDate' => $availability->get_min_date(),
				'maxDate' => $availability->get_max_date(),
				'month'   => $month,
			)
		);
	}

	/**
	 * Sepet için saat ızgarasını döndürür.
	 *
	 * @return void
	 */
	public function cart_slots(): void {
		$this->verify_nonce();

		$build = $this->build_cart();

		if ( ! empty( $build['errors'] ) ) {
			$this->fail( 'invalid_cart', (string) reset( $build['errors'] ) );
		}

		$date = Sanitizer::date( $this->request(), 'date' );

		if ( '' === $date ) {
			$this->fail( 'invalid_date', __( 'Lütfen bir tarih seçiniz.', 'kuafor-randevu' ) );
		}

		/** @var AvailabilityService $availability */
		$availability = $this->container->get( AvailabilityService::class );

		$check = $availability->check_date_rules( $date );

		if ( ! $check['allowed'] ) {
			$this->success(
				array(
					'slots'  => array(),
					'reason' => $check['reason'],
				)
			);
		}

		$slots = $availability->get_cart_time_slots( $build['items'], $date );

		// Personel ataması istemciye sızdırılmaz; sunucuda yeniden hesaplanır.
		foreach ( $slots as $index => $slot ) {
			unset( $slots[ $index ]['assignment'] );
		}

		$this->success(
			array(
				'slots'  => array_values( $slots ),
				'reason' => '',
			)
		);
	}

	/**
	 * Sepet randevusunu oluşturur.
	 *
	 * @return void
	 */
	public function cart_create(): void {
		$this->verify_nonce();

		$build = $this->build_cart();

		if ( ! empty( $build['errors'] ) ) {
			$this->fail( 'invalid_cart', (string) reset( $build['errors'] ) );
		}

		$request = $this->request();

		$payload = array(
			'date'         => Sanitizer::date( $request, 'date' ),
			'time'         => Sanitizer::time( $request, 'time' ),
			'first_name'   => Sanitizer::text( $request, 'first_name' ),
			'last_name'    => Sanitizer::text( $request, 'last_name' ),
			'phone'        => Sanitizer::phone_field( $request, 'phone' ),
			'email'        => Sanitizer::email( $request, 'email' ),
			'note'         => Sanitizer::textarea( $request, 'note' ),
			'kvkk_consent' => Sanitizer::bool( $request, 'kvkk_consent' ),
		);

		/** @var BookingService $booking */
		$booking = $this->container->get( BookingService::class );

		$result = $booking->create_cart( $payload, $build['items'], array(), 'frontend' );

		if ( ! $result['success'] ) {
			$this->fail(
				$result['code'],
				$result['message'],
				$result['errors'],
				'slot_taken' === $result['code'] ? 409 : 400
			);
		}

		/** @var BranchRepository $branches */
		$branches = $this->container->get( BranchRepository::class );
		/** @var SettingsService $settings */
		$settings = $this->container->get( SettingsService::class );

		$branch = $branches->get_or_default( $this->resolve_branch_id() );

		$success_message = (string) $settings->get( 'wizard.success_message', '' );

		if ( '' === trim( $success_message ) ) {
			$success_message = $settings->get_bool( 'booking.require_admin_approval', true )
				? __( 'Randevu talebiniz alınmıştır. Onaylandığında sizinle iletişime geçilecektir.', 'kuafor-randevu' )
				: __( 'Randevunuz oluşturulmuştur. Sizi aramızda görmekten mutluluk duyacağız.', 'kuafor-randevu' );
		}

		$this->success(
			array(
				'summary' => $booking->build_group_summary( $result['group'] ),
				'message' => $success_message,
				'branch'  => array(
					'name'     => (string) $branch->get( 'name' ),
					'phone'    => \KuaforRandevu\Support\Formatter::phone( (string) $branch->get( 'phone' ) ),
					'whatsapp' => $branch->whatsapp_url(),
					'address'  => (string) $branch->get( 'address' ),
				),
			)
		);
	}

	/**
	 * İstekteki ham sepet verisini doğrulanmış kalemlere çevirir.
	 *
	 * Beklenen biçim: items[0][service_id], items[0][staff_id], …
	 *
	 * @return array{items: array<int, array<string, mixed>>, errors: string[]}
	 */
	private function build_cart(): array {
		$request = $this->request();
		$raw     = isset( $request['items'] ) && is_array( $request['items'] ) ? $request['items'] : array();

		$entries = array();

		foreach ( $raw as $entry ) {
			if ( ! is_array( $entry ) ) {
				continue;
			}

			$entries[] = array(
				'service_id' => Sanitizer::int( $entry, 'service_id', 0, 0 ),
				'staff_id'   => Sanitizer::int( $entry, 'staff_id', 0, 0 ),
			);
		}

		/** @var CartService $cart */
		$cart = $this->container->get( CartService::class );

		return $cart->build( $entries );
	}

	/**
	 * Nonce eylemi.
	 *
	 * @return string
	 */
	protected function nonce_action(): string {
		return Security::NONCE_PUBLIC;
	}

	/**
	 * ADIM 1 — Kategorileri döndürür.
	 *
	 * @return void
	 */
	public function get_categories(): void {
		$this->verify_nonce();

		/** @var CategoryRepository $repository */
		$repository = $this->container->get( CategoryRepository::class );
		$branch_id  = $this->resolve_branch_id();

		$categories = array();

		foreach ( $repository->get_active_with_counts( $branch_id, true ) as $category ) {
			$categories[] = $category->to_public_array();
		}

		$this->success( array( 'categories' => $categories ) );
	}

	/**
	 * ADIM 2 — Kategoriye ait hizmetleri döndürür.
	 *
	 * @return void
	 */
	public function get_services(): void {
		$this->verify_nonce();

		$request     = $this->request();
		$category_id = Sanitizer::int( $request, 'category_id', 0, 0 );

		if ( $category_id <= 0 ) {
			$this->fail( 'invalid_category', __( 'Geçerli bir kategori seçiniz.', 'kuafor-randevu' ) );
		}

		/** @var ServiceRepository $repository */
		$repository = $this->container->get( ServiceRepository::class );
		/** @var StaffRepository $staff_repository */
		$staff_repository = $this->container->get( StaffRepository::class );

		$services = array();

		foreach ( $repository->get_by_category( $category_id ) as $service ) {
			/*
			 * Hiçbir personelin veremediği hizmet listelenmez: müşteri
			 * seçtikten sonra "personel bulunamadı" hatasıyla karşılaşmasın.
			 */
			if ( empty( $staff_repository->get_by_service( $service->id() ) ) ) {
				continue;
			}

			$services[] = $service->to_public_array();
		}

		$this->success( array( 'services' => $services ) );
	}

	/**
	 * ADIM 3 — Hizmeti verebilen personeli döndürür.
	 *
	 * @return void
	 */
	public function get_staff(): void {
		$this->verify_nonce();

		$request    = $this->request();
		$service_id = Sanitizer::int( $request, 'service_id', 0, 0 );

		if ( $service_id <= 0 ) {
			$this->fail( 'invalid_service', __( 'Geçerli bir hizmet seçiniz.', 'kuafor-randevu' ) );
		}

		/** @var StaffRepository $repository */
		$repository = $this->container->get( StaffRepository::class );

		$staff = array();

		foreach ( $repository->get_by_service( $service_id ) as $member ) {
			$staff[] = $member->to_public_array();
		}

		/** @var SettingsService $settings */
		$settings = $this->container->get( SettingsService::class );

		$this->success(
			array(
				'staff'     => $staff,
				'allowAny'  => $settings->get_bool( 'booking.auto_assign_staff', true ) && count( $staff ) > 1,
			)
		);
	}

	/**
	 * ADIM 4 — Bir ay için uygun günleri döndürür.
	 *
	 * @return void
	 */
	public function get_available_dates(): void {
		$this->verify_nonce();

		$request    = $this->request();
		$staff_id   = Sanitizer::int( $request, 'staff_id', 0, 0 );
		$service_id = Sanitizer::int( $request, 'service_id', 0, 0 );
		$month      = Sanitizer::text( $request, 'month' );

		if ( $service_id <= 0 ) {
			$this->fail( 'invalid_service', __( 'Geçerli bir hizmet seçiniz.', 'kuafor-randevu' ) );
		}

		// "YYYY-MM" biçimi zorunlu.
		if ( 1 !== preg_match( '/^\d{4}-(0[1-9]|1[0-2])$/', $month ) ) {
			$month = substr( \KuaforRandevu\Support\DateTimeHelper::today(), 0, 7 );
		}

		/** @var AvailabilityService $availability */
		$availability = $this->container->get( AvailabilityService::class );

		$this->success(
			array(
				'dates'   => $availability->get_month_availability( $staff_id, $service_id, $month ),
				'minDate' => $availability->get_min_date(),
				'maxDate' => $availability->get_max_date(),
				'month'   => $month,
			)
		);
	}

	/**
	 * ADIM 5 — Saat ızgarasını döndürür.
	 *
	 * Beklemede olan randevuların saatleri de dolu olarak işaretlenir.
	 *
	 * @return void
	 */
	public function get_time_slots(): void {
		$this->verify_nonce();

		$request    = $this->request();
		$staff_id   = Sanitizer::int( $request, 'staff_id', 0, 0 );
		$service_id = Sanitizer::int( $request, 'service_id', 0, 0 );
		$date       = Sanitizer::date( $request, 'date' );

		if ( $service_id <= 0 || '' === $date ) {
			$this->fail( 'invalid_request', __( 'Lütfen hizmet ve tarih seçiniz.', 'kuafor-randevu' ) );
		}

		/** @var AvailabilityService $availability */
		$availability = $this->container->get( AvailabilityService::class );

		$check = $availability->check_date_rules( $date );

		if ( ! $check['allowed'] ) {
			$this->success(
				array(
					'slots'  => array(),
					'reason' => $check['reason'],
				)
			);
		}

		$this->success(
			array(
				'slots'  => $availability->get_time_slots( $staff_id, $service_id, $date ),
				'reason' => '',
			)
		);
	}

	/**
	 * ADIM 7 — Randevuyu oluşturur.
	 *
	 * @return void
	 */
	public function create_appointment(): void {
		$this->verify_nonce();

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
			'kvkk_consent' => Sanitizer::bool( $request, 'kvkk_consent' ),
		);

		/** @var BookingService $booking */
		$booking = $this->container->get( BookingService::class );

		$result = $booking->create( $payload, 'frontend' );

		if ( ! $result['success'] ) {
			$this->fail(
				$result['code'],
				$result['message'],
				$result['errors'],
				'slot_taken' === $result['code'] ? 409 : 400
			);
		}

		$appointment = $result['appointment'];

		/** @var BranchRepository $branches */
		$branches = $this->container->get( BranchRepository::class );
		/** @var SettingsService $settings */
		$settings = $this->container->get( SettingsService::class );

		$branch = $branches->get_or_default( $this->resolve_branch_id() );

		$success_message = (string) $settings->get( 'wizard.success_message', '' );

		if ( '' === trim( $success_message ) ) {
			$success_message = $settings->get_bool( 'booking.require_admin_approval', true )
				? __( 'Randevu talebiniz alınmıştır. Onaylandığında sizinle iletişime geçilecektir.', 'kuafor-randevu' )
				: __( 'Randevunuz oluşturulmuştur. Sizi aramızda görmekten mutluluk duyacağız.', 'kuafor-randevu' );
		}

		$this->success(
			array(
				'summary' => $booking->build_summary( $appointment ),
				'message' => $success_message,
				'branch'  => array(
					'name'     => (string) $branch->get( 'name' ),
					'phone'    => \KuaforRandevu\Support\Formatter::phone( (string) $branch->get( 'phone' ) ),
					'whatsapp' => $branch->whatsapp_url(),
					'address'  => (string) $branch->get( 'address' ),
				),
			)
		);
	}

	/**
	 * İstekteki şube kimliğini çözümler.
	 *
	 * @return int
	 */
	private function resolve_branch_id(): int {
		$request   = $this->request();
		$requested = Sanitizer::int( $request, 'branch', 0, 0 );

		if ( $requested > 0 ) {
			return $requested;
		}

		/** @var SettingsService $settings */
		$settings = $this->container->get( SettingsService::class );

		return $settings->branch_id();
	}
}
