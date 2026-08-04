<?php
/**
 * Müşteri modeli.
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
 * Salon müşterisi.
 */
class Customer extends AbstractModel {

	/**
	 * Tam sayı alanları.
	 *
	 * @var string[]
	 */
	protected array $int_fields = array(
		'id',
		'branch_id',
		'user_id',
		'total_appointments',
		'completed_appointments',
		'cancelled_appointments',
		'no_show_count',
	);

	/**
	 * Ondalık alanları.
	 *
	 * @var string[]
	 */
	protected array $float_fields = array( 'total_spent' );

	/**
	 * Mantıksal alanlar.
	 *
	 * @var string[]
	 */
	protected array $bool_fields = array( 'is_blocked', 'kvkk_consent', 'marketing_consent' );

	/**
	 * Ad soyad.
	 *
	 * @return string
	 */
	public function full_name(): string {
		return trim( (string) $this->get( 'first_name' ) . ' ' . (string) $this->get( 'last_name' ) );
	}

	/**
	 * Okunabilir telefon.
	 *
	 * @return string
	 */
	public function formatted_phone(): string {
		return Formatter::phone( (string) $this->get( 'phone' ) );
	}

	/**
	 * WhatsApp bağlantısı.
	 *
	 * @return string
	 */
	public function whatsapp_url(): string {
		$number = Formatter::whatsapp_number( (string) $this->get( 'phone' ) );

		return '' === $number ? '' : 'https://wa.me/' . $number;
	}

	/**
	 * Baş harfler.
	 *
	 * @return string
	 */
	public function initials(): string {
		return Formatter::initials(
			(string) $this->get( 'first_name' ),
			(string) $this->get( 'last_name' )
		);
	}

	/**
	 * Frontend'e müşteri verisi ASLA gönderilmez.
	 *
	 * Bu metot bilinçli olarak yalnızca kimliği döndürür; kaza eseri
	 * bir uç noktadan sızmasını engeller.
	 *
	 * @return array<string, mixed>
	 */
	public function to_public_array(): array {
		return array( 'id' => $this->id() );
	}
}
