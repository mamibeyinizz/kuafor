<?php
/**
 * Yönetim paneli bildirim kanalı.
 *
 * @package KuaforRandevu\Notifications\Channels
 */

declare( strict_types = 1 );

namespace KuaforRandevu\Notifications\Channels;

use KuaforRandevu\Notifications\ChannelInterface;
use KuaforRandevu\Notifications\NotificationEvent;
use KuaforRandevu\Repositories\NotificationRepository;
use KuaforRandevu\Support\Formatter;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Bildirimleri veritabanına yazar; panelde rozet ve liste olarak gösterilir.
 *
 * Şu an için tek AKTİF kanaldır. SMS/WhatsApp/E-posta entegrasyonu
 * yapılmadığı için yeni randevular yalnızca panel üzerinden duyurulur.
 */
final class AdminPanelChannel implements ChannelInterface {

	/**
	 * Bildirim deposu.
	 *
	 * @var NotificationRepository
	 */
	private NotificationRepository $repository;

	/**
	 * Kurucu.
	 *
	 * @param NotificationRepository|null $repository Bildirim deposu.
	 */
	public function __construct( ?NotificationRepository $repository = null ) {
		$this->repository = $repository ?? new NotificationRepository();
	}

	/**
	 * Kanal kimliği.
	 *
	 * @return string
	 */
	public function get_id(): string {
		return 'admin_panel';
	}

	/**
	 * Kanal adı.
	 *
	 * @return string
	 */
	public function get_label(): string {
		return __( 'Panel Bildirimi', 'kuafor-randevu' );
	}

	/**
	 * Kanal açıklaması.
	 *
	 * @return string
	 */
	public function get_description(): string {
		return __( 'Yeni randevular yönetim panelinde bildirim olarak gösterilir. Ek bir yapılandırma gerektirmez.', 'kuafor-randevu' );
	}

	/**
	 * Her zaman kullanılabilir.
	 *
	 * @return bool
	 */
	public function is_available(): bool {
		return true;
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
				NotificationEvent::APPOINTMENT_CANCELLED,
				NotificationEvent::APPOINTMENT_NO_SHOW,
			),
			true
		);
	}

	/**
	 * Bildirimi kaydeder.
	 *
	 * @param NotificationEvent $event Olay.
	 * @return bool
	 */
	public function send( NotificationEvent $event ): bool {
		$appointment = $event->get_appointment();

		$titles = array(
			NotificationEvent::APPOINTMENT_CREATED   => __( 'Yeni randevu talebi', 'kuafor-randevu' ),
			NotificationEvent::APPOINTMENT_CANCELLED => __( 'Randevu iptal edildi', 'kuafor-randevu' ),
			NotificationEvent::APPOINTMENT_NO_SHOW   => __( 'Müşteri randevuya gelmedi', 'kuafor-randevu' ),
		);

		$message = sprintf(
			/* translators: 1: hizmet adı, 2: personel adı, 3: tarih, 4: saat */
			__( '%1$s · %2$s · %3$s %4$s', 'kuafor-randevu' ),
			(string) $appointment->get( 'service_name' ),
			(string) $appointment->get( 'staff_name' ),
			Formatter::date( (string) $appointment->get( 'appointment_date' ), false ),
			Formatter::time( (string) $appointment->get( 'start_time' ) )
		);

		$id = $this->repository->insert(
			array(
				'type'           => $event->get_type(),
				'title'          => $titles[ $event->get_type() ] ?? __( 'Randevu bildirimi', 'kuafor-randevu' ),
				'message'        => $message,
				'appointment_id' => $appointment->id(),
				'customer_id'    => (int) $appointment->get( 'customer_id' ),
				'is_read'        => 0,
			)
		);

		return $id > 0;
	}
}
