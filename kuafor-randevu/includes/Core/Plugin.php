<?php
/**
 * Ana eklenti orkestratörü.
 *
 * @package KuaforRandevu\Core
 */

declare( strict_types = 1 );

namespace KuaforRandevu\Core;

use KuaforRandevu\Admin\AdminMenu;
use KuaforRandevu\Admin\AdminNotices;
use KuaforRandevu\Admin\Exporter;
use KuaforRandevu\Ajax\AdminAjaxController;
use KuaforRandevu\Ajax\PublicAjaxController;
use KuaforRandevu\Frontend\Elementor\ElementorLoader;
use KuaforRandevu\Frontend\ServicesShortcode;
use KuaforRandevu\Frontend\Shortcode;
use KuaforRandevu\Notifications\NotificationManager;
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
use KuaforRandevu\Services\CartService;
use KuaforRandevu\Services\CustomerService;
use KuaforRandevu\Services\HolidayService;
use KuaforRandevu\Services\ReportService;
use KuaforRandevu\Services\ScheduleService;
use KuaforRandevu\Services\SettingsService;
use KuaforRandevu\Setup\SetupWizard;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Servisleri kaydeder, kancaları bağlar ve isteği yönlendirir.
 *
 * Bu sınıf iş mantığı içermez; yalnızca bileşenleri birbirine bağlar
 * (Composition Root). İş kuralları Services, veri erişimi Repositories
 * katmanındadır.
 */
final class Plugin {

	/**
	 * Tekil örnek.
	 *
	 * @var Plugin|null
	 */
	private static ?Plugin $instance = null;

	/**
	 * Servis konteyneri.
	 *
	 * @var Container
	 */
	private Container $container;

	/**
	 * Eklenti başlatıldı mı?
	 *
	 * @var bool
	 */
	private bool $booted = false;

	/**
	 * Kurucu (dışarıdan örneklenemez).
	 */
	private function __construct() {
		$this->container = new Container();
		$this->register_services();
	}

	/**
	 * Tekil örneği döndürür.
	 *
	 * @return Plugin
	 */
	public static function instance(): Plugin {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Konteynerden servis çözümler.
	 *
	 * @param string $id Servis kimliği (genelde sınıf adı).
	 * @return mixed
	 */
	public function get( string $id ) {
		return $this->container->get( $id );
	}

	/**
	 * Servis konteynerini döndürür.
	 *
	 * @return Container
	 */
	public function container(): Container {
		return $this->container;
	}

	/**
	 * Eklenti sürümü.
	 *
	 * @return string
	 */
	public function version(): string {
		return KFR_VERSION;
	}

	/**
	 * Eklenti dizini.
	 *
	 * @param string $path Ek yol.
	 * @return string
	 */
	public function path( string $path = '' ): string {
		return KFR_PLUGIN_DIR . ltrim( $path, '/' );
	}

	/**
	 * Eklenti URL'si.
	 *
	 * @param string $path Ek yol.
	 * @return string
	 */
	public function url( string $path = '' ): string {
		return KFR_PLUGIN_URL . ltrim( $path, '/' );
	}

	/**
	 * Tüm servisleri konteynere kaydeder.
	 *
	 * Fabrikalar tembeldir: yalnızca gerçekten kullanılan servisler
	 * örneklenir, her istekte tüm nesneler oluşturulmaz.
	 *
	 * @return void
	 */
	private function register_services(): void {
		$c = $this->container;

		// --- Depolar (Repositories) ---
		$c->set( BranchRepository::class, static fn () => new BranchRepository() );
		$c->set( CategoryRepository::class, static fn () => new CategoryRepository() );
		$c->set( ServiceRepository::class, static fn () => new ServiceRepository() );
		$c->set( StaffRepository::class, static fn () => new StaffRepository() );
		$c->set( CustomerRepository::class, static fn () => new CustomerRepository() );
		$c->set( CustomerNoteRepository::class, static fn () => new CustomerNoteRepository() );
		$c->set( AppointmentRepository::class, static fn () => new AppointmentRepository() );
		$c->set( HolidayRepository::class, static fn () => new HolidayRepository() );
		$c->set( NotificationRepository::class, static fn () => new NotificationRepository() );

		// --- Servisler (Services) ---
		$c->set( SettingsService::class, static fn () => SettingsService::instance() );

		$c->set(
			HolidayService::class,
			static fn ( Container $c ) => new HolidayService( $c->get( HolidayRepository::class ) )
		);

		$c->set(
			ScheduleService::class,
			static fn ( Container $c ) => new ScheduleService(
				$c->get( BranchRepository::class ),
				$c->get( StaffRepository::class ),
				$c->get( HolidayService::class )
			)
		);

		$c->set(
			AvailabilityService::class,
			static fn ( Container $c ) => new AvailabilityService(
				$c->get( SettingsService::class ),
				$c->get( ScheduleService::class ),
				$c->get( AppointmentRepository::class ),
				$c->get( ServiceRepository::class ),
				$c->get( StaffRepository::class )
			)
		);

		$c->set(
			CustomerService::class,
			static fn ( Container $c ) => new CustomerService(
				$c->get( CustomerRepository::class ),
				$c->get( SettingsService::class )
			)
		);

		$c->set(
			CartService::class,
			static fn ( Container $c ) => new CartService(
				$c->get( ServiceRepository::class ),
				$c->get( StaffRepository::class )
			)
		);

		$c->set(
			NotificationManager::class,
			static fn ( Container $c ) => new NotificationManager( $c->get( SettingsService::class ) )
		);

		$c->set(
			BookingService::class,
			static fn ( Container $c ) => new BookingService(
				$c->get( AppointmentRepository::class ),
				$c->get( ServiceRepository::class ),
				$c->get( StaffRepository::class ),
				$c->get( AvailabilityService::class ),
				$c->get( CustomerService::class ),
				$c->get( SettingsService::class ),
				$c->get( NotificationManager::class ),
				$c->get( CartService::class )
			)
		);

		$c->set(
			ReportService::class,
			static fn ( Container $c ) => new ReportService(
				$c->get( AppointmentRepository::class ),
				$c->get( CustomerRepository::class ),
				$c->get( ServiceRepository::class ),
				$c->get( NotificationRepository::class ),
				$c->get( AvailabilityService::class )
			)
		);

		// --- Sunum katmanı ---
		$c->set( Assets::class, static fn () => new Assets() );
		$c->set( Cron::class, static fn () => new Cron() );
		$c->set( Shortcode::class, static fn ( Container $c ) => new Shortcode( $c ) );
		$c->set( ServicesShortcode::class, static fn ( Container $c ) => new ServicesShortcode( $c ) );
		$c->set( AdminMenu::class, static fn ( Container $c ) => new AdminMenu( $c ) );
		$c->set( AdminNotices::class, static fn ( Container $c ) => new AdminNotices( $c ) );
		$c->set( Exporter::class, static fn ( Container $c ) => new Exporter( $c ) );
		$c->set( SetupWizard::class, static fn ( Container $c ) => new SetupWizard( $c ) );
		$c->set( PublicAjaxController::class, static fn ( Container $c ) => new PublicAjaxController( $c ) );
		$c->set( AdminAjaxController::class, static fn ( Container $c ) => new AdminAjaxController( $c ) );
		$c->set( ElementorLoader::class, static fn ( Container $c ) => new ElementorLoader( $c ) );
	}

	/**
	 * Eklentiyi başlatır ve kancaları bağlar.
	 *
	 * @return void
	 */
	public function boot(): void {
		if ( $this->booted ) {
			return;
		}

		$this->booted = true;

		// Çeviri dosyalarını yükle.
		add_action( 'init', array( $this, 'load_textdomain' ), 1 );

		// Bildirim kanallarını hazırla.
		add_action( 'init', array( $this, 'boot_notifications' ), 5 );

		// Varlıklar (CSS/JS).
		$assets = $this->get( Assets::class );
		$assets->register();

		// Kısa kod ve Elementor.
		$this->get( Shortcode::class )->register();
		$this->get( ServicesShortcode::class )->register();
		$this->get( ElementorLoader::class )->register();

		// AJAX uçları — hem panel hem frontend için her istekte bağlanır.
		$this->get( PublicAjaxController::class )->register();
		$this->get( AdminAjaxController::class )->register();

		// Zamanlanmış görevler.
		$this->get( Cron::class )->register();

		// Yönetim paneli yalnızca admin isteklerinde yüklenir.
		if ( is_admin() ) {
			$this->get( AdminMenu::class )->register();
			$this->get( AdminNotices::class )->register();
			$this->get( SetupWizard::class )->register();
			$this->get( Exporter::class )->register();

			add_action( 'admin_init', array( Migrator::class, 'maybe_migrate' ) );
		}

		// Eklenti listesi satırına hızlı bağlantılar.
		add_filter( 'plugin_action_links_' . KFR_PLUGIN_BASENAME, array( $this, 'add_action_links' ) );

		/**
		 * Eklenti tamamen başlatıldığında tetiklenir.
		 *
		 * Üçüncü taraf entegrasyonlar için güvenli başlangıç noktasıdır.
		 *
		 * @param Plugin $plugin Eklenti örneği.
		 */
		do_action( 'kfr_loaded', $this );
	}

	/**
	 * Çeviri dosyalarını yükler.
	 *
	 * @return void
	 */
	public function load_textdomain(): void {
		load_plugin_textdomain(
			'kuafor-randevu',
			false,
			dirname( KFR_PLUGIN_BASENAME ) . '/languages'
		);
	}

	/**
	 * Bildirim kanallarını başlatır.
	 *
	 * @return void
	 */
	public function boot_notifications(): void {
		$this->get( NotificationManager::class )->boot();
	}

	/**
	 * Eklentiler listesine hızlı bağlantı ekler.
	 *
	 * @param string[] $links Mevcut bağlantılar.
	 * @return string[]
	 */
	public function add_action_links( array $links ): array {
		$custom = array(
			'settings' => sprintf(
				'<a href="%s">%s</a>',
				esc_url( admin_url( 'admin.php?page=kfr-settings' ) ),
				esc_html__( 'Ayarlar', 'kuafor-randevu' )
			),
			'dashboard' => sprintf(
				'<a href="%s" style="color:#c2185b;font-weight:600;">%s</a>',
				esc_url( admin_url( 'admin.php?page=kuafor-randevu' ) ),
				esc_html__( 'Panel', 'kuafor-randevu' )
			),
		);

		return array_merge( $custom, $links );
	}
}
