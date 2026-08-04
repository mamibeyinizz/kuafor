<?php
/**
 * Randevu denetim izi ve hata kaydı.
 *
 * @package KuaforRandevu\Support
 */

declare( strict_types = 1 );

namespace KuaforRandevu\Support;

use KuaforRandevu\Core\Installer;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * "Bu randevuyu kim, ne zaman, neden değiştirdi?" sorusunun cevabı.
 *
 * Salon işletmelerinde müşteri anlaşmazlıklarının çözümü için
 * vazgeçilmezdir.
 */
final class Logger {

	/**
	 * Randevu üzerinde yapılan bir işlemi kaydeder.
	 *
	 * @param int    $appointment_id Randevu kimliği.
	 * @param string $action         İşlem (created, approved, rejected...).
	 * @param string $from_status    Önceki durum.
	 * @param string $to_status      Yeni durum.
	 * @param string $note           Açıklama.
	 * @return void
	 */
	public static function appointment(
		int $appointment_id,
		string $action,
		string $from_status = '',
		string $to_status = '',
		string $note = ''
	): void {
		global $wpdb;

		$wpdb->insert(
			Installer::table( 'appointment_logs' ),
			array(
				'appointment_id' => $appointment_id,
				'user_id'        => get_current_user_id(),
				'action'         => substr( $action, 0, 32 ),
				'from_status'    => substr( $from_status, 0, 20 ),
				'to_status'      => substr( $to_status, 0, 20 ),
				'note'           => substr( $note, 0, 255 ),
				'ip_address'     => Security::get_ip(),
				'created_at'     => current_time( 'mysql' ),
			),
			array( '%d', '%d', '%s', '%s', '%s', '%s', '%s', '%s' )
		);
	}

	/**
	 * Hata kaydı (yalnızca WP_DEBUG açıkken yazılır).
	 *
	 * @param string               $message Mesaj.
	 * @param array<string, mixed> $context Bağlam.
	 * @return void
	 */
	public static function error( string $message, array $context = array() ): void {
		if ( ! defined( 'WP_DEBUG' ) || ! WP_DEBUG ) {
			return;
		}

		$line = '[Kuaför Randevu] ' . $message;

		if ( ! empty( $context ) ) {
			$line .= ' ' . wp_json_encode( $context );
		}

		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Yalnızca hata ayıklama modunda çalışır.
		error_log( $line );
	}
}
