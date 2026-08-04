<?php
/**
 * Repository temel sınıfı.
 *
 * @package KuaforRandevu\Repositories
 */

declare( strict_types = 1 );

namespace KuaforRandevu\Repositories;

use KuaforRandevu\Core\Installer;
use KuaforRandevu\Models\AbstractModel;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Ortak CRUD işlemleri.
 *
 * Kural: bu katmanın dışında hiçbir yerde ham SQL yazılmaz. Tüm
 * kullanıcı kaynaklı değerler $wpdb->prepare() üzerinden geçer; tablo
 * ve sütun adları asla kullanıcıdan gelmez, beyaz listeyle doğrulanır.
 */
abstract class AbstractRepository {

	/**
	 * Tablo son eki (örn. "appointments").
	 *
	 * @var string
	 */
	protected string $table_suffix = '';

	/**
	 * Üretilecek model sınıfı.
	 *
	 * @var class-string<AbstractModel>
	 */
	protected string $model = AbstractModel::class;

	/**
	 * Sıralamaya izin verilen sütunlar (SQL enjeksiyonuna karşı beyaz liste).
	 *
	 * @var string[]
	 */
	protected array $sortable = array( 'id' );

	/**
	 * WordPress veritabanı nesnesi.
	 *
	 * @var \wpdb
	 */
	protected \wpdb $db;

	/**
	 * Kurucu.
	 */
	public function __construct() {
		global $wpdb;

		$this->db = $wpdb;
	}

	/**
	 * Tam tablo adı.
	 *
	 * @return string
	 */
	public function table(): string {
		return Installer::table( $this->table_suffix );
	}

	/**
	 * Satırı modele dönüştürür.
	 *
	 * @param array<string, mixed>|object|null $row Satır.
	 * @return AbstractModel|null
	 */
	protected function make( $row ): ?AbstractModel {
		if ( empty( $row ) ) {
			return null;
		}

		$class = $this->model;

		return new $class( $row );
	}

	/**
	 * Satır dizisini model dizisine dönüştürür.
	 *
	 * @param array<int, array<string, mixed>> $rows Satırlar.
	 * @return AbstractModel[]
	 */
	protected function make_many( array $rows ): array {
		$models = array();

		foreach ( $rows as $row ) {
			$model = $this->make( $row );

			if ( null !== $model ) {
				$models[] = $model;
			}
		}

		return $models;
	}

	/**
	 * Kimliğe göre tek kayıt.
	 *
	 * @param int $id Kimlik.
	 * @return AbstractModel|null
	 */
	public function find( int $id ): ?AbstractModel {
		if ( $id <= 0 ) {
			return null;
		}

		$table = $this->table();

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Tablo adı dahili sabitten üretiliyor, değer prepare ile bağlanıyor.
		$row = $this->db->get_row(
			$this->db->prepare( "SELECT * FROM {$table} WHERE id = %d LIMIT 1", $id ),
			ARRAY_A
		);
		// phpcs:enable

		return $this->make( $row );
	}

	/**
	 * Koşullara göre tek kayıt.
	 *
	 * @param array<string, mixed> $where Sütun => değer.
	 * @return AbstractModel|null
	 */
	public function find_by( array $where ): ?AbstractModel {
		$clause = $this->build_where( $where );

		if ( '' === $clause['sql'] ) {
			return null;
		}

		$table = $this->table();
		$sql   = "SELECT * FROM {$table} WHERE {$clause['sql']} LIMIT 1";

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL
		$row = $this->db->get_row(
			empty( $clause['values'] ) ? $sql : $this->db->prepare( $sql, $clause['values'] ),
			ARRAY_A
		);
		// phpcs:enable

		return $this->make( $row );
	}

	/**
	 * Koşullara göre kayıt listesi.
	 *
	 * @param array<string, mixed> $where    Sütun => değer.
	 * @param string               $order_by Sıralama sütunu (beyaz listede olmalı).
	 * @param string               $order    ASC / DESC.
	 * @param int                  $limit    Azami kayıt (0 = sınırsız).
	 * @return AbstractModel[]
	 */
	public function all( array $where = array(), string $order_by = 'id', string $order = 'ASC', int $limit = 0 ): array {
		$clause = $this->build_where( $where );
		$table  = $this->table();
		$order_by = $this->safe_column( $order_by );
		$order    = $this->safe_order( $order );

		$sql = "SELECT * FROM {$table}";

		if ( '' !== $clause['sql'] ) {
			$sql .= " WHERE {$clause['sql']}";
		}

		$sql .= " ORDER BY {$order_by} {$order}";

		$values = $clause['values'];

		if ( $limit > 0 ) {
			$sql     .= ' LIMIT %d';
			$values[] = $limit;
		}

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL
		$rows = $this->db->get_results(
			empty( $values ) ? $sql : $this->db->prepare( $sql, $values ),
			ARRAY_A
		);
		// phpcs:enable

		return $this->make_many( is_array( $rows ) ? $rows : array() );
	}

	/**
	 * Kayıt sayısı.
	 *
	 * @param array<string, mixed> $where Koşullar.
	 * @return int
	 */
	public function count( array $where = array() ): int {
		$clause = $this->build_where( $where );
		$table  = $this->table();

		$sql = "SELECT COUNT(*) FROM {$table}";

		if ( '' !== $clause['sql'] ) {
			$sql .= " WHERE {$clause['sql']}";
		}

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL
		return (int) $this->db->get_var(
			empty( $clause['values'] ) ? $sql : $this->db->prepare( $sql, $clause['values'] )
		);
		// phpcs:enable
	}

	/**
	 * Yeni kayıt ekler.
	 *
	 * @param array<string, mixed> $data Veri.
	 * @return int Eklenen kimlik; hata durumunda 0.
	 */
	public function insert( array $data ): int {
		$data = $this->with_timestamps( $data, true );

		$result = $this->db->insert( $this->table(), $data );

		return ( false === $result ) ? 0 : (int) $this->db->insert_id;
	}

	/**
	 * Kaydı günceller.
	 *
	 * @param int                  $id   Kimlik.
	 * @param array<string, mixed> $data Veri.
	 * @return bool
	 */
	public function update( int $id, array $data ): bool {
		if ( $id <= 0 || empty( $data ) ) {
			return false;
		}

		$data = $this->with_timestamps( $data, false );

		return false !== $this->db->update( $this->table(), $data, array( 'id' => $id ) );
	}

	/**
	 * Kaydı siler.
	 *
	 * @param int $id Kimlik.
	 * @return bool
	 */
	public function delete( int $id ): bool {
		if ( $id <= 0 ) {
			return false;
		}

		return false !== $this->db->delete( $this->table(), array( 'id' => $id ), array( '%d' ) );
	}

	/**
	 * Koşullara göre toplu siler.
	 *
	 * @param array<string, mixed> $where Koşullar.
	 * @return int Silinen satır sayısı.
	 */
	public function delete_where( array $where ): int {
		if ( empty( $where ) ) {
			return 0;
		}

		$result = $this->db->delete( $this->table(), $where );

		return false === $result ? 0 : (int) $result;
	}

	/**
	 * Sayfalanmış sonuç döndürür.
	 *
	 * @param array<string, mixed> $where    Koşullar.
	 * @param int                  $page     Sayfa (1 tabanlı).
	 * @param int                  $per_page Sayfa başına kayıt.
	 * @param string               $order_by Sıralama sütunu.
	 * @param string               $order    Yön.
	 * @return array{items: AbstractModel[], total: int, pages: int, page: int}
	 */
	public function paginate(
		array $where = array(),
		int $page = 1,
		int $per_page = 20,
		string $order_by = 'id',
		string $order = 'DESC'
	): array {
		$page     = max( 1, $page );
		$per_page = max( 1, min( 200, $per_page ) );
		$offset   = ( $page - 1 ) * $per_page;

		$clause   = $this->build_where( $where );
		$table    = $this->table();
		$order_by = $this->safe_column( $order_by );
		$order    = $this->safe_order( $order );

		$sql = "SELECT * FROM {$table}";

		if ( '' !== $clause['sql'] ) {
			$sql .= " WHERE {$clause['sql']}";
		}

		$sql   .= " ORDER BY {$order_by} {$order} LIMIT %d OFFSET %d";
		$values = array_merge( $clause['values'], array( $per_page, $offset ) );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL
		$rows = $this->db->get_results( $this->db->prepare( $sql, $values ), ARRAY_A );
		// phpcs:enable

		$total = $this->count( $where );

		return array(
			'items' => $this->make_many( is_array( $rows ) ? $rows : array() ),
			'total' => $total,
			'pages' => (int) ceil( $total / $per_page ),
			'page'  => $page,
		);
	}

	/**
	 * WHERE ifadesini ve bağlanacak değerleri üretir.
	 *
	 * Sütun adları beyaz listeden geçirilmediği için bu metot yalnızca
	 * dahili çağrılarla, sabit sütun adlarıyla kullanılmalıdır.
	 *
	 * @param array<string, mixed> $where Sütun => değer (dizi verilirse IN kullanılır).
	 * @return array{sql: string, values: array<int, mixed>}
	 */
	protected function build_where( array $where ): array {
		$parts  = array();
		$values = array();

		foreach ( $where as $column => $value ) {
			$column = preg_replace( '/[^a-zA-Z0-9_]/', '', (string) $column );

			if ( '' === $column ) {
				continue;
			}

			if ( is_array( $value ) ) {
				if ( empty( $value ) ) {
					// Boş IN listesi hiçbir kaydı eşleştirmemeli.
					$parts[] = '1 = 0';
					continue;
				}

				$placeholders = implode( ', ', array_fill( 0, count( $value ), '%s' ) );
				$parts[]      = "{$column} IN ({$placeholders})";
				$values       = array_merge( $values, array_values( $value ) );
				continue;
			}

			if ( null === $value ) {
				$parts[] = "{$column} IS NULL";
				continue;
			}

			$parts[]  = "{$column} = %s";
			$values[] = $value;
		}

		return array(
			'sql'    => implode( ' AND ', $parts ),
			'values' => $values,
		);
	}

	/**
	 * Sıralama sütununu beyaz listeden doğrular.
	 *
	 * @param string $column Sütun.
	 * @return string Güvenli sütun adı.
	 */
	protected function safe_column( string $column ): string {
		return in_array( $column, $this->sortable, true ) ? $column : 'id';
	}

	/**
	 * Sıralama yönünü doğrular.
	 *
	 * @param string $order Yön.
	 * @return string
	 */
	protected function safe_order( string $order ): string {
		return ( 'ASC' === strtoupper( $order ) ) ? 'ASC' : 'DESC';
	}

	/**
	 * created_at / updated_at alanlarını ekler.
	 *
	 * @param array<string, mixed> $data     Veri.
	 * @param bool                 $is_insert Ekleme mi?
	 * @return array<string, mixed>
	 */
	protected function with_timestamps( array $data, bool $is_insert ): array {
		$now = current_time( 'mysql' );

		// Tabloda ilgili sütun yoksa eklemeye çalışma (ör. pivot tabloları).
		if ( $is_insert && ! isset( $data['created_at'] ) && $this->has_column( 'created_at' ) ) {
			$data['created_at'] = $now;
		}

		if ( ! isset( $data['updated_at'] ) && $this->has_column( 'updated_at' ) ) {
			$data['updated_at'] = $now;
		}

		return $data;
	}

	/**
	 * Tabloda sütunun var olup olmadığını (önbellekli) kontrol eder.
	 *
	 * @param string $column Sütun adı.
	 * @return bool
	 */
	protected function has_column( string $column ): bool {
		static $cache = array();

		$table = $this->table();

		if ( ! isset( $cache[ $table ] ) ) {
			// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$rows = $this->db->get_col( "SHOW COLUMNS FROM {$table}" );
			// phpcs:enable
			$cache[ $table ] = is_array( $rows ) ? $rows : array();
		}

		return in_array( $column, $cache[ $table ], true );
	}
}
