<?php
/**
 * Personel modeli.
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
 * Salon personeli.
 */
class Staff extends AbstractModel {

	/**
	 * Tam sayı alanları.
	 *
	 * @var string[]
	 */
	protected array $int_fields = array( 'id', 'branch_id', 'user_id', 'photo_id', 'sort_order' );

	/**
	 * Mantıksal alanlar.
	 *
	 * @var string[]
	 */
	protected array $bool_fields = array( 'is_active' );

	/**
	 * Ad soyad.
	 *
	 * @return string
	 */
	public function full_name(): string {
		return trim( (string) $this->get( 'first_name' ) . ' ' . (string) $this->get( 'last_name' ) );
	}

	/**
	 * Fotoğraf URL'si.
	 *
	 * @param string $size Görsel boyutu.
	 * @return string
	 */
	public function photo_url( string $size = 'thumbnail' ): string {
		$id = (int) $this->get( 'photo_id', 0 );

		if ( $id <= 0 ) {
			return '';
		}

		$url = wp_get_attachment_image_url( $id, $size );

		return false === $url ? '' : $url;
	}

	/**
	 * Baş harfler (fotoğraf yoksa avatar yerine kullanılır).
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
	 * Frontend için güvenli gösterim.
	 *
	 * Telefon ve e-posta bilinçli olarak dışarı verilmez.
	 *
	 * @return array<string, mixed>
	 */
	public function to_public_array(): array {
		return array(
			'id'        => $this->id(),
			'name'      => $this->full_name(),
			'title'     => (string) $this->get( 'title' ),
			'specialty' => (string) $this->get( 'specialty' ),
			'bio'       => (string) $this->get( 'bio' ),
			'photo'     => $this->photo_url( 'medium' ),
			'initials'  => $this->initials(),
			'color'     => (string) $this->get( 'color' ),
		);
	}
}
