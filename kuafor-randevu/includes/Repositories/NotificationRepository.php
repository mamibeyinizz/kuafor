<?php
/**
 * Panel bildirimi veri erişimi.
 *
 * @package KuaforRandevu\Repositories
 */

declare( strict_types = 1 );

namespace KuaforRandevu\Repositories;

use KuaforRandevu\Models\AbstractModel;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Yönetim panelinde gösterilen bildirim kuyruğu.
 */
class NotificationRepository extends AbstractRepository {

	/**
	 * Tablo son eki.
	 *
	 * @var string
	 */
	protected string $table_suffix = 'notifications';

	/**
	 * Model sınıfı.
	 *
	 * @var class-string<AbstractModel>
	 */
	protected string $model = AbstractModel::class;

	/**
	 * Sıralanabilir sütunlar.
	 *
	 * @var string[]
	 */
	protected array $sortable = array( 'id', 'created_at', 'is_read' );

	/**
	 * Okunmamış bildirim sayısı.
	 *
	 * @return int
	 */
	public function count_unread(): int {
		return $this->count( array( 'is_read' => 0 ) );
	}

	/**
	 * Son bildirimler.
	 *
	 * @param int  $limit       Azami kayıt.
	 * @param bool $unread_only Yalnızca okunmamışlar.
	 * @return array<int, array<string, mixed>>
	 */
	public function get_recent( int $limit = 15, bool $unread_only = false ): array {
		$table  = $this->table();
		$where  = $unread_only ? 'WHERE is_read = 0' : '';

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL
		$rows = $this->db->get_results(
			$this->db->prepare(
				"SELECT * FROM {$table} {$where} ORDER BY created_at DESC LIMIT %d",
				$limit
			),
			ARRAY_A
		);
		// phpcs:enable

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Bildirimi okundu olarak işaretler.
	 *
	 * @param int $id Bildirim kimliği (0 = tümü).
	 * @return bool
	 */
	public function mark_read( int $id = 0 ): bool {
		$table = $this->table();
		$now   = current_time( 'mysql' );
		$user  = get_current_user_id();

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL
		if ( $id > 0 ) {
			$result = $this->db->query(
				$this->db->prepare(
					"UPDATE {$table} SET is_read = 1, read_by = %d, read_at = %s WHERE id = %d",
					$user,
					$now,
					$id
				)
			);
		} else {
			$result = $this->db->query(
				$this->db->prepare(
					"UPDATE {$table} SET is_read = 1, read_by = %d, read_at = %s WHERE is_read = 0",
					$user,
					$now
				)
			);
		}
		// phpcs:enable

		return false !== $result;
	}
}
