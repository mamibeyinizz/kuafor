<?php
/**
 * Hizmet modeli.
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
 * Salon hizmeti (saç kesimi, manikür, cilt bakımı...).
 */
class Service extends AbstractModel {

	/**
	 * Tam sayı alanları.
	 *
	 * @var string[]
	 */
	protected array $int_fields = array(
		'id',
		'branch_id',
		'category_id',
		'duration',
		'buffer_before',
		'buffer_after',
		'image_id',
		'capacity',
		'sort_order',
	);

	/**
	 * Ondalık alanları.
	 *
	 * @var string[]
	 */
	protected array $float_fields = array( 'price', 'sale_price' );

	/**
	 * Mantıksal alanlar.
	 *
	 * @var string[]
	 */
	protected array $bool_fields = array( 'is_active' );

	/**
	 * Geçerli satış fiyatı (indirim varsa indirimli fiyat).
	 *
	 * @return float
	 */
	public function effective_price(): float {
		$sale = $this->get( 'sale_price' );

		if ( null !== $sale && (float) $sale > 0 && (float) $sale < (float) $this->get( 'price', 0 ) ) {
			return (float) $sale;
		}

		return (float) $this->get( 'price', 0 );
	}

	/**
	 * İndirimli mi?
	 *
	 * @return bool
	 */
	public function is_on_sale(): bool {
		return $this->effective_price() < (float) $this->get( 'price', 0 );
	}

	/**
	 * Takvimde kapladığı toplam süre (tamponlar dahil).
	 *
	 * Boya/temizlik arası hazırlık payı olmadan gerçek salonlarda
	 * program tutmaz; bu yüzden çakışma hesabı bu değerle yapılır.
	 *
	 * @return int Dakika.
	 */
	public function total_blocked_duration(): int {
		return (int) $this->get( 'duration', 0 )
			+ (int) $this->get( 'buffer_before', 0 )
			+ (int) $this->get( 'buffer_after', 0 );
	}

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
			'id'          => $this->id(),
			'category_id' => (int) $this->get( 'category_id' ),
			'name'        => (string) $this->get( 'name' ),
			'description' => (string) $this->get( 'description' ),
			'duration'    => (int) $this->get( 'duration' ),
			'price'       => $this->effective_price(),
			'base_price'  => (float) $this->get( 'price', 0 ),
			'on_sale'     => $this->is_on_sale(),
			'image'       => $this->image_url(),
			'color'       => (string) $this->get( 'color' ),
			'duration_label' => Formatter::duration( (int) $this->get( 'duration' ) ),
			'price_label'    => Formatter::price( $this->effective_price() ),
		);
	}
}
