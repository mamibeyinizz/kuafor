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

	/** admin-post eylemi — randevular. */
	public const ACTION = 'kfr_export_appointments';

	/** admin-post eylemi — hizmetler. */
	public const ACTION_SERVICES = 'kfr_export_services';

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
		add_action( 'admin_post_' . self::ACTION_SERVICES, array( $this, 'handle_services' ) );
	}

	/**
	 * Hizmet dışa aktarma bağlantısını üretir.
	 *
	 * @return string
	 */
	public static function services_url(): string {
		return wp_nonce_url(
			add_query_arg( 'action', self::ACTION_SERVICES, admin_url( 'admin-post.php' ) ),
			self::ACTION_SERVICES
		);
	}

	/**
	 * Hizmetleri CSV olarak indirir.
	 *
	 * Çıktı biçimi, içe aktarma ile birebir aynıdır: dışa aktarılan
	 * dosya düzenlenip doğrudan geri yüklenebilir.
	 *
	 * @return void
	 */
	public function handle_services(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Hemen aşağıda doğrulanıyor.
		$nonce = Sanitizer::text( $_GET, '_wpnonce' );

		if ( ! wp_verify_nonce( $nonce, self::ACTION_SERVICES ) ) {
			wp_die(
				esc_html__( 'Güvenlik doğrulaması başarısız.', 'kuafor-randevu' ),
				esc_html__( 'Hata', 'kuafor-randevu' ),
				array( 'response' => 403 )
			);
		}

		if ( ! Security::can( Capabilities::MANAGE_SERVICES ) ) {
			wp_die(
				esc_html__( 'Bu işlem için yetkiniz bulunmuyor.', 'kuafor-randevu' ),
				esc_html__( 'Yetkisiz erişim', 'kuafor-randevu' ),
				array( 'response' => 403 )
			);
		}

		/** @var \KuaforRandevu\Repositories\ServiceRepository $services */
		$services = $this->container->get( \KuaforRandevu\Repositories\ServiceRepository::class );
		/** @var \KuaforRandevu\Services\SettingsService $settings */
		$settings = $this->container->get( \KuaforRandevu\Services\SettingsService::class );

		$handle = fopen( 'php://temp', 'r+' );

		if ( false === $handle ) {
			wp_die( esc_html__( 'Dosya oluşturulamadı.', 'kuafor-randevu' ) );
		}

		// Excel'in UTF-8 Türkçe karakterleri doğru okuması için BOM.
		fwrite( $handle, "\xEF\xBB\xBF" );

		fputcsv(
			$handle,
			array(
				__( 'Kategori', 'kuafor-randevu' ),
				__( 'Hizmet', 'kuafor-randevu' ),
				__( 'Süre (dk)', 'kuafor-randevu' ),
				__( 'Fiyat', 'kuafor-randevu' ),
				__( 'İndirimli Fiyat', 'kuafor-randevu' ),
				__( 'Açıklama', 'kuafor-randevu' ),
				__( 'Aktif', 'kuafor-randevu' ),
			),
			';'
		);

		foreach ( $services->get_with_category( $settings->branch_id() ) as $row ) {
			fputcsv(
				$handle,
				array(
					(string) ( $row['category_name'] ?? '' ),
					(string) $row['name'],
					(string) $row['duration'],
					(string) $row['price'],
					null === $row['sale_price'] ? '' : (string) $row['sale_price'],
					(string) $row['description'],
					! empty( $row['is_active'] ) ? '1' : '0',
				),
				';'
			);
		}

		rewind( $handle );
		$csv = (string) stream_get_contents( $handle );
		fclose( $handle );

		nocache_headers();
		header( 'Content-Type: text/csv; charset=UTF-8' );
		header( 'Content-Disposition: attachment; filename="hizmetler-' . DateTimeHelper::today() . '.csv"' );
		header( 'Content-Length: ' . strlen( $csv ) );

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSV ham çıktıdır.
		echo $csv;
		exit;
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
