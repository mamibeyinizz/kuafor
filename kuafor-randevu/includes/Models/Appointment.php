<?php
/**
 * Randevu modeli.
 *
 * @package KuaforRandevu\Models
 */

declare( strict_types = 1 );

namespace KuaforRandevu\Models;

use KuaforRandevu\Support\Formatter;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Randevu kaydı ve durum makinesi sabitleri.
 */
class Appointment extends AbstractModel {

	/** Admin onayı bekliyor — slot rezerve edilmiş sayılır. */
	public const STATUS_PENDING = 'pending';

	/** Onaylandı. */
	public const STATUS_CONFIRMED = 'confirmed';

	/** Hizmet verildi. */
	public const STATUS_COMPLETED = 'completed';

	/** İptal edildi — slot serbest bırakılır. */
	public const STATUS_CANCELLED = 'cancelled';

	/** Admin reddetti — slot serbest bırakılır. */
	public const STATUS_REJECTED = 'rejected';

	/** Müşteri gelmedi. */
	public const STATUS_NO_SHOW = 'no_show';

	/**
	 * Slotu meşgul eden durumlar.
	 *
	 * Beklemede olan randevular da saati kilitler: müşteri randevu
	 * oluşturduğu anda saat rezerve edilir, başka kimse seçemez.
	 *
	 * @var string[]
	 */
	public const BLOCKING_STATUSES = array(
		self::STATUS_PENDING,
		self::STATUS_CONFIRMED,
		self::STATUS_COMPLETED,
		self::STATUS_NO_SHOW,
	);

	/**
	 * Slotu serbest bırakan durumlar.
	 *
	 * @var string[]
	 */
	public const RELEASING_STATUSES = array(
		self::STATUS_CANCELLED,
		self::STATUS_REJECTED,
	);

	/**
	 * Tam sayı alanları.
	 *
	 * @var string[]
	 */
	protected array $int_fields = array(
		'id',
		'branch_id',
		'customer_id',
		'staff_id',
		'service_id',
		'category_id',
		'duration',
		'created_by',
		'approved_by',
		'cancelled_by',
	);

	/**
	 * Ondalık alanları.
	 *
	 * @var string[]
	 */
	protected array $float_fields = array( 'price' );

	/**
	 * Mantıksal alanlar.
	 *
	 * @var string[]
	 */
	protected array $bool_fields = array( 'kvkk_consent' );

	/**
	 * Geçerli tüm durumlar.
	 *
	 * @return string[]
	 */
	public static function statuses(): array {
		return array(
			self::STATUS_PENDING,
			self::STATUS_CONFIRMED,
			self::STATUS_COMPLETED,
			self::STATUS_CANCELLED,
			self::STATUS_REJECTED,
			self::STATUS_NO_SHOW,
		);
	}

	/**
	 * Durum geçişinin izinli olup olmadığını bildirir.
	 *
	 * Durum makinesi: tamamlanmış/iptal edilmiş randevu tekrar
	 * beklemeye alınamaz.
	 *
	 * @param string $from Mevcut durum.
	 * @param string $to   Hedef durum.
	 * @return bool
	 */
	public static function can_transition( string $from, string $to ): bool {
		$map = array(
			self::STATUS_PENDING   => array( self::STATUS_CONFIRMED, self::STATUS_REJECTED, self::STATUS_CANCELLED ),
			self::STATUS_CONFIRMED => array( self::STATUS_COMPLETED, self::STATUS_CANCELLED, self::STATUS_NO_SHOW ),
			self::STATUS_COMPLETED => array(),
			self::STATUS_CANCELLED => array(),
			self::STATUS_REJECTED  => array(),
			self::STATUS_NO_SHOW   => array( self::STATUS_COMPLETED ),
		);

		/**
		 * Durum geçiş haritasını değiştirir.
		 *
		 * @param array<string, string[]> $map Geçiş haritası.
		 */
		$map = apply_filters( 'kfr_status_transitions', $map );

		return in_array( $to, $map[ $from ] ?? array(), true );
	}

	/**
	 * Randevu slotu kilitliyor mu?
	 *
	 * @return bool
	 */
	public function blocks_slot(): bool {
		return in_array( (string) $this->get( 'status' ), self::BLOCKING_STATUSES, true );
	}

	/**
	 * Durum etiketi.
	 *
	 * @return string
	 */
	public function status_label(): string {
		return Formatter::status_label( (string) $this->get( 'status' ) );
	}

	/**
	 * Biçimlenmiş fiyat.
	 *
	 * @return string
	 */
	public function formatted_price(): string {
		return Formatter::price( (float) $this->get( 'price', 0 ) );
	}

	/**
	 * Biçimlenmiş süre.
	 *
	 * @return string
	 */
	public function formatted_duration(): string {
		return Formatter::duration( (int) $this->get( 'duration', 0 ) );
	}

	/**
	 * "12 Ağustos 2026, Çarşamba · 14:30" biçiminde etiket.
	 *
	 * @return string
	 */
	public function formatted_datetime(): string {
		return Formatter::date( (string) $this->get( 'appointment_date' ) )
			. ' · ' . Formatter::time( (string) $this->get( 'start_time' ) );
	}

	/**
	 * Randevu geçmişte mi kaldı?
	 *
	 * @return bool
	 */
	public function is_past(): bool {
		$end = (string) $this->get( 'end_datetime' );

		return '' !== $end && $end < current_time( 'mysql' );
	}
}
