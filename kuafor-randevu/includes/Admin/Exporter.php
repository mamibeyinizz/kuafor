<?php
/**
 * CSV dışa aktarma.
 *
 * @package KuaforRandevu\Admin
 */

declare( strict_types = 1 );

namespace KuaforRandevu\Admin;

use KuaforRandevu\Core\Capabilities;
use KuaforRandevu\Core\Container;
use KuaforRandevu\Services\ReportService;
use KuaforRandevu\Support\DateTimeHelper;
use KuaforRandevu\Support\Sanitizer;
use KuaforRandevu\Support\Security;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Randevu listesini CSV olarak indirir.
 *
 * AJAX yerine admin-post kullanılır: dosya indirme işlemi tarayıcıya
 * doğrudan bir yanıt akışı gerektirir.
 */
final class Exporter {

	/** admin-post eylemi. */
	public const ACTION = 'kfr_export_appointments';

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
		add_action( 'admin_post_' . self::ACTION, array( $this, 'handle' ) );
	}

	/**
	 * Dışa aktarma bağlantısını üretir.
	 *
	 * @param string $from Başlangıç tarihi.
	 * @param string $to   Bitiş tarihi.
	 * @return string
	 */
	public static function url( string $from = '', string $to = '' ): string {
		return wp_nonce_url(
			add_query_arg(
				array(
					'action' => self::ACTION,
					'from'   => $from,
					'to'     => $to,
				),
				admin_url( 'admin-post.php' )
			),
			self::ACTION
		);
	}

	/**
	 * İsteği işler ve CSV çıktısı üretir.
	 *
	 * @return void
	 */
	public function handle(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Hemen aşağıda doğrulanıyor.
		$query = $_GET;

		$nonce = Sanitizer::text( $query, '_wpnonce' );

		if ( ! wp_verify_nonce( $nonce, self::ACTION ) ) {
			wp_die(
				esc_html__( 'Güvenlik doğrulaması başarısız.', 'kuafor-randevu' ),
				esc_html__( 'Hata', 'kuafor-randevu' ),
				array( 'response' => 403 )
			);
		}

		if ( ! Security::can( Capabilities::VIEW_REPORTS ) && ! Security::can( Capabilities::MANAGE_APPOINTMENTS ) ) {
			wp_die(
				esc_html__( 'Bu işlem için yetkiniz bulunmuyor.', 'kuafor-randevu' ),
				esc_html__( 'Yetkisiz erişim', 'kuafor-randevu' ),
				array( 'response' => 403 )
			);
		}

		$from = Sanitizer::date( $query, 'from' );
		$to   = Sanitizer::date( $query, 'to' );

		if ( '' === $from ) {
			$from = DateTimeHelper::now()->modify( '-1 year' )->format( DateTimeHelper::DATE_FORMAT );
		}

		if ( '' === $to || $to < $from ) {
			$to = DateTimeHelper::today();
		}

		/** @var ReportService $reports */
		$reports = $this->container->get( ReportService::class );

		$csv      = $reports->export_csv( $from, $to );
		$filename = sprintf( 'randevular-%s-%s.csv', $from, $to );

		nocache_headers();
		header( 'Content-Type: text/csv; charset=UTF-8' );
		header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
		header( 'Content-Length: ' . strlen( $csv ) );

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSV ham çıktıdır; kaçışlama fputcsv tarafından yapılır.
		echo $csv;
		exit;
	}
}
