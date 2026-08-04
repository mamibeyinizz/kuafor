<?php
/**
 * Tema tarafından geçersiz kılınabilen şablon yükleyici.
 *
 * @package KuaforRandevu\Support
 */

declare( strict_types = 1 );

namespace KuaforRandevu\Support;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Şablonları çözümler ve render eder.
 *
 * Arama sırası:
 *   1. {child-theme}/kuafor-randevu/{name}.php
 *   2. {parent-theme}/kuafor-randevu/{name}.php
 *   3. {plugin}/templates/{name}.php
 *
 * Bu, eklentinin ticari olarak satılabilirliği için kritiktir: tema
 * geliştiricisi eklenti dosyalarına dokunmadan görünümü değiştirebilir.
 */
final class Template {

	/** Tema içindeki override dizini. */
	private const THEME_DIR = 'kuafor-randevu';

	/**
	 * Şablonun mutlak yolunu bulur.
	 *
	 * @param string $name Uzantısız şablon adı (örn. "frontend/wizard").
	 * @return string Bulunamazsa boş dize.
	 */
	public static function locate( string $name ): string {
		// Dizin dışına çıkış denemelerini engelle.
		$name = str_replace( array( '..', "\0" ), '', $name );
		$name = ltrim( $name, '/' );

		$relative = self::THEME_DIR . '/' . $name . '.php';
		$found    = locate_template( array( $relative ), false, false );

		if ( '' === $found ) {
			$plugin_path = KFR_PLUGIN_DIR . 'templates/' . $name . '.php';
			$found       = file_exists( $plugin_path ) ? $plugin_path : '';
		}

		/**
		 * Şablon yolunu değiştirir.
		 *
		 * @param string $found Bulunan yol.
		 * @param string $name  Şablon adı.
		 */
		return (string) apply_filters( 'kfr_template_path', $found, $name );
	}

	/**
	 * Şablonu render eder (doğrudan çıktı verir).
	 *
	 * @param string               $name Şablon adı.
	 * @param array<string, mixed> $args Şablona aktarılacak değişkenler.
	 * @return void
	 */
	public static function render( string $name, array $args = array() ): void {
		$file = self::locate( $name );

		if ( '' === $file || ! file_exists( $file ) ) {
			if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
				echo '<!-- Kuaför Randevu: şablon bulunamadı: ' . esc_html( $name ) . ' -->';
			}

			return;
		}

		// Şablon içinde $args ve tek tek değişkenler kullanılabilsin.
		// phpcs:ignore WordPress.PHP.DontExtract.extract_extract -- Şablon değişkenleri kontrollü ve temizlenmiş bir diziden geliyor.
		extract( $args, EXTR_SKIP );

		include $file;
	}

	/**
	 * Şablonu render edip çıktıyı dize olarak döndürür.
	 *
	 * @param string               $name Şablon adı.
	 * @param array<string, mixed> $args Değişkenler.
	 * @return string
	 */
	public static function get( string $name, array $args = array() ): string {
		ob_start();
		self::render( $name, $args );

		return (string) ob_get_clean();
	}
}
