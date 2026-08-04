<?php
/**
 * Gizli müşteri notu modeli.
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
 * Yalnızca yetkili yönetim kullanıcılarının görebildiği müşteri notu.
 *
 * Örnek kullanım: "Kullandığı boya: 7.34", "Amonyak alerjisi var",
 * "Sürekli geç geliyor", "%15 indirim uygulanıyor".
 */
class CustomerNote extends AbstractModel {

	/**
	 * Tam sayı alanları.
	 *
	 * @var string[]
	 */
	protected array $int_fields = array( 'id', 'customer_id', 'author_id' );

	/**
	 * Mantıksal alanlar.
	 *
	 * @var string[]
	 */
	protected array $bool_fields = array( 'is_pinned' );

	/**
	 * Not tipi etiketi.
	 *
	 * @return string
	 */
	public function type_label(): string {
		$types = Formatter::note_types();
		$type  = (string) $this->get( 'type', 'general' );

		return $types[ $type ] ?? $types['general'];
	}

	/**
	 * Notu yazan kullanıcının görünen adı.
	 *
	 * @return string
	 */
	public function author_name(): string {
		$user = get_userdata( (int) $this->get( 'author_id', 0 ) );

		return $user instanceof \WP_User ? $user->display_name : __( 'Sistem', 'kuafor-randevu' );
	}

	/**
	 * Gizli not asla frontend'e gönderilmez.
	 *
	 * @return array<string, mixed>
	 */
	public function to_public_array(): array {
		return array();
	}
}
