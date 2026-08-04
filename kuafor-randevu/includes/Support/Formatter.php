<?php
/**
 * Görüntüleme biçimlendiricileri.
 *
 * @package KuaforRandevu\Support
 */

declare( strict_types = 1 );

namespace KuaforRandevu\Support;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Para, süre, tarih ve telefon biçimleme.
 */
final class Formatter {

	/**
	 * Tutarı para birimiyle biçimler.
	 *
	 * @param float       $amount   Tutar.
	 * @param string|null $currency Para birimi simgesi (null: ayarlardan).
	 * @param string|null $position Simge konumu: "left" veya "right".
	 * @return string
	 */
	public static function price( float $amount, ?string $currency = null, ?string $position = null ): string {
		$settings = \KuaforRandevu\Services\SettingsService::instance();
		$currency = $currency ?? (string) $settings->get( 'general.currency', '₺' );
		$position = $position ?? (string) $settings->get( 'general.currency_position', 'right' );

		$formatted = number_format_i18n( $amount, ( fmod( $amount, 1.0 ) > 0 ) ? 2 : 0 );

		return 'left' === $position
			? $currency . $formatted
			: $formatted . ' ' . $currency;
	}

	/**
	 * Dakikayı okunabilir süreye çevirir (90 → "1 sa 30 dk").
	 *
	 * @param int $minutes Dakika.
	 * @return string
	 */
	public static function duration( int $minutes ): string {
		if ( $minutes <= 0 ) {
			return '—';
		}

		$hours = intdiv( $minutes, 60 );
		$rest  = $minutes % 60;

		if ( 0 === $hours ) {
			/* translators: %d: dakika */
			return sprintf( __( '%d dk', 'kuafor-randevu' ), $rest );
		}

		if ( 0 === $rest ) {
			/* translators: %d: saat */
			return sprintf( __( '%d sa', 'kuafor-randevu' ), $hours );
		}

		/* translators: 1: saat, 2: dakika */
		return sprintf( __( '%1$d sa %2$d dk', 'kuafor-randevu' ), $hours, $rest );
	}

	/**
	 * Tarihi "12 Ağustos 2026, Çarşamba" biçiminde döndürür.
	 *
	 * @param string $date     Y-m-d.
	 * @param bool   $with_day Gün adı eklensin mi?
	 * @return string
	 */
	public static function date( string $date, bool $with_day = true ): string {
		$obj = DateTimeHelper::create_from_format( $date );

		if ( null === $obj ) {
			return $date;
		}

		$months = DateTimeHelper::month_names();
		$days   = DateTimeHelper::day_names();

		$out = sprintf(
			'%d %s %d',
			(int) $obj->format( 'j' ),
			$months[ (int) $obj->format( 'n' ) ] ?? '',
			(int) $obj->format( 'Y' )
		);

		if ( $with_day ) {
			$out .= ', ' . ( $days[ (int) $obj->format( 'w' ) ] ?? '' );
		}

		return $out;
	}

	/**
	 * Saati H:i biçimine indirger.
	 *
	 * @param string $time Saat.
	 * @return string
	 */
	public static function time( string $time ): string {
		return substr( trim( $time ), 0, 5 );
	}

	/**
	 * Normalleştirilmiş telefonu okunabilir hâle getirir (5321234567 → 0532 123 45 67).
	 *
	 * @param string $phone Normalleştirilmiş numara.
	 * @return string
	 */
	public static function phone( string $phone ): string {
		if ( 10 !== strlen( $phone ) ) {
			return $phone;
		}

		return sprintf(
			'0%s %s %s %s',
			substr( $phone, 0, 3 ),
			substr( $phone, 3, 3 ),
			substr( $phone, 6, 2 ),
			substr( $phone, 8, 2 )
		);
	}

	/**
	 * Telefonu WhatsApp bağlantısı için uluslararası biçime çevirir.
	 *
	 * @param string $phone Normalleştirilmiş numara.
	 * @return string
	 */
	public static function whatsapp_number( string $phone ): string {
		return '' === $phone ? '' : '90' . $phone;
	}

	/**
	 * Randevu durumu etiketleri.
	 *
	 * @return array<string, string>
	 */
	public static function status_labels(): array {
		return array(
			'pending'   => __( 'Beklemede', 'kuafor-randevu' ),
			'confirmed' => __( 'Onaylandı', 'kuafor-randevu' ),
			'completed' => __( 'Tamamlandı', 'kuafor-randevu' ),
			'cancelled' => __( 'İptal Edildi', 'kuafor-randevu' ),
			'rejected'  => __( 'Reddedildi', 'kuafor-randevu' ),
			'no_show'   => __( 'Gelmedi', 'kuafor-randevu' ),
		);
	}

	/**
	 * Durum etiketini döndürür.
	 *
	 * @param string $status Durum anahtarı.
	 * @return string
	 */
	public static function status_label( string $status ): string {
		$labels = self::status_labels();

		return $labels[ $status ] ?? $status;
	}

	/**
	 * Not tipi etiketleri (gizli müşteri notları).
	 *
	 * @return array<string, string>
	 */
	public static function note_types(): array {
		return array(
			'general'       => __( 'Genel', 'kuafor-randevu' ),
			'allergy'       => __( 'Alerji / Hassasiyet', 'kuafor-randevu' ),
			'color_formula' => __( 'Boya Formülü', 'kuafor-randevu' ),
			'behavior'      => __( 'Davranış', 'kuafor-randevu' ),
			'discount'      => __( 'İndirim', 'kuafor-randevu' ),
			'preference'    => __( 'Tercih', 'kuafor-randevu' ),
		);
	}

	/**
	 * Baş harflerden avatar metni üretir.
	 *
	 * @param string $first Ad.
	 * @param string $last  Soyad.
	 * @return string
	 */
	public static function initials( string $first, string $last = '' ): string {
		$a = '' !== $first ? mb_substr( $first, 0, 1 ) : '';
		$b = '' !== $last ? mb_substr( $last, 0, 1 ) : '';

		return mb_strtoupper( $a . $b );
	}
}
