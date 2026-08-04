<?php
/**
 * Zamanlanmış bakım görevleri.
 *
 * @package KuaforRandevu\Core
 */

declare( strict_types = 1 );

namespace KuaforRandevu\Core;

use KuaforRandevu\Models\Appointment;
use KuaforRandevu\Repositories\AppointmentRepository;
use KuaforRandevu\Support\DateTimeHelper;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Günlük bakım: geçmiş randevuların durumunu düzeltir, eski kayıtları temizler.
 */
final class Cron {

	/** Günlük bakım kancası. */
	public const DAILY_HOOK = 'kfr_daily_maintenance';

	/**
	 * Görevleri zamanlar.
	 *
	 * @return void
	 */
	public static function schedule(): void {
		if ( ! wp_next_scheduled( self::DAILY_HOOK ) ) {
			// Yerel saatle gece 03:15'te çalışacak şekilde planla.
			$timestamp = DateTimeHelper::next_local_time( '03:15' );
			wp_schedule_event( $timestamp, 'daily', self::DAILY_HOOK );
		}
	}

	/**
	 * Görev planlamasını kaldırır.
	 *
	 * @return void
	 */
	public static function unschedule(): void {
		$timestamp = wp_next_scheduled( self::DAILY_HOOK );

		while ( false !== $timestamp ) {
			wp_unschedule_event( $timestamp, self::DAILY_HOOK );
			$timestamp = wp_next_scheduled( self::DAILY_HOOK );
		}
	}

	/**
	 * Kancaları bağlar.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( self::DAILY_HOOK, array( $this, 'run_daily' ) );
	}

	/**
	 * Günlük bakımı çalıştırır.
	 *
	 * @return void
	 */
	public function run_daily(): void {
		$repo = new AppointmentRepository();

		/*
		 * Geçmişte kalan onaylı randevular otomatik "tamamlandı" olur.
		 * Böylece ciro raporları elle müdahale olmadan doğru kalır.
		 */
		$repo->auto_complete_past();

		/*
		 * Geçmişte kalan ve hiç onaylanmamış randevular süresi dolmuş
		 * sayılır; slot kilidi bırakılır ki takvimde hayalet kayıt kalmasın.
		 */
		$repo->expire_stale_pending();

		// 12 aydan eski okunmuş bildirimleri temizle.
		$repo->purge_old_notifications( 365 );

		/**
		 * Günlük bakım sonrası tetiklenir. Ek temizlik görevleri buraya bağlanır.
		 */
		do_action( self::DAILY_HOOK . '_completed' );
	}
}
