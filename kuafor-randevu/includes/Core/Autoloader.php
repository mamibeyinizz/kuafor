<?php
/**
 * PSR-4 uyumlu dahili otomatik yükleyici.
 *
 * Composer bulunmayan kurulumlarda eklentinin sorunsuz çalışmasını sağlar.
 *
 * @package KuaforRandevu\Core
 */

declare( strict_types = 1 );

namespace KuaforRandevu\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Basit, hızlı ve güvenli PSR-4 sınıf yükleyicisi.
 */
final class Autoloader {

	/**
	 * Kayıtlı ad alanı önekleri: önek => temel dizin.
	 *
	 * @var array<string, string>
	 */
	private static array $prefixes = array();

	/**
	 * SPL yükleyicisinin kayıtlı olup olmadığı.
	 *
	 * @var bool
	 */
	private static bool $registered = false;

	/**
	 * Bir ad alanı önekini bir dizine bağlar.
	 *
	 * @param string $prefix   Ad alanı öneki (örn. "KuaforRandevu\\").
	 * @param string $base_dir Sınıf dosyalarının bulunduğu dizin.
	 * @return void
	 */
	public static function register( string $prefix, string $base_dir ): void {
		self::$prefixes[ rtrim( $prefix, '\\' ) . '\\' ] = rtrim( $base_dir, '/\\' ) . DIRECTORY_SEPARATOR;

		if ( ! self::$registered ) {
			spl_autoload_register( array( __CLASS__, 'load' ) );
			self::$registered = true;
		}
	}

	/**
	 * Sınıfı yükler.
	 *
	 * @param string $class_name Tam nitelikli sınıf adı.
	 * @return void
	 */
	public static function load( string $class_name ): void {
		foreach ( self::$prefixes as $prefix => $base_dir ) {
			if ( 0 !== strpos( $class_name, $prefix ) ) {
				continue;
			}

			$relative = substr( $class_name, strlen( $prefix ) );
			$file     = $base_dir . str_replace( '\\', DIRECTORY_SEPARATOR, $relative ) . '.php';

			/*
			 * realpath + prefix doğrulaması: dizin dışına çıkan (path traversal)
			 * sınıf adlarının dosya yüklemesini engeller.
			 */
			$real = realpath( $file );
			if ( false === $real || 0 !== strpos( $real, realpath( $base_dir ) ) ) {
				continue;
			}

			require_once $real;
			return;
		}
	}
}
