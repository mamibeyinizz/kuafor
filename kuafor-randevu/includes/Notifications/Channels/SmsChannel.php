<?php
/**
 * SMS bildirim kanalı (hazır iskelet — API anahtarı bekliyor).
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
 * SMS gönderim altyapısı.
 *
 * DURUM: Şartname gereği v1'de SMS entegrasyonu YAPILMAMIŞTIR.
 * Bu sınıf, ileride API anahtarı eklendiğinde çekirdek koda hiç
 * dokunmadan devreye girecek şekilde hazırlanmıştır:
 *
 *   1. Ayarlar > Bildirimler ekranından sağlayıcı ve API anahtarı girilir.
 *   2. is_available() true dönmeye başlar.
 *   3. `kfr_sms_send` filtresine bir gönderim sürücüsü bağlanır
 *      (veya bu sınıftaki send_via_driver() metodu doldurulur).
 *
 * Örnek sürücü bağlama:
 *
 *     add_filter( 'kfr_sms_send', function ( $sent, $phone, $message, $config ) {
 *         $response = wp_remote_post( 'https://api.saglayici.com/sms', [
 *             'body' => [ 'to' => $phone, 'text' => $message, 'key' => $config['api_key'] ],
 *         ] );
 *         return ! is_wp_error( $response );
 *     }, 10, 4 );
 */
final class SmsChannel implements ChannelInterface {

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
		return 'sms';
	}

	/**
	 * Kanal adı.
	 *
	 * @return string
	 */
	public function get_label(): string {
		return __( 'SMS Bildirimi', 'kuafor-randevu' );
	}

	/**
	 * Kanal açıklaması.
	 *
	 * @return string
	 */
	public function get_description(): string {
		return __( 'Müşteriye randevu onay ve hatırlatma SMS\'i gönderir. Kullanmak için SMS sağlayıcınızın API anahtarını giriniz.', 'kuafor-randevu' );
	}

	/**
	 * API anahtarı girilmişse kullanılabilir.
	 *
	 * @return bool
	 */
	public function is_available(): bool {
		$config = $this->get_config();

		return '' !== $config['api_key'] && '' !== $config['driver'];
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
	 * SMS gönderir.
	 *
	 * @param NotificationEvent $event Olay.
	 * @return bool
	 */
	public function send( NotificationEvent $event ): bool {
		$customer = $this->customers->find( (int) $event->get_appointment()->get( 'customer_id' ) );

		if ( null === $customer ) {
			return false;
		}

		$phone = (string) $customer->get( 'phone' );

		if ( '' === $phone ) {
			return false;
		}

		$message = $this->build_message( $event );
		$config  = $this->get_config();

		/**
		 * SMS gönderim sürücüsü.
		 *
		 * Bu filtreye bir sürücü bağlanmadığı sürece SMS gönderilmez.
		 *
		 * @param bool                 $sent    Gönderim sonucu.
		 * @param string               $phone   Alıcı numara (normalleştirilmiş).
		 * @param string               $message Mesaj metni.
		 * @param array<string, mixed> $config  Sağlayıcı yapılandırması.
		 */
		$sent = (bool) apply_filters( 'kfr_sms_send', false, $phone, $message, $config );

		if ( ! $sent ) {
			Logger::error(
				'SMS gönderilemedi: kayıtlı bir sürücü bulunamadı.',
				array( 'driver' => $config['driver'] )
			);
		}

		return $sent;
	}

	/**
	 * SMS metnini üretir.
	 *
	 * @param NotificationEvent $event Olay.
	 * @return string
	 */
	private function build_message( NotificationEvent $event ): string {
		$appointment = $event->get_appointment();

		$templates = array(
			NotificationEvent::APPOINTMENT_APPROVED  => __( '%1$s - Randevunuz onaylandı. %2$s %3$s, %4$s. Takip kodu: %5$s', 'kuafor-randevu' ),
			NotificationEvent::APPOINTMENT_REJECTED  => __( '%1$s - %2$s %3$s tarihli randevu talebiniz onaylanamadı. Lütfen bizimle iletişime geçiniz.', 'kuafor-randevu' ),
			NotificationEvent::APPOINTMENT_CANCELLED => __( '%1$s - %2$s %3$s tarihli randevunuz iptal edilmiştir.', 'kuafor-randevu' ),
			NotificationEvent::APPOINTMENT_REMINDER  => __( '%1$s - Yarın %3$s saatinde %4$s randevunuz bulunmaktadır.', 'kuafor-randevu' ),
		);

		$template = $templates[ $event->get_type() ] ?? '%1$s - Randevu bilgilendirmesi: %2$s %3$s';

		$message = sprintf(
			$template,
			get_bloginfo( 'name' ),
			Formatter::date( (string) $appointment->get( 'appointment_date' ), false ),
			Formatter::time( (string) $appointment->get( 'start_time' ) ),
			(string) $appointment->get( 'service_name' ),
			(string) $appointment->get( 'reference_code' )
		);

		/**
		 * SMS metnini değiştirir.
		 *
		 * @param string            $message Mesaj.
		 * @param NotificationEvent $event   Olay.
		 */
		return (string) apply_filters( 'kfr_sms_message', $message, $event );
	}

	/**
	 * Sağlayıcı yapılandırmasını döndürür.
	 *
	 * @return array{driver: string, api_key: string, sender: string}
	 */
	private function get_config(): array {
		return array(
			'driver'  => (string) $this->settings->get( 'notify.providers.sms.driver', '' ),
			'api_key' => (string) $this->settings->get( 'notify.providers.sms.api_key', '' ),
			'sender'  => (string) $this->settings->get( 'notify.providers.sms.sender', '' ),
		);
	}
}
