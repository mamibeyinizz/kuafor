<?php
/**
 * E-posta bildirim kanalı (hazır iskelet).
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

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * wp_mail üzerinden bilgilendirme e-postası gönderir.
 *
 * DURUM: Şartname gereği v1'de PASİF. Ayarlardan "E-Posta Bildirimi"
 * açıldığında hiçbir kod değişikliği olmadan devreye girer.
 */
final class EmailChannel implements ChannelInterface {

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
		return 'email';
	}

	/**
	 * Kanal adı.
	 *
	 * @return string
	 */
	public function get_label(): string {
		return __( 'E-Posta Bildirimi', 'kuafor-randevu' );
	}

	/**
	 * Kanal açıklaması.
	 *
	 * @return string
	 */
	public function get_description(): string {
		return __( 'Randevu onay ve bilgilendirme e-postalarını WordPress e-posta sistemi üzerinden gönderir. Ek API anahtarı gerektirmez.', 'kuafor-randevu' );
	}

	/**
	 * Kullanılabilirlik.
	 *
	 * WordPress kurulumunda wp_mail her zaman tanımlıdır; kanalın
	 * gerçekten çalışması yalnızca ayarlardan açılmasına bağlıdır.
	 *
	 * @return bool
	 */
	public function is_available(): bool {
		return function_exists( 'wp_mail' );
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
				NotificationEvent::APPOINTMENT_CREATED,
				NotificationEvent::APPOINTMENT_APPROVED,
				NotificationEvent::APPOINTMENT_REJECTED,
				NotificationEvent::APPOINTMENT_CANCELLED,
				NotificationEvent::APPOINTMENT_REMINDER,
			),
			true
		);
	}

	/**
	 * E-postayı gönderir.
	 *
	 * @param NotificationEvent $event Olay.
	 * @return bool
	 */
	public function send( NotificationEvent $event ): bool {
		$appointment = $event->get_appointment();
		$recipients  = $this->resolve_recipients( $event );

		if ( empty( $recipients ) ) {
			return false;
		}

		$subject = $this->build_subject( $event );
		$body    = $this->build_body( $event );

		$headers = array( 'Content-Type: text/html; charset=UTF-8' );

		/**
		 * E-posta başlıklarını değiştirir.
		 *
		 * @param string[]          $headers Başlıklar.
		 * @param NotificationEvent $event   Olay.
		 */
		$headers = apply_filters( 'kfr_email_headers', $headers, $event );

		$sent = false;

		foreach ( $recipients as $recipient ) {
			$sent = wp_mail( $recipient, $subject, $body, $headers ) || $sent;
		}

		unset( $appointment );

		return $sent;
	}

	/**
	 * Alıcıları belirler.
	 *
	 * Yeni randevu bildirimi yöneticiye, durum bildirimleri müşteriye gider.
	 *
	 * @param NotificationEvent $event Olay.
	 * @return string[]
	 */
	private function resolve_recipients( NotificationEvent $event ): array {
		$recipients = array();

		if ( NotificationEvent::APPOINTMENT_CREATED === $event->get_type() ) {
			$admin_email  = (string) $this->settings->get( 'notify.admin_email', '' );
			$recipients[] = '' !== $admin_email ? $admin_email : (string) get_option( 'admin_email' );
		} else {
			$customer = $this->customers->find( (int) $event->get_appointment()->get( 'customer_id' ) );
			$email    = null === $customer ? '' : (string) $customer->get( 'email' );

			if ( '' !== $email ) {
				$recipients[] = $email;
			}
		}

		/**
		 * Bildirim alıcılarını değiştirir.
		 *
		 * @param string[]          $recipients Alıcılar.
		 * @param NotificationEvent $event      Olay.
		 */
		$recipients = (array) apply_filters( 'kfr_notification_recipients', $recipients, $event );

		return array_values( array_filter( array_map( 'sanitize_email', $recipients ), 'is_email' ) );
	}

	/**
	 * E-posta konusunu üretir.
	 *
	 * @param NotificationEvent $event Olay.
	 * @return string
	 */
	private function build_subject( NotificationEvent $event ): string {
		$salon = get_bloginfo( 'name' );

		$subjects = array(
			NotificationEvent::APPOINTMENT_CREATED   => __( 'Yeni randevu talebi', 'kuafor-randevu' ),
			NotificationEvent::APPOINTMENT_APPROVED  => __( 'Randevunuz onaylandı', 'kuafor-randevu' ),
			NotificationEvent::APPOINTMENT_REJECTED  => __( 'Randevu talebiniz hakkında', 'kuafor-randevu' ),
			NotificationEvent::APPOINTMENT_CANCELLED => __( 'Randevunuz iptal edildi', 'kuafor-randevu' ),
			NotificationEvent::APPOINTMENT_REMINDER  => __( 'Randevu hatırlatması', 'kuafor-randevu' ),
		);

		$subject = $subjects[ $event->get_type() ] ?? __( 'Randevu bildirimi', 'kuafor-randevu' );

		return sprintf( '[%s] %s', $salon, $subject );
	}

	/**
	 * E-posta gövdesini üretir.
	 *
	 * @param NotificationEvent $event Olay.
	 * @return string
	 */
	private function build_body( NotificationEvent $event ): string {
		$appointment = $event->get_appointment();

		$rows = array(
			__( 'Takip Kodu', 'kuafor-randevu' ) => (string) $appointment->get( 'reference_code' ),
			__( 'Hizmet', 'kuafor-randevu' )     => (string) $appointment->get( 'service_name' ),
			__( 'Personel', 'kuafor-randevu' )   => (string) $appointment->get( 'staff_name' ),
			__( 'Tarih', 'kuafor-randevu' )      => Formatter::date( (string) $appointment->get( 'appointment_date' ) ),
			__( 'Saat', 'kuafor-randevu' )       => Formatter::time( (string) $appointment->get( 'start_time' ) ),
			__( 'Süre', 'kuafor-randevu' )       => $appointment->formatted_duration(),
			__( 'Ücret', 'kuafor-randevu' )      => $appointment->formatted_price(),
			__( 'Durum', 'kuafor-randevu' )      => $appointment->status_label(),
		);

		$html = '<div style="font-family:Arial,sans-serif;font-size:15px;color:#1f2937;">';
		$html .= '<h2 style="color:#c2185b;">' . esc_html( get_bloginfo( 'name' ) ) . '</h2>';
		$html .= '<table cellpadding="8" cellspacing="0" style="border-collapse:collapse;">';

		foreach ( $rows as $label => $value ) {
			$html .= '<tr>';
			$html .= '<td style="border-bottom:1px solid #e5e7eb;color:#6b7280;">' . esc_html( (string) $label ) . '</td>';
			$html .= '<td style="border-bottom:1px solid #e5e7eb;font-weight:600;">' . esc_html( $value ) . '</td>';
			$html .= '</tr>';
		}

		$html .= '</table>';

		$reason = (string) $event->get( 'reason', '' );

		if ( '' !== $reason ) {
			$html .= '<p style="margin-top:16px;color:#6b7280;">' . esc_html( $reason ) . '</p>';
		}

		$html .= '</div>';

		/**
		 * E-posta gövdesini değiştirir.
		 *
		 * @param string            $html  Gövde.
		 * @param NotificationEvent $event Olay.
		 */
		return (string) apply_filters( 'kfr_email_body', $html, $event );
	}
}
