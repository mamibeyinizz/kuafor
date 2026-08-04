<?php
/**
 * Kategori veri erişimi.
 *
 * @package KuaforRandevu\Repositories
 */

declare( strict_types = 1 );

namespace KuaforRandevu\Repositories;

use KuaforRandevu\Core\Installer;
use KuaforRandevu\Models\Category;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Hizmet kategorisi sorguları.
 */
class CategoryRepository extends AbstractRepository {

	/**
	 * Tablo son eki.
	 *
	 * @var string
	 */
	protected string $table_suffix = 'categories';

	/**
	 * Model sınıfı.
	 *
	 * @var class-string<\KuaforRandevu\Models\AbstractModel>
	 */
	protected string $model = Category::class;

	/**
	 * Sıralanabilir sütunlar.
	 *
	 * @var string[]
	 */
	protected array $sortable = array( 'id', 'name', 'sort_order', 'created_at' );

	/**
	 * Aktif kategorileri hizmet sayısıyla birlikte döndürür.
	 *
	 * Sihirbazın 1. adımında kullanılır; hizmeti olmayan kategoriler
	 * bilinçli olarak listelenmez (müşteri çıkmaz sokağa girmesin).
	 *
	 * @param int  $branch_id      Şube kimliği.
	 * @param bool $only_with_services Hizmeti olmayanlar gizlensin mi?
	 * @return Category[]
	 */
	public function get_active_with_counts( int $branch_id = 1, bool $only_with_services = true ): array {
		$categories = $this->table();
		$services   = Installer::table( 'services' );

		$having = $only_with_services ? 'HAVING service_count > 0' : '';

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL
		$rows = $this->db->get_results(
			$this->db->prepare(
				"SELECT c.*, COUNT(s.id) AS service_count
				FROM {$categories} c
				LEFT JOIN {$services} s ON s.category_id = c.id AND s.is_active = 1
				WHERE c.branch_id = %d AND c.is_active = 1
				GROUP BY c.id
				{$having}
				ORDER BY c.sort_order ASC, c.name ASC",
				$branch_id
			),
			ARRAY_A
		);
		// phpcs:enable

		/** @var Category[] $models */
		$models = $this->make_many( is_array( $rows ) ? $rows : array() );

		return $models;
	}

	/**
	 * Yönetim paneli için tüm kategoriler (pasifler dahil).
	 *
	 * @param int $branch_id Şube kimliği.
	 * @return array<int, array<string, mixed>>
	 */
	public function get_all_with_counts( int $branch_id = 1 ): array {
		$categories = $this->table();
		$services   = Installer::table( 'services' );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL
		$rows = $this->db->get_results(
			$this->db->prepare(
				"SELECT c.*, COUNT(s.id) AS service_count
				FROM {$categories} c
				LEFT JOIN {$services} s ON s.category_id = c.id
				WHERE c.branch_id = %d
				GROUP BY c.id
				ORDER BY c.sort_order ASC, c.name ASC",
				$branch_id
			),
			ARRAY_A
		);
		// phpcs:enable

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Kategoriyi siler; bağlı hizmetler "kategorisiz" bırakılır.
	 *
	 * Hizmetlerin de silinmesi veri kaybı riski taşıdığı için bilinçli
	 * olarak tercih edilmemiştir.
	 *
	 * @param int $id Kategori kimliği.
	 * @return bool
	 */
	public function delete( int $id ): bool {
		if ( $id <= 0 ) {
			return false;
		}

		$this->db->update(
			Installer::table( 'services' ),
			array( 'category_id' => 0 ),
			array( 'category_id' => $id ),
			array( '%d' ),
			array( '%d' )
		);

		return parent::delete( $id );
	}

	/**
	 * Sıralamayı toplu günceller.
	 *
	 * @param int[] $ordered_ids Sıralı kimlik dizisi.
	 * @return void
	 */
	public function reorder( array $ordered_ids ): void {
		foreach ( array_values( $ordered_ids ) as $index => $id ) {
			$id = (int) $id;

			if ( $id > 0 ) {
				$this->update( $id, array( 'sort_order' => $index ) );
			}
		}
	}
}
