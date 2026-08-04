<?php
/**
 * Bildirim yöneticisi (olay dağıtıcısı).
 *
 * @package KuaforRandevu\Notifications
 */

declare( strict_types = 1 );

namespace KuaforRandevu\Notifications;

use KuaforRandevu\Notifications\Channels\AdminPanelChannel;
use KuaforRandevu\Notifications\Channels\EmailChannel;
use KuaforRandevu\Notifications\Channels\SmsChannel;
use KuaforRandevu\Notifications\Channels\WhatsAppChannel;
use KuaforRandevu\Services\SettingsService;
use KuaforRandevu\Support\Logger;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Kayıtlı kanallara olay dağıtır (Observer deseni).
 *
 * Bir kanalın hata vermesi diğerlerini etkilemez; randevu akışı
 * bildirim hatası yüzünden hiçbir zaman kesilmez.
 */
final class NotificationManager {

	/**
	 * Kayıtlı kanallar.
	 *
	 * @var array<string, ChannelInterface>
	 */
	private array $channels = array();

	/**
	 * Ayar servisi.
	 *
	 * @var SettingsService
	 */
	private SettingsService $settings;

	/**
	 * Kanalların yüklenip yüklenmediği.
	 *
	 * @var bool
	 */
	private bool $booted = false;

	/**
	 * Kurucu.
	 *
	 * @param SettingsService $settings Ayarlar.
	 */
	public function __construct( SettingsService $settings ) {
		$this->settings = $settings;
	}

	/**
	 * Yerleşik kanalları kaydeder.
	 *
	 * @return void
	 */
	public function boot(): void {
		if ( $this->booted ) {
			return;
		}

		$this->booted = true;

		// Aktif kanal: panel bildirimi.
		$this->register( new AdminPanelChannel() );

		/*
		 * Hazır ama pasif kanallar. Ayarlarda API anahtarı girildiğinde
		 * is_available() true dönerek otomatik devreye girerler; çekirdek
		 * kodda hiçbir değişiklik gerekmez.
		 */
		$this->register( new EmailChannel( $this->settings ) );
		$this->register( new SmsChannel( $this->settings ) );
		$this->register( new WhatsAppChannel( $this->settings ) );

		/**
		 * Üçüncü taraf kanalların kaydı için genişleme noktası.
		 *
		 * @param NotificationManager $manager Yönetici.
		 */
		do_action( 'kfr_register_notification_channels', $this );
	}

	/**
	 * Kanal kaydeder.
	 *
	 * @param ChannelInterface $channel Kanal.
	 * @return void
	 */
	public function register( ChannelInterface $channel ): void {
		$this->channels[ $channel->get_id() ] = $channel;
	}

	/**
	 * Kanalı kaldırır.
	 *
	 * @param string $id Kanal kimliği.
	 * @return void
	 */
	public function unregister( string $id ): void {
		unset( $this->channels[ $id ] );
	}

	/**
	 * Kayıtlı tüm kanalları döndürür.
	 *
	 * @return array<string, ChannelInterface>
	 */
	public function get_channels(): array {
		$this->boot();

		/**
		 * Kanal listesini değiştirir.
		 *
		 * @param array<string, ChannelInterface> $channels Kanallar.
		 */
		return apply_filters( 'kfr_notification_channels', $this->channels );
	}

	/**
	 * Kanalın ayarlarda etkin olup olmadığını bildirir.
	 *
	 * @param string $channel_id Kanal kimliği.
	 * @return bool
	 */
	public function is_enabled( string $channel_id ): bool {
		return $this->settings->get_bool( 'notify.' . $channel_id, 'admin_panel' === $channel_id );
	}

	/**
	 * Olayı tüm uygun kanallara dağıtır.
	 *
	 * @param NotificationEvent $event Olay.
	 * @return array<string, bool> Kanal kimliği => başarı durumu.
	 */
	public function dispatch( NotificationEvent $event ): array {
		$results = array();

		foreach ( $this->get_channels() as $id => $channel ) {
			if ( ! $this->is_enabled( $id ) ) {
				continue;
			}

			if ( ! $channel->is_available() || ! $channel->supports( $event->get_type() ) ) {
				continue;
			}

			/*
			 * Bir kanalın patlaması randevu işlemini bozmamalı: her
			 * gönderim ayrı ayrı yakalanır ve yalnızca loglanır.
			 */
			try {
				$results[ $id ] = $channel->send( $event );
			} catch ( \Throwable $e ) {
				$results[ $id ] = false;

				Logger::error(
					'Bildirim kanalı hata verdi: ' . $id,
					array(
						'event' => $event->get_type(),
						'error' => $e->getMessage(),
					)
				);
			}
		}

		/**
		 * Bildirim dağıtımı tamamlandığında tetiklenir.
		 *
		 * @param NotificationEvent   $event   Olay.
		 * @param array<string, bool> $results Sonuçlar.
		 */
		do_action( 'kfr_notification_dispatched', $event, $results );

		return $results;
	}
}
