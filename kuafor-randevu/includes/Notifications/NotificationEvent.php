<?php
/**
 * Bildirim olayı (DTO).
 *
 * @package KuaforRandevu\Notifications
 */

declare( strict_types = 1 );

namespace KuaforRandevu\Notifications;

use KuaforRandevu\Models\Appointment;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Kanallar arasında taşınan değişmez (immutable) olay nesnesi.
 *
 * Kanal sınıfları veritabanına dokunmaz; ihtiyaç duydukları her şeyi
 * bu nesneden alır. Bu sayede yeni bir kanal (SMS, WhatsApp, e-posta)
 * eklemek çekirdek kodda hiçbir değişiklik gerektirmez.
 */
final class NotificationEvent {

	/** Yeni randevu oluşturuldu. */
	public const APPOINTMENT_CREATED = 'appointment_created';

	/** Randevu onaylandı. */
	public const APPOINTMENT_APPROVED = 'appointment_approved';

	/** Randevu reddedildi. */
	public const APPOINTMENT_REJECTED = 'appointment_rejected';

	/** Randevu iptal edildi. */
	public const APPOINTMENT_CANCELLED = 'appointment_cancelled';

	/** Randevu tamamlandı. */
	public const APPOINTMENT_COMPLETED = 'appointment_completed';

	/** Müşteri gelmedi. */
	public const APPOINTMENT_NO_SHOW = 'appointment_no_show';

	/** Randevu hatırlatması (ileride cron ile gönderilecek). */
	public const APPOINTMENT_REMINDER = 'appointment_reminder';

	/**
	 * Olay tipi.
	 *
	 * @var string
	 */
	private string $type;

	/**
	 * İlgili randevu.
	 *
	 * @var Appointment
	 */
	private Appointment $appointment;

	/**
	 * Ek veriler.
	 *
	 * @var array<string, mixed>
	 */
	private array $payload;

	/**
	 * Kurucu.
	 *
	 * @param string               $type        Olay tipi.
	 * @param Appointment          $appointment Randevu.
	 * @param array<string, mixed> $payload     Ek veriler.
	 */
	public function __construct( string $type, Appointment $appointment, array $payload = array() ) {
		$this->type        = $type;
		$this->appointment = $appointment;
		$this->payload     = $payload;
	}

	/**
	 * Olay tipi.
	 *
	 * @return string
	 */
	public function get_type(): string {
		return $this->type;
	}

	/**
	 * İlgili randevu.
	 *
	 * @return Appointment
	 */
	public function get_appointment(): Appointment {
		return $this->appointment;
	}

	/**
	 * Ek veri okur.
	 *
	 * @param string $key     Anahtar.
	 * @param mixed  $default Varsayılan.
	 * @return mixed
	 */
	public function get( string $key, $default = null ) {
		return $this->payload[ $key ] ?? $default;
	}

	/**
	 * Tüm ek veriler.
	 *
	 * @return array<string, mixed>
	 */
	public function get_payload(): array {
		return $this->payload;
	}

	/**
	 * Tüm olay tipleri ve okunabilir etiketleri.
	 *
	 * @return array<string, string>
	 */
	public static function all_types(): array {
		return array(
			self::APPOINTMENT_CREATED   => __( 'Yeni randevu oluşturuldu', 'kuafor-randevu' ),
			self::APPOINTMENT_APPROVED  => __( 'Randevu onaylandı', 'kuafor-randevu' ),
			self::APPOINTMENT_REJECTED  => __( 'Randevu reddedildi', 'kuafor-randevu' ),
			self::APPOINTMENT_CANCELLED => __( 'Randevu iptal edildi', 'kuafor-randevu' ),
			self::APPOINTMENT_COMPLETED => __( 'Randevu tamamlandı', 'kuafor-randevu' ),
			self::APPOINTMENT_NO_SHOW   => __( 'Müşteri gelmedi', 'kuafor-randevu' ),
			self::APPOINTMENT_REMINDER  => __( 'Randevu hatırlatması', 'kuafor-randevu' ),
		);
	}
}
