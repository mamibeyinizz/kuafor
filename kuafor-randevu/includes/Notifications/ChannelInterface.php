<?php
/**
 * Bildirim kanalı sözleşmesi.
 *
 * @package KuaforRandevu\Notifications
 */

declare( strict_types = 1 );

namespace KuaforRandevu\Notifications;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Her bildirim kanalının uyması gereken dar arayüz.
 *
 * Yeni bir kanal eklemek için tek yapılması gereken bu arayüzü
 * uygulayan bir sınıf yazıp `kfr_register_notification_channels`
 * kancasına kaydetmektir. Çekirdek kodda hiçbir değişiklik gerekmez
 * (Açık/Kapalı prensibi).
 */
interface ChannelInterface {

	/**
	 * Kanal kimliği (ayarlarda anahtar olarak kullanılır).
	 *
	 * @return string
	 */
	public function get_id(): string;

	/**
	 * Kullanıcıya gösterilecek kanal adı.
	 *
	 * @return string
	 */
	public function get_label(): string;

	/**
	 * Kanalın kısa açıklaması (ayarlar ekranında gösterilir).
	 *
	 * @return string
	 */
	public function get_description(): string;

	/**
	 * Kanal kullanılabilir durumda mı?
	 *
	 * API anahtarı girilmemiş bir SMS kanalı "kullanılamaz" döner;
	 * ayarlar ekranında "yapılandırma gerekli" olarak gösterilir.
	 *
	 * @return bool
	 */
	public function is_available(): bool;

	/**
	 * Kanal bu olay tipini destekliyor mu?
	 *
	 * @param string $event_type Olay tipi.
	 * @return bool
	 */
	public function supports( string $event_type ): bool;

	/**
	 * Bildirimi gönderir.
	 *
	 * @param NotificationEvent $event Olay.
	 * @return bool Başarılıysa true.
	 */
	public function send( NotificationEvent $event ): bool;
}
