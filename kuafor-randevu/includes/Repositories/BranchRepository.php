<?php
/**
 * Şube veri erişimi.
 *
 * @package KuaforRandevu\Repositories
 */

declare( strict_types = 1 );

namespace KuaforRandevu\Repositories;

use KuaforRandevu\Models\Branch;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Salon / şube sorguları.
 */
class BranchRepository extends AbstractRepository {

	/**
	 * Tablo son eki.
	 *
	 * @var string
	 */
	protected string $table_suffix = 'branches';

	/**
	 * Model sınıfı.
	 *
	 * @var class-string<\KuaforRandevu\Models\AbstractModel>
	 */
	protected string $model = Branch::class;

	/**
	 * Sıralanabilir sütunlar.
	 *
	 * @var string[]
	 */
	protected array $sortable = array( 'id', 'name', 'created_at' );

	/**
	 * Varsayılan (ilk aktif) şubeyi döndürür.
	 *
	 * Şube kaydı hiç yoksa boş bir model döndürür; böylece çağıran
	 * kod null kontrolüyle uğraşmak zorunda kalmaz.
	 *
	 * @return Branch
	 */
	public function get_default(): Branch {
		$model = $this->find_by( array( 'is_active' => 1 ) );

		if ( $model instanceof Branch ) {
			return $model;
		}

		return new Branch(
			array(
				'id'   => 1,
				'name' => get_bloginfo( 'name' ),
			)
		);
	}

	/**
	 * Kimliğe göre şube; bulunamazsa varsayılan.
	 *
	 * @param int $id Şube kimliği.
	 * @return Branch
	 */
	public function get_or_default( int $id ): Branch {
		if ( $id > 0 ) {
			$model = $this->find( $id );

			if ( $model instanceof Branch ) {
				return $model;
			}
		}

		return $this->get_default();
	}

	/**
	 * Çalışma saatlerini kaydeder.
	 *
	 * @param int                              $branch_id Şube kimliği.
	 * @param array<int, array<string, mixed>> $hours     Gün => yapılandırma.
	 * @return bool
	 */
	public function save_business_hours( int $branch_id, array $hours ): bool {
		return $this->update( $branch_id, array( 'business_hours' => wp_json_encode( $hours ) ) );
	}
}
