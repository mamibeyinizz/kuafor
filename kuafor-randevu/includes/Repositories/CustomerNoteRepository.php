<?php
/**
 * Gizli müşteri notu veri erişimi.
 *
 * @package KuaforRandevu\Repositories
 */

declare( strict_types = 1 );

namespace KuaforRandevu\Repositories;

use KuaforRandevu\Models\CustomerNote;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Yalnızca yetkili yönetim kullanıcılarının erişebildiği notlar.
 *
 * Bu repository hiçbir frontend/nopriv AJAX uç noktasından
 * çağrılmamalıdır; erişim denetimi AdminAjaxController tarafında
 * `kfr_view_customer_notes` yetkisiyle yapılır.
 */
class CustomerNoteRepository extends AbstractRepository {

	/**
	 * Tablo son eki.
	 *
	 * @var string
	 */
	protected string $table_suffix = 'customer_notes';

	/**
	 * Model sınıfı.
	 *
	 * @var class-string<\KuaforRandevu\Models\AbstractModel>
	 */
	protected string $model = CustomerNote::class;

	/**
	 * Sıralanabilir sütunlar.
	 *
	 * @var string[]
	 */
	protected array $sortable = array( 'id', 'created_at', 'is_pinned' );

	/**
	 * Bir müşterinin notlarını döndürür (sabitlenmiş olanlar üstte).
	 *
	 * @param int $customer_id Müşteri kimliği.
	 * @return CustomerNote[]
	 */
	public function get_for_customer( int $customer_id ): array {
		if ( $customer_id <= 0 ) {
			return array();
		}

		$table = $this->table();

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL
		$rows = $this->db->get_results(
			$this->db->prepare(
				"SELECT * FROM {$table}
				WHERE customer_id = %d
				ORDER BY is_pinned DESC, created_at DESC",
				$customer_id
			),
			ARRAY_A
		);
		// phpcs:enable

		/** @var CustomerNote[] $models */
		$models = $this->make_many( is_array( $rows ) ? $rows : array() );

		return $models;
	}

	/**
	 * Not ekler.
	 *
	 * @param int    $customer_id Müşteri kimliği.
	 * @param string $note        Not metni.
	 * @param string $type        Not tipi.
	 * @param bool   $pinned      Sabitlensin mi?
	 * @return int Eklenen not kimliği.
	 */
	public function add( int $customer_id, string $note, string $type = 'general', bool $pinned = false ): int {
		if ( $customer_id <= 0 || '' === trim( $note ) ) {
			return 0;
		}

		return $this->insert(
			array(
				'customer_id' => $customer_id,
				'author_id'   => get_current_user_id(),
				'note'        => $note,
				'type'        => $type,
				'is_pinned'   => $pinned ? 1 : 0,
			)
		);
	}

	/**
	 * Müşteri başına not sayısı.
	 *
	 * @param int $customer_id Müşteri kimliği.
	 * @return int
	 */
	public function count_for_customer( int $customer_id ): int {
		return $this->count( array( 'customer_id' => $customer_id ) );
	}
}
