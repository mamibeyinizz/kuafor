<?php
/**
 * AJAX denetleyicisi temel sınıfı.
 *
 * @package KuaforRandevu\Ajax
 */

declare( strict_types = 1 );

namespace KuaforRandevu\Ajax;

use KuaforRandevu\Core\Container;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Ortak AJAX altyapısı: nonce doğrulama, yetki kontrolü, JSON zarfı.
 *
 * Tüm uç noktalar aynı güvenlik zincirinden geçer:
 *   nonce → yetki → hız sınırı → temizleme → doğrulama → iş mantığı
 */
abstract class AbstractAjaxController {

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
	 * AJAX kancalarını bağlar.
	 *
	 * @return void
	 */
	abstract public function register(): void;

	/**
	 * Bu denetleyicinin kullandığı nonce eylemi.
	 *
	 * @return string
	 */
	abstract protected function nonce_action(): string;

	/**
	 * Kancaları toplu bağlar.
	 *
	 * @param array<string, string> $actions Eylem adı => metot adı.
	 * @param bool                  $nopriv  Giriş yapmamış kullanıcılara da açılsın mı?
	 * @return void
	 */
	protected function hook_actions( array $actions, bool $nopriv = false ): void {
		foreach ( $actions as $action => $method ) {
			if ( ! method_exists( $this, $method ) ) {
				continue;
			}

			add_action( 'wp_ajax_' . $action, array( $this, $method ) );

			if ( $nopriv ) {
				add_action( 'wp_ajax_nopriv_' . $action, array( $this, $method ) );
			}
		}
	}

	/**
	 * Nonce'u doğrular; geçersizse isteği sonlandırır.
	 *
	 * @return void
	 */
	protected function verify_nonce(): void {
		$nonce = isset( $_REQUEST['nonce'] )
			? sanitize_text_field( wp_unslash( $_REQUEST['nonce'] ) )
			: '';

		if ( ! wp_verify_nonce( $nonce, $this->nonce_action() ) ) {
			$this->fail(
				'invalid_nonce',
				__( 'Güvenlik doğrulaması başarısız. Lütfen sayfayı yenileyip tekrar deneyiniz.', 'kuafor-randevu' ),
				array(),
				403
			);
		}
	}

	/**
	 * Yetkiyi doğrular; yetersizse isteği sonlandırır.
	 *
	 * @param string $capability Gerekli yetki.
	 * @return void
	 */
	protected function verify_capability( string $capability ): void {
		if ( ! \KuaforRandevu\Support\Security::can( $capability ) ) {
			$this->fail(
				'forbidden',
				__( 'Bu işlem için yetkiniz bulunmuyor.', 'kuafor-randevu' ),
				array(),
				403
			);
		}
	}

	/**
	 * POST verisini döndürür (unslash edilmemiş ham dizi).
	 *
	 * Değerler Sanitizer üzerinden okunmalıdır; bu metot yalnızca
	 * kaynağı merkezîleştirir.
	 *
	 * @return array<string, mixed>
	 */
	protected function request(): array {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce doğrulaması verify_nonce() içinde yapılır.
		return is_array( $_REQUEST ) ? $_REQUEST : array();
	}

	/**
	 * Başarılı yanıt gönderir.
	 *
	 * @param array<string, mixed> $data Yanıt verisi.
	 * @return void
	 */
	protected function success( array $data = array() ): void {
		wp_send_json_success( $data );
	}

	/**
	 * Hata yanıtı gönderir ve isteği sonlandırır.
	 *
	 * @param string                $code    Hata kodu.
	 * @param string                $message Mesaj.
	 * @param array<string, string> $errors  Alan hataları.
	 * @param int                   $status  HTTP durum kodu.
	 * @return void
	 */
	protected function fail( string $code, string $message, array $errors = array(), int $status = 400 ): void {
		wp_send_json_error(
			array(
				'code'    => $code,
				'message' => $message,
				'errors'  => $errors,
			),
			$status
		);
	}
}
