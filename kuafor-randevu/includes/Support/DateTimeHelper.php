<?php
/**
 * Saat dilimi güvenli tarih/saat yardımcıları.
 *
 * @package KuaforRandevu\Support
 */

declare( strict_types = 1 );

namespace KuaforRandevu\Support;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Tüm tarih hesaplarını sitenin saat diliminde yapar.
 *
 * Randevu sistemlerinde en sık yapılan hata, PHP'nin varsayılan UTC
 * saatiyle WordPress'in yerel saatini karıştırmaktır; bu sınıf her
 * hesabı `wp_timezone()` üzerinden yürüterek bunu engeller.
 */
final class DateTimeHelper {

	/** Veritabanı tarih biçimi. */
	public const DATE_FORMAT = 'Y-m-d';

	/** Veritabanı saat biçimi. */
	public const TIME_FORMAT = 'H:i:s';

	/** Veritabanı tarih-saat biçimi. */
	public const DATETIME_FORMAT = 'Y-m-d H:i:s';

	/**
	 * Sitenin saat dilimindeki "şimdi".
	 *
	 * @return \DateTimeImmutable
	 */
	public static function now(): \DateTimeImmutable {
		return new \DateTimeImmutable( 'now', wp_timezone() );
	}

	/**
	 * Bugünün tarihi (Y-m-d).
	 *
	 * @return string
	 */
	public static function today(): string {
		return self::now()->format( self::DATE_FORMAT );
	}

	/**
	 * Metinden yerel saat diliminde DateTimeImmutable üretir.
	 *
	 * @param string $value Tarih metni.
	 * @return \DateTimeImmutable|null Geçersizse null.
	 */
	public static function create( string $value ): ?\DateTimeImmutable {
		$value = trim( $value );

		if ( '' === $value ) {
			return null;
		}

		try {
			return new \DateTimeImmutable( $value, wp_timezone() );
		} catch ( \Exception $e ) {
			return null;
		}
	}

	/**
	 * Katı biçim doğrulaması yaparak tarih üretir.
	 *
	 * `create()` gevşektir ("yarın" gibi ifadeleri kabul eder); kullanıcı
	 * girdisi için bu metot tercih edilmelidir.
	 *
	 * @param string $value  Girdi.
	 * @param string $format Beklenen biçim.
	 * @return \DateTimeImmutable|null
	 */
	public static function create_from_format( string $value, string $format = self::DATE_FORMAT ): ?\DateTimeImmutable {
		$date = \DateTimeImmutable::createFromFormat( '!' . $format, trim( $value ), wp_timezone() );

		if ( false === $date ) {
			return null;
		}

		// createFromFormat "2026-02-31" gibi taşan değerleri kabul eder; geri dönüşle doğrula.
		if ( $date->format( $format ) !== trim( $value ) ) {
			return null;
		}

		return $date;
	}

	/**
	 * Y-m-d biçiminde geçerli bir tarih mi?
	 *
	 * @param string $value Girdi.
	 * @return bool
	 */
	public static function is_valid_date( string $value ): bool {
		return null !== self::create_from_format( $value, self::DATE_FORMAT );
	}

	/**
	 * H:i veya H:i:s biçiminde geçerli bir saat mi?
	 *
	 * @param string $value Girdi.
	 * @return bool
	 */
	public static function is_valid_time( string $value ): bool {
		return 1 === preg_match( '/^([01]\d|2[0-3]):([0-5]\d)(:([0-5]\d))?$/', trim( $value ) );
	}

	/**
	 * "H:i" saatini gece yarısından itibaren dakikaya çevirir.
	 *
	 * @param string $time Saat.
	 * @return int Dakika.
	 */
	public static function time_to_minutes( string $time ): int {
		$parts = explode( ':', trim( $time ) );

		$hours   = isset( $parts[0] ) ? (int) $parts[0] : 0;
		$minutes = isset( $parts[1] ) ? (int) $parts[1] : 0;

		return ( $hours * 60 ) + $minutes;
	}

	/**
	 * Dakikayı "H:i" biçimine çevirir.
	 *
	 * @param int $minutes Gece yarısından itibaren dakika.
	 * @return string
	 */
	public static function minutes_to_time( int $minutes ): string {
		$minutes = max( 0, $minutes );

		return sprintf( '%02d:%02d', intdiv( $minutes, 60 ) % 24, $minutes % 60 );
	}

	/**
	 * İki tarih arasındaki tam gün farkı (yerel saatte, saat bileşeni yok sayılır).
	 *
	 * @param string $from Başlangıç (Y-m-d).
	 * @param string $to   Bitiş (Y-m-d).
	 * @return int|null Gün farkı; geçersiz girdide null.
	 */
	public static function days_between( string $from, string $to ): ?int {
		$start = self::create_from_format( $from );
		$end   = self::create_from_format( $to );

		if ( null === $start || null === $end ) {
			return null;
		}

		$diff = $start->diff( $end );

		return (int) $diff->format( '%r%a' );
	}

	/**
	 * Tarihin haftanın kaçıncı günü olduğunu döndürür (0 = Pazar).
	 *
	 * @param string $date Tarih (Y-m-d).
	 * @return int
	 */
	public static function day_of_week( string $date ): int {
		$obj = self::create_from_format( $date );

		return null === $obj ? 0 : (int) $obj->format( 'w' );
	}

	/**
	 * Verilen yerel saatin bir sonraki oluşumunun UTC zaman damgası.
	 *
	 * WP-Cron UTC zaman damgası beklediği için planlamada kullanılır.
	 *
	 * @param string $time "HH:MM" biçiminde yerel saat.
	 * @return int Unix zaman damgası.
	 */
	public static function next_local_time( string $time ): int {
		$now    = self::now();
		$target = self::create( $now->format( self::DATE_FORMAT ) . ' ' . $time );

		if ( null === $target ) {
			return time() + HOUR_IN_SECONDS;
		}

		if ( $target <= $now ) {
			$target = $target->modify( '+1 day' );
		}

		return $target->getTimestamp();
	}

	/**
	 * Türkçe gün adları (0 = Pazar).
	 *
	 * @return array<int, string>
	 */
	public static function day_names(): array {
		return array(
			0 => __( 'Pazar', 'kuafor-randevu' ),
			1 => __( 'Pazartesi', 'kuafor-randevu' ),
			2 => __( 'Salı', 'kuafor-randevu' ),
			3 => __( 'Çarşamba', 'kuafor-randevu' ),
			4 => __( 'Perşembe', 'kuafor-randevu' ),
			5 => __( 'Cuma', 'kuafor-randevu' ),
			6 => __( 'Cumartesi', 'kuafor-randevu' ),
		);
	}

	/**
	 * Kısa gün adları.
	 *
	 * @return array<int, string>
	 */
	public static function short_day_names(): array {
		return array(
			0 => __( 'Paz', 'kuafor-randevu' ),
			1 => __( 'Pzt', 'kuafor-randevu' ),
			2 => __( 'Sal', 'kuafor-randevu' ),
			3 => __( 'Çar', 'kuafor-randevu' ),
			4 => __( 'Per', 'kuafor-randevu' ),
			5 => __( 'Cum', 'kuafor-randevu' ),
			6 => __( 'Cmt', 'kuafor-randevu' ),
		);
	}

	/**
	 * Türkçe ay adları (1 = Ocak).
	 *
	 * @return array<int, string>
	 */
	public static function month_names(): array {
		return array(
			1  => __( 'Ocak', 'kuafor-randevu' ),
			2  => __( 'Şubat', 'kuafor-randevu' ),
			3  => __( 'Mart', 'kuafor-randevu' ),
			4  => __( 'Nisan', 'kuafor-randevu' ),
			5  => __( 'Mayıs', 'kuafor-randevu' ),
			6  => __( 'Haziran', 'kuafor-randevu' ),
			7  => __( 'Temmuz', 'kuafor-randevu' ),
			8  => __( 'Ağustos', 'kuafor-randevu' ),
			9  => __( 'Eylül', 'kuafor-randevu' ),
			10 => __( 'Ekim', 'kuafor-randevu' ),
			11 => __( 'Kasım', 'kuafor-randevu' ),
			12 => __( 'Aralık', 'kuafor-randevu' ),
		);
	}
}
