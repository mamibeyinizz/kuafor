<?php
/**
 * Şube modeli.
 *
 * @package KuaforRandevu\Models
 */

declare( strict_types = 1 );

namespace KuaforRandevu\Models;

use KuaforRandevu\Core\Installer;
use KuaforRandevu\Support\Formatter;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Salon / şube bilgileri.
 *
 * Tek şubeli kurulumda id=1 kullanılır; çok şubeli sürüme geçiş
 * yalnızca yeni satır eklemekle mümkündür.
 */
class Branch extends AbstractModel {

	/**
	 * Tam sayı alanları.
	 *
	 * @var string[]
	 */
	protected array $int_fields = array( 'id', 'logo_id' );

	/**
	 * Mantıksal alanlar.
	 *
	 * @var string[]
	 */
	protected array $bool_fields = array( 'is_active' );

	/**
	 * Haftalık çalışma saatlerini çözümlenmiş dizi olarak döndürür.
	 *
	 * @return array<int, array<string, mixed>> 0 (Pazar) - 6 (Cumartesi).
	 */
	public function business_hours(): array {
		$raw = $this->get( 'business_hours' );

		if ( is_array( $raw ) ) {
			return $raw;
		}

		$decoded = json_decode( (string) $raw, true );

		if ( ! is_array( $decoded ) || empty( $decoded ) ) {
			return Installer::default_business_hours();
		}

		// Anahtarları tam sayıya normalleştir (JSON string anahtar üretir).
		$hours = array();
		foreach ( $decoded as $day => $config ) {
			$hours[ (int) $day ] = $config;
		}

		return $hours;
	}

	/**
	 * Belirli bir günün çalışma saatlerini döndürür.
	 *
	 * @param int $day_of_week 0 = Pazar.
	 * @return array<string, mixed>
	 */
	public function hours_for_day( int $day_of_week ): array {
		$hours = $this->business_hours();

		return $hours[ $day_of_week ] ?? array(
			'closed' => true,
			'open'   => '',
			'close'  => '',
		);
	}

	/**
	 * Logo URL'si.
	 *
	 * @param string $size Görsel boyutu.
	 * @return string
	 */
	public function logo_url( string $size = 'medium' ): string {
		$id = (int) $this->get( 'logo_id', 0 );

		if ( $id <= 0 ) {
			return '';
		}

		$url = wp_get_attachment_image_url( $id, $size );

		return false === $url ? '' : $url;
	}

	/**
	 * WhatsApp bağlantısı.
	 *
	 * @return string
	 */
	public function whatsapp_url(): string {
		$number = Formatter::whatsapp_number( (string) $this->get( 'whatsapp' ) );

		return '' === $number ? '' : 'https://wa.me/' . $number;
	}

	/**
	 * Frontend için güvenli gösterim.
	 *
	 * @return array<string, mixed>
	 */
	public function to_public_array(): array {
		return array(
			'id'        => $this->id(),
			'name'      => (string) $this->get( 'name' ),
			'phone'     => Formatter::phone( (string) $this->get( 'phone' ) ),
			'whatsapp'  => $this->whatsapp_url(),
			'address'   => (string) $this->get( 'address' ),
			'map_url'   => (string) $this->get( 'map_url' ),
			'logo'      => $this->logo_url(),
			'hours'     => $this->business_hours(),
		);
	}
}
