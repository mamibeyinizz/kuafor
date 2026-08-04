<?php
/**
 * Özel yetkiler (capabilities) ve roller.
 *
 * @package KuaforRandevu\Core
 */

declare( strict_types = 1 );

namespace KuaforRandevu\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Eklentiye özgü yetkileri yönetir.
 *
 * Salon sahibi ile resepsiyonist aynı kişi değildir; özellikle gizli
 * müşteri notları ayrı bir yetkiye bağlanmıştır.
 */
final class Capabilities {

	/** Randevuları görüntüleme/yönetme. */
	public const MANAGE_APPOINTMENTS = 'kfr_manage_appointments';

	/** Hizmet ve kategori yönetimi. */
	public const MANAGE_SERVICES = 'kfr_manage_services';

	/** Personel yönetimi. */
	public const MANAGE_STAFF = 'kfr_manage_staff';

	/** Müşteri kayıtlarını yönetme. */
	public const MANAGE_CUSTOMERS = 'kfr_manage_customers';

	/** Gizli müşteri notlarını görme/yazma — ayrı ve hassas yetki. */
	public const VIEW_CUSTOMER_NOTES = 'kfr_view_customer_notes';

	/** Raporlara erişim. */
	public const VIEW_REPORTS = 'kfr_view_reports';

	/** Ayarları değiştirme. */
	public const MANAGE_SETTINGS = 'kfr_manage_settings';

	/** Salon yöneticisi rolü. */
	public const ROLE_MANAGER = 'kfr_salon_manager';

	/** Resepsiyon rolü. */
	public const ROLE_RECEPTIONIST = 'kfr_receptionist';

	/**
	 * Tüm yetkilerin listesi.
	 *
	 * @return string[]
	 */
	public static function all(): array {
		return array(
			self::MANAGE_APPOINTMENTS,
			self::MANAGE_SERVICES,
			self::MANAGE_STAFF,
			self::MANAGE_CUSTOMERS,
			self::VIEW_CUSTOMER_NOTES,
			self::VIEW_REPORTS,
			self::MANAGE_SETTINGS,
		);
	}

	/**
	 * Yetkileri ve rolleri kaydeder (aktivasyonda çalışır).
	 *
	 * @return void
	 */
	public static function install(): void {
		$admin = get_role( 'administrator' );

		if ( $admin instanceof \WP_Role ) {
			foreach ( self::all() as $cap ) {
				$admin->add_cap( $cap );
			}
		}

		// Salon yöneticisi: ayarlar hariç her şey + gizli notlar.
		add_role(
			self::ROLE_MANAGER,
			__( 'Salon Yöneticisi', 'kuafor-randevu' ),
			array(
				'read'                     => true,
				self::MANAGE_APPOINTMENTS  => true,
				self::MANAGE_SERVICES      => true,
				self::MANAGE_STAFF         => true,
				self::MANAGE_CUSTOMERS     => true,
				self::VIEW_CUSTOMER_NOTES  => true,
				self::VIEW_REPORTS         => true,
				self::MANAGE_SETTINGS      => true,
			)
		);

		/*
		 * Resepsiyonist: randevu ve müşteri işlemleri yapar ama gizli
		 * notları göremez, ayarlara ve raporlara erişemez.
		 */
		add_role(
			self::ROLE_RECEPTIONIST,
			__( 'Salon Resepsiyon', 'kuafor-randevu' ),
			array(
				'read'                    => true,
				self::MANAGE_APPOINTMENTS => true,
				self::MANAGE_CUSTOMERS    => true,
			)
		);
	}

	/**
	 * Rolleri kaldırır (uninstall sırasında).
	 *
	 * @return void
	 */
	public static function uninstall(): void {
		$admin = get_role( 'administrator' );

		if ( $admin instanceof \WP_Role ) {
			foreach ( self::all() as $cap ) {
				$admin->remove_cap( $cap );
			}
		}

		remove_role( self::ROLE_MANAGER );
		remove_role( self::ROLE_RECEPTIONIST );
	}

	/**
	 * Mevcut kullanıcının belirtilen yetkiye sahip olup olmadığını döndürür.
	 *
	 * `manage_options` sahibi süper yöneticiler her zaman geçer; böylece
	 * yetkiler henüz senkronize edilmemiş kurulumlarda panel kilitlenmez.
	 *
	 * @param string $capability Yetki adı.
	 * @return bool
	 */
	public static function current_user_can( string $capability ): bool {
		if ( current_user_can( 'manage_options' ) ) {
			return true;
		}

		return current_user_can( $capability );
	}
}
