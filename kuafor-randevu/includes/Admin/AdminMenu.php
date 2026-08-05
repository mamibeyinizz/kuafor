<?php
/**
 * Yönetim menüsü ve sayfa yönlendirmesi.
 *
 * @package KuaforRandevu\Admin
 */

declare( strict_types = 1 );

namespace KuaforRandevu\Admin;

use KuaforRandevu\Admin\Pages\AppointmentsPage;
use KuaforRandevu\Admin\Pages\CalendarPage;
use KuaforRandevu\Admin\Pages\CustomersPage;
use KuaforRandevu\Admin\Pages\DashboardPage;
use KuaforRandevu\Admin\Pages\ReportsPage;
use KuaforRandevu\Admin\Pages\ServiceDesignPage;
use KuaforRandevu\Admin\Pages\ServicesPage;
use KuaforRandevu\Admin\Pages\SettingsPage;
use KuaforRandevu\Admin\Pages\StaffPage;
use KuaforRandevu\Core\Capabilities;
use KuaforRandevu\Core\Container;
use KuaforRandevu\Repositories\AppointmentRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Panel menüsünü kaydeder ve sayfaları yönlendirir.
 */
final class AdminMenu {

	/** Ana menü slug'ı. */
	public const MENU_SLUG = 'kuafor-randevu';

	/**
	 * Servis konteyneri.
	 *
	 * @var Container
	 */
	private Container $container;

	/**
	 * Sayfa örnekleri.
	 *
	 * @var array<string, Pages\AbstractPage>
	 */
	private array $pages = array();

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
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
	}

	/**
	 * Menüyü kaydeder.
	 *
	 * @return void
	 */
	public function register_menu(): void {
		$this->pages = array(
			'dashboard'    => new DashboardPage( $this->container ),
			'appointments' => new AppointmentsPage( $this->container ),
			'calendar'     => new CalendarPage( $this->container ),
			'customers'    => new CustomersPage( $this->container ),
			'staff'        => new StaffPage( $this->container ),
			'services'     => new ServicesPage( $this->container ),
			'design'       => new ServiceDesignPage( $this->container ),
			'reports'      => new ReportsPage( $this->container ),
			'settings'     => new SettingsPage( $this->container ),
		);

		/**
		 * Panel erişimi için gereken temel yetki.
		 *
		 * @param string $capability Yetki.
		 */
		$base_cap = (string) apply_filters( 'kfr_admin_capability', Capabilities::MANAGE_APPOINTMENTS );

		add_menu_page(
			__( 'Kuaför Randevu', 'kuafor-randevu' ),
			$this->menu_title(),
			$base_cap,
			self::MENU_SLUG,
			array( $this->pages['dashboard'], 'render' ),
			'dashicons-calendar-alt',
			26
		);

		$submenus = array(
			array( self::MENU_SLUG, __( 'Gösterge Paneli', 'kuafor-randevu' ), 'dashboard', $base_cap ),
			array( 'kfr-appointments', __( 'Randevular', 'kuafor-randevu' ), 'appointments', Capabilities::MANAGE_APPOINTMENTS ),
			array( 'kfr-calendar', __( 'Takvim', 'kuafor-randevu' ), 'calendar', Capabilities::MANAGE_APPOINTMENTS ),
			array( 'kfr-customers', __( 'Müşteriler', 'kuafor-randevu' ), 'customers', Capabilities::MANAGE_CUSTOMERS ),
			array( 'kfr-staff', __( 'Personeller', 'kuafor-randevu' ), 'staff', Capabilities::MANAGE_STAFF ),
			array( 'kfr-services', __( 'Hizmetler', 'kuafor-randevu' ), 'services', Capabilities::MANAGE_SERVICES ),
			array( 'kfr-service-design', __( 'Hizmet Tasarımı', 'kuafor-randevu' ), 'design', Capabilities::MANAGE_SETTINGS ),
			array( 'kfr-reports', __( 'Raporlar', 'kuafor-randevu' ), 'reports', Capabilities::VIEW_REPORTS ),
			array( 'kfr-settings', __( 'Ayarlar', 'kuafor-randevu' ), 'settings', Capabilities::MANAGE_SETTINGS ),
		);

		foreach ( $submenus as $submenu ) {
			[ $slug, $title, $page_key, $capability ] = $submenu;

			add_submenu_page(
				self::MENU_SLUG,
				$title,
				$title,
				$capability,
				$slug,
				array( $this->pages[ $page_key ], 'render' )
			);
		}

		/*
		 * Kurulum sihirbazı menüde görünmez; yalnızca doğrudan
		 * bağlantıyla erişilir.
		 */
		add_submenu_page(
			'',
			__( 'Kurulum Sihirbazı', 'kuafor-randevu' ),
			__( 'Kurulum Sihirbazı', 'kuafor-randevu' ),
			Capabilities::MANAGE_SETTINGS,
			'kfr-setup',
			array( $this->container->get( \KuaforRandevu\Setup\SetupWizard::class ), 'render' )
		);
	}

	/**
	 * Menü başlığını bekleyen randevu rozetiyle birlikte döndürür.
	 *
	 * @return string
	 */
	private function menu_title(): string {
		$title = __( 'Randevular', 'kuafor-randevu' );

		/** @var AppointmentRepository $repository */
		$repository = $this->container->get( AppointmentRepository::class );

		$pending = $repository->count_pending();

		if ( $pending <= 0 ) {
			return $title;
		}

		return sprintf(
			'%s <span class="awaiting-mod"><span class="pending-count">%d</span></span>',
			$title,
			$pending
		);
	}
}
