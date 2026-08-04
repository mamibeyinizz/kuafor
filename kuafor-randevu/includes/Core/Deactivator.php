<?php
/**
 * Eklenti deaktivasyon işlemleri.
 *
 * @package KuaforRandevu\Core
 */

declare( strict_types = 1 );

namespace KuaforRandevu\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Deaktivasyonda yapılan temizlik.
 *
 * Veri SİLİNMEZ — yalnızca zamanlanmış görevler kaldırılır. Verilerin
 * silinmesi yalnızca uninstall.php üzerinden ve kullanıcı onayıyla olur.
 */
final class Deactivator {

	/**
	 * Deaktivasyonu çalıştırır.
	 *
	 * @return void
	 */
	public static function deactivate(): void {
		Cron::unschedule();
		delete_option( 'kfr_activation_redirect' );
		flush_rewrite_rules();

		do_action( 'kfr_deactivated' );
	}
}
