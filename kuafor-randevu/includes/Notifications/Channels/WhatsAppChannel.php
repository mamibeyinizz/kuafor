<?php
/**
 * WhatsApp bildirim kanalı (hazır iskelet — API anahtarı bekliyor).
 *
 * @package KuaforRandevu\Notifications\Channels
 */

declare( strict_types = 1 );

namespace KuaforRandevu\Notifications\Channels;

use KuaforRandevu\Notifications\ChannelInterface;
use KuaforRandevu\Notifications\NotificationEvent;
use KuaforRandevu\Repositories\CustomerRepository;
use KuaforRandevu\Services\SettingsService;
use KuaforRandevu\Support\Formatter;
use KuaforRandevu\Support\Logger;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WhatsApp Business API gönderim altyapısı.
 *
 * DURUM: Şartname gereği v1'de WhatsApp entegrasyonu YAPILMAMIŞTIR.
 * SmsChannel ile aynı desende hazırlanmıştır: ayarlardan API anahtarı
 * ve telefon numarası kimliği girildiğinde kanal otomatik aktifleşir,
 * gönderim `kfr_whatsapp_send` filtresine bağlanan sürücü tarafından
 * gerçekleştirilir.
 */
final class WhatsAppChannel implements ChannelInterface {

	/**
	 * Ayar servisi.
	 *
	 * @var SettingsService
	 */
	private SettingsService $settings;

	/**
	 * Müşteri deposu.
	 *
	 * @var CustomerRepository
	 */
	private CustomerRepository $customers;

	/**
	 * Kurucu.
	 *
	 * @param SettingsService         $settings  Ayarlar.
	 * @param CustomerRepository|null $customers Müşteri deposu.
	 */
	public function __construct( SettingsService $settings, ?CustomerRepository $customers = null ) {
		$this->settings  = $settings;
		$this->customers = $customers ?? new CustomerRepository();
	}

	/**
	 * Kanal kimliği.
	 *
	 * @return string
	 */
	public function get_id(): string {
		return 'whatsapp';
	}

	/**
	 * Kanal adı.
	 *
	 * @return string
	 */
	public function get_label(): string {
		return __( 'WhatsApp Bildirimi', 'kuafor-randevu' );
	}

	/**
	 * Kanal açıklaması.
	 *
	 * @return string
	 */
	public function get_description(): string {
		return __( 'Randevu bilgilendirmelerini WhatsApp Business API üzerinden gönderir. Kullanmak için API anahtarı ve telefon numarası kimliği gereklidir.', 'kuafor-randevu' );
	}

	/**
	 * Yapılandırma tamsa kullanılabilir.
	 *
	 * @return bool
	 */
	public function is_available(): bool {
		$config = $this->get_config();

		return '' !== $config['api_key'] && '' !== $config['phone_id'];
	}

	/**
	 * Desteklenen olaylar.
	 *
	 * @param string $event_type Olay tipi.
	 * @return bool
	 */
	public function supports( string $event_type ): bool {
		return in_array(
			$event_type,
			array(
				NotificationEvent::APPOINTMENT_APPROVED,
				NotificationEvent::APPOINTMENT_REJECTED,
				NotificationEvent::APPOINTMENT_CANCELLED,
				NotificationEvent::APPOINTMENT_REMINDER,
			),
			true
		);
	}

	/**
	 * Mesajı gönderir.
	 *
	 * @param NotificationEvent $event Olay.
	 * @return bool
	 */
	public function send( NotificationEvent $event ): bool {
		$customer = $this->customers->find( (int) $event->get_appointment()->get( 'customer_id' ) );

		if ( null === $customer ) {
			return false;
		}

		$phone = Formatter::whatsapp_number( (string) $customer->get( 'phone' ) );

		if ( '' === $phone ) {
			return false;
		}

		$appointment = $event->get_appointment();

		$message = sprintf(
			/* translators: 1: salon adı, 2: tarih, 3: saat, 4: hizmet */
			__( "*%1\$s*\n\nRandevu bilgileriniz:\n📅 %2\$s\n🕐 %3\$s\n💇 %4\$s", 'kuafor-randevu' ),
			get_bloginfo( 'name' ),
			Formatter::date( (string) $appointment->get( 'appointment_date' ) ),
			Formatter::time( (string) $appointment->get( 'start_time' ) ),
			(string) $appointment->get( 'service_name' )
		);

		/**
		 * WhatsApp mesaj metnini değiştirir.
		 *
		 * @param string            $message Mesaj.
		 * @param NotificationEvent $event   Olay.
		 */
		$message = (string) apply_filters( 'kfr_whatsapp_message', $message, $event );

		$config = $this->get_config();

		/**
		 * WhatsApp gönderim sürücüsü.
		 *
		 * @param bool                 $sent    Gönderim sonucu.
		 * @param string               $phone   Uluslararası biçimde numara.
		 * @param string               $message Mesaj.
		 * @param array<string, mixed> $config  Sağlayıcı yapılandırması.
		 */
		$sent = (bool) apply_filters( 'kfr_whatsapp_send', false, $phone, $message, $config );

		if ( ! $sent ) {
			Logger::error( 'WhatsApp mesajı gönderilemedi: kayıtlı bir sürücü bulunamadı.' );
		}

		return $sent;
	}

	/**
	 * Sağlayıcı yapılandırması.
	 *
	 * @return array{driver: string, api_key: string, phone_id: string}
	 */
	private function get_config(): array {
		return array(
			'driver'   => (string) $this->settings->get( 'notify.providers.whatsapp.driver', '' ),
			'api_key'  => (string) $this->settings->get( 'notify.providers.whatsapp.api_key', '' ),
			'phone_id' => (string) $this->settings->get( 'notify.providers.whatsapp.phone_id', '' ),
		);
	}
}
