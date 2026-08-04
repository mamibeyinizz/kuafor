<?php
/**
 * Eklenti aktivasyon işlemleri.
 *
 * @package KuaforRandevu\Core
 */

declare( strict_types = 1 );

namespace KuaforRandevu\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Aktivasyon sırasında bir kereye mahsus çalışan işler.
 */
final class Activator {

	/**
	 * Aktivasyonu çalıştırır.
	 *
	 * @return void
	 */
	public static function activate(): void {
		Installer::install();
		Capabilities::install();
		Cron::schedule();

		/*
		 * İlk kurulumsa sihirbaza yönlendirme bayrağı bırakılır.
		 * Bayrak admin_init sırasında bir kez okunup silinir.
		 */
		if ( ! get_option( 'kfr_setup_completed' ) ) {
			add_option( 'kfr_activation_redirect', 1, '', 'no' );
			add_option( 'kfr_setup_completed', 0, '', 'yes' );
		}

		update_option( 'kfr_version', KFR_VERSION, true );

		// Kalıcı bağlantıları tazele (ileride rewrite kuralı eklenirse hazır).
		flush_rewrite_rules();

		/**
		 * Eklenti aktive edildikten sonra tetiklenir.
		 *
		 * @param string $version Eklenti sürümü.
		 */
		do_action( 'kfr_activated', KFR_VERSION );
	}
}
