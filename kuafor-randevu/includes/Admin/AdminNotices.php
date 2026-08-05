<?php
/**
 * Yönetim paneli uyarıları.
 *
 * @package KuaforRandevu\Admin
 */

declare( strict_types = 1 );

namespace KuaforRandevu\Admin;

use KuaforRandevu\Core\Capabilities;
use KuaforRandevu\Core\Container;
use KuaforRandevu\Repositories\AppointmentRepository;
use KuaforRandevu\Repositories\StaffRepository;
use KuaforRandevu\Services\SettingsService;
use KuaforRandevu\Support\Security;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Kurulum ve bekleyen randevu uyarılarını gösterir.
 */
final class AdminNotices {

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
		add_action( 'admin_notices', array( $this, 'render' ) );
	}

	/**
	 * Uyarıları görüntüler.
	 *
	 * @return void
	 */
	public function render(): void {
		if ( ! Security::can( Capabilities::MANAGE_APPOINTMENTS ) ) {
			return;
		}

		$this->setup_notice();
		$this->pending_notice();
		$this->no_staff_notice();
	}

	/**
	 * Kurulum sihirbazı tamamlanmadıysa uyarır.
	 *
	 * @return void
	 */
	private function setup_notice(): void {
		/** @var SettingsService $settings */
		$settings = $this->container->get( SettingsService::class );

		if ( $settings->is_setup_completed() ) {
			return;
		}

		// Zaten sihirbaz ekranındaysak uyarı gösterme.
		if ( $this->is_screen( 'kfr-setup' ) ) {
			return;
		}

		printf(
			'<div class="notice notice-info kfr-notice"><p><strong>%s</strong> %s</p><p><a href="%s" class="button button-primary">%s</a></p></div>',
			esc_html__( 'Kuaför Randevu', 'kuafor-randevu' ),
			esc_html__( 'Sisteminizi kullanmaya başlamak için kurulum sihirbazını tamamlayınız.', 'kuafor-randevu' ),
			esc_url( admin_url( 'admin.php?page=kfr-setup' ) ),
			esc_html__( 'Kurulumu Başlat', 'kuafor-randevu' )
		);
	}

	/**
	 * Bekleyen randevu varsa hatırlatır.
	 *
	 * @return void
	 */
	private function pending_notice(): void {
		/** @var SettingsService $settings */
		$settings = $this->container->get( SettingsService::class );

		if ( ! $settings->is_setup_completed() ) {
			return;
		}

		// Randevu ekranlarında zaten görünür durumda; tekrar etme.
		if ( $this->is_screen( 'kuafor-randevu' ) || $this->is_screen( 'kfr-appointments' ) ) {
			return;
		}

		/** @var AppointmentRepository $appointments */
		$appointments = $this->container->get( AppointmentRepository::class );

		$pending = $appointments->count_pending();

		if ( $pending <= 0 ) {
			return;
		}

		printf(
			'<div class="notice notice-warning kfr-notice"><p><strong>%s</strong> %s <a href="%s">%s</a></p></div>',
			esc_html__( 'Kuaför Randevu', 'kuafor-randevu' ),
			esc_html(
				sprintf(
					/* translators: %d: bekleyen randevu sayısı */
					_n(
						'%d randevu onayınızı bekliyor.',
						'%d randevu onayınızı bekliyor.',
						$pending,
						'kuafor-randevu'
					),
					$pending
				)
			),
			esc_url( admin_url( 'admin.php?page=kfr-appointments&status=pending' ) ),
			esc_html__( 'Randevuları görüntüle', 'kuafor-randevu' )
		);
	}

	/**
	 * Hiç aktif personel yoksa uyarır.
	 *
	 * Personel olmadan hiçbir slot üretilemeyeceği için sihirbaz boş
	 * görünür; bu sessiz hata en sık karşılaşılan destek talebidir.
	 *
	 * @return void
	 */
	private function no_staff_notice(): void {
		/** @var SettingsService $settings */
		$settings = $this->container->get( SettingsService::class );

		if ( ! $settings->is_setup_completed() ) {
			return;
		}

		/** @var StaffRepository $staff */
		$staff = $this->container->get( StaffRepository::class );

		if ( ! empty( $staff->get_active( $settings->branch_id() ) ) ) {
			return;
		}

		printf(
			'<div class="notice notice-error kfr-notice"><p><strong>%s</strong> %s <a href="%s">%s</a></p></div>',
			esc_html__( 'Kuaför Randevu', 'kuafor-randevu' ),
			esc_html__( 'Aktif personeliniz bulunmuyor. Personel eklenmeden randevu formunda müsait saat görüntülenemez.', 'kuafor-randevu' ),
			esc_url( admin_url( 'admin.php?page=kfr-staff' ) ),
			esc_html__( 'Personel ekle', 'kuafor-randevu' )
		);
	}

	/**
	 * Mevcut ekranın belirtilen sayfa olup olmadığını denetler.
	 *
	 * @param string $page Sayfa slug'ı.
	 * @return bool
	 */
	private function is_screen( string $page ): bool {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Salt okunur ekran tespiti.
		$current = isset( $_GET['page'] ) ? sanitize_text_field( wp_unslash( $_GET['page'] ) ) : '';

		return $current === $page;
	}
}
