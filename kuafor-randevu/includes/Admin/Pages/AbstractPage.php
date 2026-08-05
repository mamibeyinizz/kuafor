<?php
/**
 * Yönetim sayfası temel sınıfı.
 *
 * @package KuaforRandevu\Admin\Pages
 */

declare( strict_types = 1 );

namespace KuaforRandevu\Admin\Pages;

use KuaforRandevu\Core\Container;
use KuaforRandevu\Support\Sanitizer;
use KuaforRandevu\Support\Security;
use KuaforRandevu\Support\Template;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Panel ekranlarının ortak davranışı.
 *
 * Sayfa sınıfları görünüm verisini hazırlar ve şablonu çağırır; HTML
 * üretimi templates/ dizinindedir. Böylece mantık ve sunum ayrılır
 * ve şablonlar tema tarafından geçersiz kılınabilir.
 */
abstract class AbstractPage {

	/**
	 * Servis konteyneri.
	 *
	 * @var Container
	 */
	protected Container $container;

	/**
	 * Kurucu.
	 *
	 * @param Container $container Konteyner.
	 */
	public function __construct( Container $container ) {
		$this->container = $container;
	}

	/**
	 * Sayfayı görüntülemek için gereken yetki.
	 *
	 * @return string
	 */
	abstract public function capability(): string;

	/**
	 * Kullanılacak şablon adı.
	 *
	 * @return string
	 */
	abstract protected function template(): string;

	/**
	 * Şablona aktarılacak veriyi hazırlar.
	 *
	 * @return array<string, mixed>
	 */
	abstract protected function view_data(): array;

	/**
	 * Sayfayı render eder.
	 *
	 * @return void
	 */
	public function render(): void {
		if ( ! Security::can( $this->capability() ) ) {
			wp_die(
				esc_html__( 'Bu sayfayı görüntüleme yetkiniz bulunmuyor.', 'kuafor-randevu' ),
				esc_html__( 'Yetkisiz erişim', 'kuafor-randevu' ),
				array( 'response' => 403 )
			);
		}

		Template::render( $this->template(), $this->view_data() );
	}

	/**
	 * GET parametresinden temizlenmiş metin okur.
	 *
	 * @param string $key     Anahtar.
	 * @param string $default Varsayılan.
	 * @return string
	 */
	protected function query( string $key, string $default = '' ): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Salt okunur filtre parametresi.
		return Sanitizer::text( $_GET, $key, $default );
	}

	/**
	 * GET parametresinden tam sayı okur.
	 *
	 * @param string $key     Anahtar.
	 * @param int    $default Varsayılan.
	 * @return int
	 */
	protected function query_int( string $key, int $default = 0 ): int {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Salt okunur filtre parametresi.
		return Sanitizer::int( $_GET, $key, $default, 0 );
	}
}
