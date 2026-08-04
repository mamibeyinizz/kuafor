<?php
/**
 * Sürümlü veritabanı göçleri.
 *
 * @package KuaforRandevu\Core
 */

declare( strict_types = 1 );

namespace KuaforRandevu\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Eklenti güncellendiğinde şemayı veri kaybı olmadan ilerletir.
 *
 * Her göç `migrations` dizisine sürüm anahtarıyla eklenir; yalnızca
 * kayıtlı sürümden yeni olanlar, sırayla bir kez çalışır.
 */
final class Migrator {

	/**
	 * Göç eşleşmesi: hedef sürüm => çalıştırılacak metot adı.
	 *
	 * Örnek: '1.1.0' => 'migrate_110'
	 *
	 * @var array<string, string>
	 */
	private const MIGRATIONS = array();

	/**
	 * Gerekiyorsa göçleri çalıştırır. `admin_init` üzerinde tetiklenir.
	 *
	 * @return void
	 */
	public static function maybe_migrate(): void {
		$installed = (string) get_option( 'kfr_db_version', '0.0.0' );

		if ( version_compare( $installed, KFR_VERSION, '>=' ) ) {
			return;
		}

		// Eşzamanlı iki isteğin aynı göçü çalıştırmasını engelle.
		$lock = 'kfr_migration_lock';
		if ( get_transient( $lock ) ) {
			return;
		}
		set_transient( $lock, 1, 5 * MINUTE_IN_SECONDS );

		/*
		 * dbDelta idempotenttir: eksik sütun/indeksleri ekler, var olanlara
		 * dokunmaz. Bu yüzden her güncellemede önce şema tazelenir.
		 */
		Installer::install();
		Capabilities::install();
		Cron::schedule();

		foreach ( self::MIGRATIONS as $version => $method ) {
			if ( version_compare( $installed, $version, '<' ) && method_exists( self::class, $method ) ) {
				self::{$method}();
			}
		}

		update_option( 'kfr_db_version', KFR_VERSION, false );
		update_option( 'kfr_version', KFR_VERSION, true );
		delete_transient( $lock );

		/**
		 * Göç tamamlandığında tetiklenir.
		 *
		 * @param string $from Önceki sürüm.
		 * @param string $to   Yeni sürüm.
		 */
		do_action( 'kfr_migrated', $installed, KFR_VERSION );
	}
}
