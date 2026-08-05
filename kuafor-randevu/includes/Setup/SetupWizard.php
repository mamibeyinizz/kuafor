<?php
/**
 * Kurulum sihirbazı.
 *
 * @package KuaforRandevu\Setup
 */

declare( strict_types = 1 );

namespace KuaforRandevu\Setup;

use KuaforRandevu\Core\Capabilities;
use KuaforRandevu\Core\Container;
use KuaforRandevu\Core\Installer;
use KuaforRandevu\Repositories\BranchRepository;
use KuaforRandevu\Repositories\CategoryRepository;
use KuaforRandevu\Repositories\ServiceRepository;
use KuaforRandevu\Repositories\StaffRepository;
use KuaforRandevu\Services\HolidayService;
use KuaforRandevu\Services\SettingsService;
use KuaforRandevu\Support\DateTimeHelper;
use KuaforRandevu\Support\Sanitizer;
use KuaforRandevu\Support\Security;
use KuaforRandevu\Support\Template;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Eklenti ilk aktive edildiğinde açılan 5 adımlı kurulum sihirbazı.
 *
 * Adımlar:
 *   1. İşletme Bilgileri
 *   2. Hizmet Kategorileri ve Hizmetler
 *   3. Personeller
 *   4. Randevu Kuralları
 *   5. Bildirim Ayarları
 */
final class SetupWizard {

	/** Sihirbaz sayfa slug'ı. */
	public const PAGE_SLUG = 'kfr-setup';

	/**
	 * Servis konteyneri.
	 *
	 * @var Container
	 */
	private Container $container;

	/**
	 * Kurucu.
	 *
	 * @param Container $container Konteyner.
	 */
	public function __construct( Container $container ) {
		$this->container = $container;
	}

	/**
	 * Kancaları bağlar.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'admin_init', array( $this, 'maybe_redirect' ) );
		add_action( 'wp_ajax_kfr_setup_save_step', array( $this, 'ajax_save_step' ) );
		add_action( 'wp_ajax_kfr_setup_complete', array( $this, 'ajax_complete' ) );
		add_action( 'wp_ajax_kfr_setup_skip', array( $this, 'ajax_skip' ) );
	}

	/**
	 * İlk aktivasyondan sonra sihirbaza yönlendirir.
	 *
	 * @return void
	 */
	public function maybe_redirect(): void {
		if ( ! get_option( 'kfr_activation_redirect' ) ) {
			return;
		}

		delete_option( 'kfr_activation_redirect' );

		// Toplu etkinleştirme veya AJAX isteklerinde yönlendirme yapma.
		if ( wp_doing_ajax() || is_network_admin() ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Yalnızca toplu işlem tespiti.
		if ( isset( $_GET['activate-multi'] ) ) {
			return;
		}

		if ( ! Security::can( Capabilities::MANAGE_SETTINGS ) ) {
			return;
		}

		wp_safe_redirect( admin_url( 'admin.php?page=' . self::PAGE_SLUG ) );
		exit;
	}

	/**
	 * Sihirbaz adımlarının tanımı.
	 *
	 * @return array<int, array{key: string, title: string, description: string}>
	 */
	public static function steps(): array {
		return array(
			array(
				'key'         => 'business',
				'title'       => __( 'İşletme Bilgileri', 'kuafor-randevu' ),
				'description' => __( 'Salonunuzun adı, iletişim bilgileri ve çalışma saatleri.', 'kuafor-randevu' ),
			),
			array(
				'key'         => 'services',
				'title'       => __( 'Hizmetler', 'kuafor-randevu' ),
				'description' => __( 'Kategoriler ve her kategorideki hizmetler.', 'kuafor-randevu' ),
			),
			array(
				'key'         => 'staff',
				'title'       => __( 'Personeller', 'kuafor-randevu' ),
				'description' => __( 'Personel bilgileri, yetkili hizmetler ve mesai saatleri.', 'kuafor-randevu' ),
			),
			array(
				'key'         => 'rules',
				'title'       => __( 'Randevu Kuralları', 'kuafor-randevu' ),
				'description' => __( 'Randevu alma süreleri ve onay kuralları.', 'kuafor-randevu' ),
			),
			array(
				'key'         => 'notifications',
				'title'       => __( 'Bildirimler', 'kuafor-randevu' ),
				'description' => __( 'Bildirim tercihleri ve ileride eklenecek entegrasyonlar.', 'kuafor-randevu' ),
			),
		);
	}

	/**
	 * Sihirbazı görüntüler.
	 *
	 * @return void
	 */
	public function render(): void {
		if ( ! Security::can( Capabilities::MANAGE_SETTINGS ) ) {
			wp_die(
				esc_html__( 'Bu sayfayı görüntüleme yetkiniz bulunmuyor.', 'kuafor-randevu' ),
				esc_html__( 'Yetkisiz erişim', 'kuafor-randevu' ),
				array( 'response' => 403 )
			);
		}

		/** @var SettingsService $settings */
		$settings = $this->container->get( SettingsService::class );
		/** @var BranchRepository $branches */
		$branches = $this->container->get( BranchRepository::class );
		/** @var CategoryRepository $categories */
		$categories = $this->container->get( CategoryRepository::class );
		/** @var ServiceRepository $services */
		$services = $this->container->get( ServiceRepository::class );
		/** @var StaffRepository $staff */
		$staff = $this->container->get( StaffRepository::class );

		$branch_id = $settings->branch_id();

		Template::render(
			'setup/wizard',
			array(
				'steps'      => self::steps(),
				'branch'     => $branches->get_or_default( $branch_id ),
				'settings'   => $settings->all(),
				'categories' => $categories->get_all_with_counts( $branch_id ),
				'services'   => $services->get_with_category( $branch_id ),
				'staff'      => $staff->all( array( 'branch_id' => $branch_id ), 'sort_order', 'ASC' ),
				'staff_repo' => $staff,
				'day_names'  => DateTimeHelper::day_names(),
				'nonce'      => wp_create_nonce( Security::NONCE_SETUP ),
				'completed'  => $settings->is_setup_completed(),
				'dashboard_url' => admin_url( 'admin.php?page=kuafor-randevu' ),
			)
		);
	}

	/**
	 * Sihirbaz adımını kaydeder.
	 *
	 * @return void
	 */
	public function ajax_save_step(): void {
		$this->verify_request();

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verify_request() içinde doğrulanıyor.
		$request = $_POST;

		$step = Sanitizer::enum(
			$request,
			'step',
			array( 'business', 'services', 'staff', 'rules', 'notifications' ),
			''
		);

		if ( '' === $step ) {
			wp_send_json_error(
				array(
					'code'    => 'invalid_step',
					'message' => __( 'Geçersiz kurulum adımı.', 'kuafor-randevu' ),
				),
				400
			);
		}

		$method = 'save_' . $step;
		$result = $this->{$method}( $request );

		if ( ! empty( $result['errors'] ) ) {
			wp_send_json_error(
				array(
					'code'    => 'validation_failed',
					'message' => reset( $result['errors'] ),
					'errors'  => $result['errors'],
				),
				400
			);
		}

		/**
		 * Kurulum adımı kaydedildiğinde tetiklenir.
		 *
		 * @param string               $step   Adım anahtarı.
		 * @param array<string, mixed> $result Sonuç.
		 */
		do_action( 'kfr_setup_step_saved', $step, $result );

		wp_send_json_success(
			array_merge(
				array( 'message' => __( 'Kaydedildi.', 'kuafor-randevu' ) ),
				$result
			)
		);
	}

	/**
	 * Kurulumu tamamlar.
	 *
	 * @return void
	 */
	public function ajax_complete(): void {
		$this->verify_request();

		update_option( 'kfr_setup_completed', 1, true );

		/** @var SettingsService $settings */
		$settings = $this->container->get( SettingsService::class );

		/**
		 * Kurulum sihirbazı tamamlandığında tetiklenir.
		 *
		 * @param array<string, mixed> $settings Ayarlar.
		 */
		do_action( 'kfr_setup_completed', $settings->all() );

		wp_send_json_success(
			array(
				'message'  => __( 'Kurulum tamamlandı.', 'kuafor-randevu' ),
				'redirect' => admin_url( 'admin.php?page=kuafor-randevu' ),
			)
		);
	}

	/**
	 * Kurulumu atlar (deneyimli kullanıcılar için).
	 *
	 * @return void
	 */
	public function ajax_skip(): void {
		$this->verify_request();

		update_option( 'kfr_setup_completed', 1, true );

		wp_send_json_success( array( 'redirect' => admin_url( 'admin.php?page=kuafor-randevu' ) ) );
	}

	/* ---------------------------------------------------------------------
	 * ADIM KAYDEDİCİLERİ
	 * ------------------------------------------------------------------ */

	/**
	 * Adım 1 — İşletme bilgileri.
	 *
	 * @param array<string, mixed> $request İstek.
	 * @return array<string, mixed>
	 */
	private function save_business( array $request ): array {
		$name = Sanitizer::text( $request, 'name' );

		if ( '' === trim( $name ) ) {
			return array( 'errors' => array( 'name' => __( 'Salon adı zorunludur.', 'kuafor-randevu' ) ) );
		}

		/** @var BranchRepository $branches */
		$branches = $this->container->get( BranchRepository::class );
		/** @var SettingsService $settings */
		$settings = $this->container->get( SettingsService::class );

		$hours = array();

		if ( isset( $request['hours'] ) && is_array( $request['hours'] ) ) {
			for ( $day = 0; $day <= 6; $day++ ) {
				$config = isset( $request['hours'][ $day ] ) && is_array( $request['hours'][ $day ] )
					? $request['hours'][ $day ]
					: array();

				// Form açık günü "open_day" ile bildirir; şema "closed" tutar.
				$hours[ $day ] = array(
					'closed'      => ! Sanitizer::bool( $config, 'open_day' ),
					'open'        => Sanitizer::time( $config, 'open' ) ?: '09:00',
					'close'       => Sanitizer::time( $config, 'close' ) ?: '19:00',
					'break_start' => Sanitizer::time( $config, 'break_start' ),
					'break_end'   => Sanitizer::time( $config, 'break_end' ),
				);
			}
		} else {
			$hours = Installer::default_business_hours();
		}

		$branches->update(
			$settings->branch_id(),
			array(
				'name'           => $name,
				'slug'           => Sanitizer::slug( '', $name ),
				'phone'          => Sanitizer::phone_field( $request, 'phone' ),
				'whatsapp'       => Sanitizer::phone_field( $request, 'whatsapp' ),
				'email'          => Sanitizer::email( $request, 'email' ),
				'address'        => Sanitizer::textarea( $request, 'address' ),
				'map_url'        => Sanitizer::url( $request, 'map_url' ),
				'logo_id'        => Sanitizer::int( $request, 'logo_id', 0, 0 ),
				'timezone'       => wp_timezone_string(),
				'business_hours' => wp_json_encode( $hours ),
			)
		);

		// Resmi tatilleri otomatik içe aktar (kullanıcı isterse).
		if ( Sanitizer::bool( $request, 'import_holidays' ) ) {
			/** @var HolidayService $holidays */
			$holidays = $this->container->get( HolidayService::class );
			$holidays->import_official( $settings->branch_id(), 3 );
		}

		return array( 'errors' => array() );
	}

	/**
	 * Adım 2 — Kategori ve hizmetler.
	 *
	 * @param array<string, mixed> $request İstek.
	 * @return array<string, mixed>
	 */
	private function save_services( array $request ): array {
		/** @var CategoryRepository $categories */
		$categories = $this->container->get( CategoryRepository::class );
		/** @var ServiceRepository $services */
		$services = $this->container->get( ServiceRepository::class );
		/** @var SettingsService $settings */
		$settings = $this->container->get( SettingsService::class );

		$branch_id = $settings->branch_id();

		$created = array(
			'categories' => 0,
			'services'   => 0,
		);

		$raw_categories = isset( $request['categories'] ) && is_array( $request['categories'] )
			? $request['categories']
			: array();

		foreach ( $raw_categories as $index => $category_data ) {
			if ( ! is_array( $category_data ) ) {
				continue;
			}

			$name = Sanitizer::text( $category_data, 'name' );

			if ( '' === trim( $name ) ) {
				continue;
			}

			$category_id = Sanitizer::int( $category_data, 'id', 0, 0 );

			$payload = array(
				'branch_id'  => $branch_id,
				'name'       => $name,
				'slug'       => Sanitizer::slug( '', $name ),
				'image_id'   => Sanitizer::int( $category_data, 'image_id', 0, 0 ),
				'color'      => Sanitizer::color( $category_data, 'color' ),
				'sort_order' => (int) $index,
				'is_active'  => 1,
			);

			if ( $category_id > 0 ) {
				$categories->update( $category_id, $payload );
			} else {
				$category_id = $categories->insert( $payload );
				++$created['categories'];
			}

			if ( $category_id <= 0 ) {
				continue;
			}

			$raw_services = isset( $category_data['services'] ) && is_array( $category_data['services'] )
				? $category_data['services']
				: array();

			foreach ( $raw_services as $service_index => $service_data ) {
				if ( ! is_array( $service_data ) ) {
					continue;
				}

				$service_name = Sanitizer::text( $service_data, 'name' );

				if ( '' === trim( $service_name ) ) {
					continue;
				}

				$service_id = Sanitizer::int( $service_data, 'id', 0, 0 );

				$service_payload = array(
					'branch_id'   => $branch_id,
					'category_id' => $category_id,
					'name'        => $service_name,
					'slug'        => Sanitizer::slug( '', $service_name ),
					'description' => Sanitizer::textarea( $service_data, 'description' ),
					'duration'    => Sanitizer::int( $service_data, 'duration', 30, 5, 720 ),
					'price'       => Sanitizer::decimal( $service_data, 'price', 0 ),
					'image_id'    => Sanitizer::int( $service_data, 'image_id', 0, 0 ),
					'sort_order'  => (int) $service_index,
					'is_active'   => 1,
				);

				if ( $service_id > 0 ) {
					$services->update( $service_id, $service_payload );
				} else {
					$services->insert( $service_payload );
					++$created['services'];
				}
			}
		}

		return array(
			'errors'  => array(),
			'created' => $created,
			'services' => $services->get_with_category( $branch_id ),
		);
	}

	/**
	 * Adım 3 — Personeller.
	 *
	 * @param array<string, mixed> $request İstek.
	 * @return array<string, mixed>
	 */
	private function save_staff( array $request ): array {
		/** @var StaffRepository $staff */
		$staff = $this->container->get( StaffRepository::class );
		/** @var SettingsService $settings */
		$settings = $this->container->get( SettingsService::class );

		$branch_id = $settings->branch_id();
		$created   = 0;

		$raw_staff = isset( $request['staff'] ) && is_array( $request['staff'] ) ? $request['staff'] : array();

		foreach ( $raw_staff as $index => $member_data ) {
			if ( ! is_array( $member_data ) ) {
				continue;
			}

			$first = Sanitizer::text( $member_data, 'first_name' );

			if ( '' === trim( $first ) ) {
				continue;
			}

			$staff_id = Sanitizer::int( $member_data, 'id', 0, 0 );

			$payload = array(
				'branch_id'  => $branch_id,
				'first_name' => $first,
				'last_name'  => Sanitizer::text( $member_data, 'last_name' ),
				'phone'      => Sanitizer::phone_field( $member_data, 'phone' ),
				'email'      => Sanitizer::email( $member_data, 'email' ),
				'title'      => Sanitizer::text( $member_data, 'title' ),
				'specialty'  => Sanitizer::text( $member_data, 'specialty' ),
				'photo_id'   => Sanitizer::int( $member_data, 'photo_id', 0, 0 ),
				'color'      => Sanitizer::color( $member_data, 'color', '#7c3aed' ),
				'sort_order' => (int) $index,
				'is_active'  => 1,
			);

			if ( $staff_id > 0 ) {
				$staff->update( $staff_id, $payload );
			} else {
				$staff_id = $staff->insert( $payload );
				++$created;
			}

			if ( $staff_id <= 0 ) {
				continue;
			}

			// Yetkili olduğu hizmetler.
			$staff->sync_services( $staff_id, Sanitizer::id_list( $member_data, 'service_ids' ) );

			// Haftalık mesai.
			$schedule = array();

			for ( $day = 0; $day <= 6; $day++ ) {
				$config = isset( $member_data['schedule'][ $day ] ) && is_array( $member_data['schedule'][ $day ] )
					? $member_data['schedule'][ $day ]
					: array();

				$schedule[ $day ] = array(
					'is_working'  => ! empty( $config['is_working'] ) && 'false' !== $config['is_working'],
					'start_time'  => Sanitizer::time( $config, 'start_time' ) ?: '09:00',
					'end_time'    => Sanitizer::time( $config, 'end_time' ) ?: '19:00',
					'break_start' => Sanitizer::time( $config, 'break_start' ),
					'break_end'   => Sanitizer::time( $config, 'break_end' ),
				);
			}

			$staff->save_schedule( $staff_id, $schedule );
		}

		return array(
			'errors'  => array(),
			'created' => $created,
		);
	}

	/**
	 * Adım 4 — Randevu kuralları.
	 *
	 * @param array<string, mixed> $request İstek.
	 * @return array<string, mixed>
	 */
	private function save_rules( array $request ): array {
		/** @var SettingsService $settings */
		$settings = $this->container->get( SettingsService::class );

		$min = Sanitizer::int( $request, 'min_lead_days', 1, 0, 90 );
		$max = Sanitizer::int( $request, 'max_advance_days', 14, 1, 365 );

		if ( $max <= $min ) {
			return array(
				'errors' => array(
					'max_advance_days' => __( 'Maksimum randevu süresi, minimum süreden büyük olmalıdır.', 'kuafor-randevu' ),
				),
			);
		}

		$settings->update_section(
			'booking',
			array(
				'min_lead_days'            => $min,
				'max_advance_days'         => $max,
				'allow_same_day'           => Sanitizer::bool( $request, 'allow_same_day' ),
				'slot_interval'            => Sanitizer::int( $request, 'slot_interval', 15, 5, 120 ),
				'require_admin_approval'   => Sanitizer::bool( $request, 'require_admin_approval' ),
				'customer_can_cancel'      => Sanitizer::bool( $request, 'customer_can_cancel' ),
				'customer_can_reschedule'  => Sanitizer::bool( $request, 'customer_can_reschedule' ),
				'hold_pending_slots'       => true,
				'max_pending_per_customer' => Sanitizer::int( $request, 'max_pending_per_customer', 2, 0, 20 ),
				'block_after_no_show'      => Sanitizer::int( $request, 'block_after_no_show', 3, 0, 20 ),
			)
		);

		return array( 'errors' => array() );
	}

	/**
	 * Adım 5 — Bildirim ayarları.
	 *
	 * @param array<string, mixed> $request İstek.
	 * @return array<string, mixed>
	 */
	private function save_notifications( array $request ): array {
		/** @var SettingsService $settings */
		$settings = $this->container->get( SettingsService::class );

		$admin_email = Sanitizer::email( $request, 'admin_email' );

		$settings->update_section(
			'notify',
			array(
				'admin_panel' => true,
				'email'       => Sanitizer::bool( $request, 'email' ),
				'sms'         => false,      // v1'de entegrasyon yok.
				'whatsapp'    => false,      // v1'de entegrasyon yok.
				'admin_email' => '' !== $admin_email ? $admin_email : (string) get_option( 'admin_email' ),
			)
		);

		return array( 'errors' => array() );
	}

	/**
	 * Nonce ve yetkiyi doğrular.
	 *
	 * @return void
	 */
	private function verify_request(): void {
		$nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';

		if ( ! wp_verify_nonce( $nonce, Security::NONCE_SETUP ) ) {
			wp_send_json_error(
				array(
					'code'    => 'invalid_nonce',
					'message' => __( 'Güvenlik doğrulaması başarısız. Sayfayı yenileyip tekrar deneyiniz.', 'kuafor-randevu' ),
				),
				403
			);
		}

		if ( ! Security::can( Capabilities::MANAGE_SETTINGS ) ) {
			wp_send_json_error(
				array(
					'code'    => 'forbidden',
					'message' => __( 'Bu işlem için yetkiniz bulunmuyor.', 'kuafor-randevu' ),
				),
				403
			);
		}
	}
}
