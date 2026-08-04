<?php
/**
 * Hizmet kategorisi modeli.
 *
 * @package KuaforRandevu\Models
 */

declare( strict_types = 1 );

namespace KuaforRandevu\Models;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Hizmet kategorisi (Saç, Tırnak, Cilt Bakımı, Makyaj...).
 */
class Category extends AbstractModel {

	/**
	 * Tam sayı alanları.
	 *
	 * @var string[]
	 */
	protected array $int_fields = array( 'id', 'branch_id', 'image_id', 'sort_order', 'service_count' );

	/**
	 * Mantıksal alanlar.
	 *
	 * @var string[]
	 */
	protected array $bool_fields = array( 'is_active' );

	/**
	 * Görsel URL'si.
	 *
	 * @param string $size Görsel boyutu.
	 * @return string
	 */
	public function image_url( string $size = 'medium' ): string {
		$id = (int) $this->get( 'image_id', 0 );

		if ( $id <= 0 ) {
			return '';
		}

		$url = wp_get_attachment_image_url( $id, $size );

		return false === $url ? '' : $url;
	}

	/**
	 * Frontend için güvenli gösterim.
	 *
	 * @return array<string, mixed>
	 */
	public function to_public_array(): array {
		return array(
			'id'            => $this->id(),
			'name'          => (string) $this->get( 'name' ),
			'description'   => (string) $this->get( 'description' ),
			'image'         => $this->image_url(),
			'color'         => (string) $this->get( 'color', '#c2185b' ),
			'service_count' => (int) $this->get( 'service_count', 0 ),
		);
	}
}
