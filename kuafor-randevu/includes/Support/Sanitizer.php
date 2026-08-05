<?php
/**
 * Girdi temizleme yardımcıları.
 *
 * @package KuaforRandevu\Support
 */

declare( strict_types = 1 );

namespace KuaforRandevu\Support;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Tip bazlı temizleme fonksiyonları.
 *
 * Kural: hiçbir $_POST/$_GET değeri bu sınıftan geçmeden kullanılmaz.
 */
final class Sanitizer {

	/**
	 * İstek dizisinden temizlenmiş metin alır.
	 *
	 * @param array<string, mixed> $source  Kaynak dizi ($_POST vb.).
	 * @param string               $key     Anahtar.
	 * @param string               $default Varsayılan.
	 * @return string
	 */
	public static function text( array $source, string $key, string $default = '' ): string {
		if ( ! isset( $source[ $key ] ) || is_array( $source[ $key ] ) ) {
			return $default;
		}

		return sanitize_text_field( wp_unslash( (string) $source[ $key ] ) );
	}

	/**
	 * Çok satırlı metin (HTML olmadan).
	 *
	 * @param array<string, mixed> $source Kaynak dizi.
	 * @param string               $key    Anahtar.
	 * @return string
	 */
	public static function textarea( array $source, string $key ): string {
		if ( ! isset( $source[ $key ] ) || is_array( $source[ $key ] ) ) {
			return '';
		}

		return sanitize_textarea_field( wp_unslash( (string) $source[ $key ] ) );
	}

	/**
	 * Sınırlı HTML'e izin veren zengin metin (KVKK metni gibi alanlar).
	 *
	 * @param array<string, mixed> $source Kaynak dizi.
	 * @param string               $key    Anahtar.
	 * @return string
	 */
	public static function rich_text( array $source, string $key ): string {
		if ( ! isset( $source[ $key ] ) || is_array( $source[ $key ] ) ) {
			return '';
		}

		return wp_kses_post( wp_unslash( (string) $source[ $key ] ) );
	}

	/**
	 * Tam sayı (isteğe bağlı aralık kısıtlamasıyla).
	 *
	 * @param array<string, mixed> $source  Kaynak dizi.
	 * @param string               $key     Anahtar.
	 * @param int                  $default Varsayılan.
	 * @param int|null             $min     Alt sınır.
	 * @param int|null             $max     Üst sınır.
	 * @return int
	 */
	public static function int( array $source, string $key, int $default = 0, ?int $min = null, ?int $max = null ): int {
		if ( ! isset( $source[ $key ] ) || is_array( $source[ $key ] ) ) {
			$value = $default;
		} else {
			$value = (int) $source[ $key ];
		}

		if ( null !== $min ) {
			$value = max( $min, $value );
		}

		if ( null !== $max ) {
			$value = min( $max, $value );
		}

		return $value;
	}

	/**
	 * Ondalık sayı.
	 *
	 * @param array<string, mixed> $source  Kaynak dizi.
	 * @param string               $key     Anahtar.
	 * @param float                $default Varsayılan.
	 * @return float
	 */
	public static function decimal( array $source, string $key, float $default = 0.0 ): float {
		if ( ! isset( $source[ $key ] ) || is_array( $source[ $key ] ) ) {
			return $default;
		}

		return self::to_float( (string) $source[ $key ], $default );
	}

	/**
	 * Metni ondalık sayıya çevirir.
	 *
	 * Hem "1250.50" hem de Türkçe biçimdeki "1.250,50" kabul edilir.
	 * Kural: son görülen ayırıcı ondalık ayırıcıdır, diğerleri binlik
	 * ayırıcı sayılıp atılır. Böylece "1,250.50" da doğru okunur.
	 *
	 * @param string $value   Ham değer.
	 * @param float  $default Geçersizse dönecek değer.
	 * @return float
	 */
	public static function to_float( string $value, float $default = 0.0 ): float {
		$raw = preg_replace( '/[^0-9,.\-]/', '', $value );

		if ( null === $raw || '' === $raw ) {
			return $default;
		}

		$last_comma = strrpos( $raw, ',' );
		$last_dot   = strrpos( $raw, '.' );

		if ( false !== $last_comma && false !== $last_dot ) {
			// İki ayırıcı da var: sonda olan ondalık ayırıcıdır.
			if ( $last_comma > $last_dot ) {
				$raw = str_replace( '.', '', $raw );
				$raw = str_replace( ',', '.', $raw );
			} else {
				$raw = str_replace( ',', '', $raw );
			}
		} elseif ( false !== $last_comma ) {
			// Yalnızca virgül var: ondalık ayırıcı kabul edilir.
			$raw = str_replace( ',', '.', $raw );
		}

		return round( (float) $raw, 2 );
	}

	/**
	 * Mantıksal değer ("1", "true", "on", "yes" kabul edilir).
	 *
	 * @param array<string, mixed> $source Kaynak dizi.
	 * @param string               $key    Anahtar.
	 * @return bool
	 */
	public static function bool( array $source, string $key ): bool {
		if ( ! isset( $source[ $key ] ) ) {
			return false;
		}

		$value = is_array( $source[ $key ] ) ? '' : strtolower( (string) $source[ $key ] );

		return in_array( $value, array( '1', 'true', 'on', 'yes', 'evet' ), true );
	}

	/**
	 * E-posta adresi.
	 *
	 * @param array<string, mixed> $source Kaynak dizi.
	 * @param string               $key    Anahtar.
	 * @return string Geçersizse boş dize.
	 */
	public static function email( array $source, string $key ): string {
		if ( ! isset( $source[ $key ] ) || is_array( $source[ $key ] ) ) {
			return '';
		}

		$email = sanitize_email( wp_unslash( (string) $source[ $key ] ) );

		return is_email( $email ) ? $email : '';
	}

	/**
	 * URL.
	 *
	 * @param array<string, mixed> $source Kaynak dizi.
	 * @param string               $key    Anahtar.
	 * @return string
	 */
	public static function url( array $source, string $key ): string {
		if ( ! isset( $source[ $key ] ) || is_array( $source[ $key ] ) ) {
			return '';
		}

		return esc_url_raw( wp_unslash( (string) $source[ $key ] ) );
	}

	/**
	 * Telefon numarasını normalleştirir.
	 *
	 * Türkiye numaraları için 10 haneli yerel biçime indirger (5xxxxxxxxx);
	 * böylece "0532...", "+90532...", "(532) ..." aynı müşteriye eşleşir.
	 *
	 * @param string $phone Ham numara.
	 * @return string Normalleştirilmiş numara.
	 */
	public static function phone( string $phone ): string {
		$digits = preg_replace( '/[^0-9+]/', '', $phone );

		if ( null === $digits || '' === $digits ) {
			return '';
		}

		// Uluslararası önekleri temizle.
		$digits = preg_replace( '/^\+?90/', '', $digits );
		$digits = preg_replace( '/^0+/', '', (string) $digits );

		return substr( (string) $digits, 0, 15 );
	}

	/**
	 * İstek dizisinden telefon alır ve normalleştirir.
	 *
	 * @param array<string, mixed> $source Kaynak dizi.
	 * @param string               $key    Anahtar.
	 * @return string
	 */
	public static function phone_field( array $source, string $key ): string {
		return self::phone( self::text( $source, $key ) );
	}

	/**
	 * HEX renk kodu.
	 *
	 * @param array<string, mixed> $source  Kaynak dizi.
	 * @param string               $key     Anahtar.
	 * @param string               $default Varsayılan renk.
	 * @return string
	 */
	public static function color( array $source, string $key, string $default = '#c2185b' ): string {
		if ( ! isset( $source[ $key ] ) || is_array( $source[ $key ] ) ) {
			return $default;
		}

		$color = sanitize_hex_color( wp_unslash( (string) $source[ $key ] ) );

		return ( null === $color || '' === $color ) ? $default : $color;
	}

	/**
	 * Tarih (Y-m-d). Geçersizse boş dize döner.
	 *
	 * @param array<string, mixed> $source Kaynak dizi.
	 * @param string               $key    Anahtar.
	 * @return string
	 */
	public static function date( array $source, string $key ): string {
		$value = self::text( $source, $key );

		return DateTimeHelper::is_valid_date( $value ) ? $value : '';
	}

	/**
	 * Saat (H:i). Geçersizse boş dize döner.
	 *
	 * @param array<string, mixed> $source Kaynak dizi.
	 * @param string               $key    Anahtar.
	 * @return string
	 */
	public static function time( array $source, string $key ): string {
		$value = self::text( $source, $key );

		if ( ! DateTimeHelper::is_valid_time( $value ) ) {
			return '';
		}

		// Saniyeyi kırp: H:i biçimine indirge.
		return substr( $value, 0, 5 );
	}

	/**
	 * İzin verilen değerler kümesinden birini seçer.
	 *
	 * @param array<string, mixed> $source  Kaynak dizi.
	 * @param string               $key     Anahtar.
	 * @param string[]             $allowed İzin verilen değerler.
	 * @param string               $default Varsayılan.
	 * @return string
	 */
	public static function enum( array $source, string $key, array $allowed, string $default ): string {
		$value = self::text( $source, $key );

		return in_array( $value, $allowed, true ) ? $value : $default;
	}

	/**
	 * Tam sayı kimlik dizisi.
	 *
	 * @param array<string, mixed> $source Kaynak dizi.
	 * @param string               $key    Anahtar.
	 * @return int[] Benzersiz, pozitif kimlikler.
	 */
	public static function id_list( array $source, string $key ): array {
		if ( ! isset( $source[ $key ] ) ) {
			return array();
		}

		$raw = $source[ $key ];

		if ( is_string( $raw ) ) {
			$raw = explode( ',', $raw );
		}

		if ( ! is_array( $raw ) ) {
			return array();
		}

		$ids = array_map( 'absint', $raw );

		return array_values( array_unique( array_filter( $ids ) ) );
	}

	/**
	 * Slug üretir; boşsa isimden türetir.
	 *
	 * @param string $slug Ham slug.
	 * @param string $name Yedek kaynak.
	 * @return string
	 */
	public static function slug( string $slug, string $name = '' ): string {
		$slug = sanitize_title( '' !== $slug ? $slug : $name );

		return '' !== $slug ? $slug : 'kfr-' . wp_generate_password( 6, false, false );
	}
}
