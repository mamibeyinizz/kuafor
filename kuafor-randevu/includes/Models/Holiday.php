<?php
/**
 * Tatil günü modeli.
 *
 * @package KuaforRandevu\Models
 */

declare( strict_types = 1 );

namespace KuaforRandevu\Models;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Salon tatili veya resmi tatil.
 */
class Holiday extends AbstractModel {

	/** Resmi tatil (otomatik üretilir). */
	public const TYPE_OFFICIAL = 'official';

	/** Salonun kendi belirlediği tatil. */
	public const TYPE_CUSTOM = 'custom';

	/**
	 * Tam sayı alanları.
	 *
	 * @var string[]
	 */
	protected array $int_fields = array( 'id', 'branch_id' );

	/**
	 * Mantıksal alanlar.
	 *
	 * @var string[]
	 */
	protected array $bool_fields = array( 'is_recurring' );

	/**
	 * Verilen tarih bu tatil kaydının kapsamında mı?
	 *
	 * @param string $date Y-m-d.
	 * @return bool
	 */
	public function covers( string $date ): bool {
		$start = (string) $this->get( 'date' );
		$end   = (string) $this->get( 'end_date' );
		$end   = ( '' === $end || '0000-00-00' === $end ) ? $start : $end;

		if ( $this->get( 'is_recurring' ) ) {
			// Yıl bileşenini yok sayarak ay-gün karşılaştır.
			return substr( $date, 5 ) >= substr( $start, 5 ) && substr( $date, 5 ) <= substr( $end, 5 );
		}

		return $date >= $start && $date <= $end;
	}
}
