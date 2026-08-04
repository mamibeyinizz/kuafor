<?php
/**
 * Güvenlik yardımcıları: nonce, yetki, hız sınırı, IP.
 *
 * @package KuaforRandevu\Support
 */

declare( strict_types = 1 );

namespace KuaforRandevu\Support;

use KuaforRandevu\Core\Capabilities;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Merkezî güvenlik kontrolleri.
 */
final class Security {

	/** Frontend sihirbaz nonce eylemi. */
	public const NONCE_PUBLIC = 'kfr_wizard_nonce';

	/** Yönetim paneli nonce eylemi. */
	public const NONCE_ADMIN = 'kfr_admin_nonce';

	/** Kurulum sihirbazı nonce eylemi. */
	public const NONCE_SETUP = 'kfr_setup_nonce';

	/**
	 * Frontend nonce üretir.
	 *
	 * @return string
	 */
	public static function public_nonce(): string {
		return wp_create_nonce( self::NONCE_PUBLIC );
	}

	/**
	 * Panel nonce üretir.
	 *
	 * @return string
	 */
	public static function admin_nonce(): string {
		return wp_create_nonce( self::NONCE_ADMIN );
	}

	/**
	 * İstek IP adresini döndürür.
	 *
	 * Proxy başlıkları yalnızca beyaz listeye alınmış bir vekil sunucu
	 * tanımlıysa dikkate alınır; aksi hâlde istemci bunları taklit
	 * ederek hız sınırını atlatabilir.
	 *
	 * @return string
	 */
	public static function get_ip(): string {
		$remote = isset( $_SERVER['REMOTE_ADDR'] )
			? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) )
			: '';

		/**
		 * Vekil sunucu başlıklarına güvenilsin mi?
		 *
		 * Cloudflare/nginx arkasında çalışan kurulumlarda true döndürün.
		 *
		 * @param bool $trust Varsayılan false.
		 */
		if ( apply_filters( 'kfr_trust_proxy_headers', false ) ) {
			foreach ( array( 'HTTP_CF_CONNECTING_IP', 'HTTP_X_REAL_IP', 'HTTP_X_FORWARDED_FOR' ) as $header ) {
				if ( empty( $_SERVER[ $header ] ) ) {
					continue;
				}

				$value = sanitize_text_field( wp_unslash( $_SERVER[ $header ] ) );
				$parts = explode( ',', $value );
				$ip    = trim( $parts[0] );

				if ( filter_var( $ip, FILTER_VALIDATE_IP ) ) {
					return $ip;
				}
			}
		}

		return filter_var( $remote, FILTER_VALIDATE_IP ) ? $remote : '0.0.0.0';
	}

	/**
	 * Basit, transient tabanlı hız sınırlayıcı.
	 *
	 * Sahte toplu randevu gönderimlerine karşı ilk savunma hattıdır.
	 *
	 * @param string $action   Eylem anahtarı (örn. "create_appointment").
	 * @param int    $limit    İzin verilen istek sayısı.
	 * @param int    $window   Pencere süresi (saniye).
	 * @param string $identity Ek kimlik (örn. telefon). Boşsa yalnız IP.
	 * @return bool Sınır aşılmadıysa true.
	 */
	public static function check_rate_limit( string $action, int $limit = 5, int $window = 600, string $identity = '' ): bool {
		/**
		 * Hız sınırı tamamen devre dışı bırakılabilir.
		 *
		 * @param bool   $enabled Varsayılan true.
		 * @param string $action  Eylem anahtarı.
		 */
		if ( ! apply_filters( 'kfr_rate_limit_enabled', true, $action ) ) {
			return true;
		}

		$key   = 'kfr_rl_' . md5( $action . '|' . self::get_ip() . '|' . $identity );
		$count = (int) get_transient( $key );

		if ( $count >= $limit ) {
			return false;
		}

		set_transient( $key, $count + 1, $window );

		return true;
	}

	/**
	 * Mevcut kullanıcının yetkisini denetler.
	 *
	 * @param string $capability Yetki.
	 * @return bool
	 */
	public static function can( string $capability ): bool {
		return Capabilities::current_user_can( $capability );
	}

	/**
	 * Rastgele, okunabilir randevu takip kodu üretir.
	 *
	 * Karışabilecek karakterler (0/O, 1/I) bilinçli olarak çıkarılmıştır;
	 * kod telefonda sesli okunabilmelidir.
	 *
	 * @return string Örnek: KFR-8H2K4M
	 */
	public static function generate_reference_code(): string {
		$alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
		$code     = '';
		$max      = strlen( $alphabet ) - 1;

		for ( $i = 0; $i < 6; $i++ ) {
			$code .= $alphabet[ wp_rand( 0, $max ) ];
		}

		/**
		 * Takip kodu biçimini değiştirir.
		 *
		 * @param string $code Üretilen kod.
		 */
		return apply_filters( 'kfr_appointment_reference_code', 'KFR-' . $code );
	}

	/**
	 * Slot kilit karması üretir.
	 *
	 * appointments.slot_hash sütunundaki UNIQUE indeks ile birleşerek
	 * çift rezervasyonu veritabanı seviyesinde imkânsız kılar.
	 *
	 * @param int    $branch_id      Şube kimliği.
	 * @param int    $staff_id       Personel kimliği.
	 * @param string $start_datetime Başlangıç (Y-m-d H:i:s).
	 * @return string 32 karakterlik karma.
	 */
	public static function slot_hash( int $branch_id, int $staff_id, string $start_datetime ): string {
		return md5( $branch_id . '|' . $staff_id . '|' . $start_datetime );
	}
}
