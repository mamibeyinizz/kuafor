<?php
/**
 * Plugin Name:       Kuaför Randevu
 * Plugin URI:        https://example.com/kuafor-randevu
 * Description:       Kadın kuaförleri ve güzellik salonları için profesyonel, AJAX tabanlı online randevu sistemi. Kurulum sihirbazı, modern yönetim paneli, takvim ve [kuafor_randevu] kısa kodu ile gelir.
 * Version:           1.0.0
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            Kuaför Randevu
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       kuafor-randevu
 * Domain Path:       /languages
 *
 * @package KuaforRandevu
 */

declare( strict_types = 1 );

namespace KuaforRandevu;

// Doğrudan erişimi engelle.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Eklenti sabitleri.
 *
 * Tüm yollar/URL'ler tek noktadan tanımlanır; sınıflar sabitleri değil
 * Plugin nesnesinin getter'larını kullanır (test edilebilirlik için).
 */
define( 'KFR_VERSION', '1.0.0' );
define( 'KFR_PLUGIN_FILE', __FILE__ );
define( 'KFR_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'KFR_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'KFR_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );
define( 'KFR_MIN_PHP', '7.4' );
define( 'KFR_MIN_WP', '5.8' );

/**
 * Ortam gereksinimlerini doğrular.
 *
 * Gereksinim karşılanmıyorsa eklenti hiç yüklenmez ve yöneticiye
 * anlaşılır bir uyarı gösterilir. Böylece "beyaz ekran" oluşmaz.
 *
 * @return bool Ortam uygunsa true.
 */
function kfr_check_requirements(): bool {
	global $wp_version;

	$errors = array();

	if ( version_compare( PHP_VERSION, KFR_MIN_PHP, '<' ) ) {
		$errors[] = sprintf(
			/* translators: 1: gerekli PHP sürümü, 2: mevcut PHP sürümü */
			__( 'Kuaför Randevu en az PHP %1$s gerektirir. Sunucunuzda PHP %2$s çalışıyor.', 'kuafor-randevu' ),
			KFR_MIN_PHP,
			PHP_VERSION
		);
	}

	if ( isset( $wp_version ) && version_compare( $wp_version, KFR_MIN_WP, '<' ) ) {
		$errors[] = sprintf(
			/* translators: 1: gerekli WordPress sürümü, 2: mevcut WordPress sürümü */
			__( 'Kuaför Randevu en az WordPress %1$s gerektirir. Sitenizde WordPress %2$s kurulu.', 'kuafor-randevu' ),
			KFR_MIN_WP,
			$wp_version
		);
	}

	if ( empty( $errors ) ) {
		return true;
	}

	add_action(
		'admin_notices',
		static function () use ( $errors ) {
			echo '<div class="notice notice-error"><p><strong>Kuaför Randevu</strong></p><ul style="list-style:disc;padding-left:20px;">';
			foreach ( $errors as $error ) {
				echo '<li>' . esc_html( $error ) . '</li>';
			}
			echo '</ul></div>';
		}
	);

	return false;
}

if ( ! kfr_check_requirements() ) {
	return;
}

/*
 * Otomatik yükleyici.
 * Composer varsa onu, yoksa dahili PSR-4 yükleyicisini kullanır.
 * Böylece eklenti composer install gerektirmeden de çalışır.
 */
if ( file_exists( KFR_PLUGIN_DIR . 'vendor/autoload.php' ) ) {
	require_once KFR_PLUGIN_DIR . 'vendor/autoload.php';
} else {
	require_once KFR_PLUGIN_DIR . 'includes/Core/Autoloader.php';
	Core\Autoloader::register( 'KuaforRandevu\\', KFR_PLUGIN_DIR . 'includes/' );
}

/**
 * Ana eklenti örneğine kısayol.
 *
 * @return Core\Plugin
 */
function kfr(): Core\Plugin {
	return Core\Plugin::instance();
}

// Aktivasyon / deaktivasyon kancaları.
register_activation_hook( __FILE__, array( Core\Activator::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( Core\Deactivator::class, 'deactivate' ) );

/*
 * Çekirdeği başlat.
 * Öncelik 5: diğer eklentiler (Elementor dahil) kancalarımıza
 * bağlanabilsin diye erken çalışır.
 */
add_action( 'plugins_loaded', static function (): void {
	kfr()->boot();
}, 5 );
