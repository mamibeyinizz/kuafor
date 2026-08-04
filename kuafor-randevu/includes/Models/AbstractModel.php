<?php
/**
 * Model temel sınıfı.
 *
 * @package KuaforRandevu\Models
 */

declare( strict_types = 1 );

namespace KuaforRandevu\Models;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Veritabanı satırlarını taşıyan hafif veri nesnesi.
 *
 * Modeller kasıtlı olarak "anemik"tir: veri erişimi Repository'lerde,
 * iş kuralları Service'lerdedir (SRP). Model yalnızca veriyi taşır ve
 * kendi alanlarına dayalı basit türetilmiş değerler sunar.
 */
abstract class AbstractModel implements \ArrayAccess, \JsonSerializable {

	/**
	 * Ham nitelikler.
	 *
	 * @var array<string, mixed>
	 */
	protected array $attributes = array();

	/**
	 * Tam sayıya çevrilecek alanlar.
	 *
	 * @var string[]
	 */
	protected array $int_fields = array( 'id' );

	/**
	 * Ondalığa çevrilecek alanlar.
	 *
	 * @var string[]
	 */
	protected array $float_fields = array();

	/**
	 * Mantıksal değere çevrilecek alanlar.
	 *
	 * @var string[]
	 */
	protected array $bool_fields = array();

	/**
	 * Kurucu.
	 *
	 * @param array<string, mixed>|object $data Satır verisi.
	 */
	public function __construct( $data = array() ) {
		$this->hydrate( $data );
	}

	/**
	 * Nitelikleri doldurur ve tipleri dönüştürür.
	 *
	 * @param array<string, mixed>|object $data Satır verisi.
	 * @return void
	 */
	public function hydrate( $data ): void {
		$data = is_object( $data ) ? get_object_vars( $data ) : (array) $data;

		foreach ( $data as $key => $value ) {
			$key = (string) $key;

			if ( in_array( $key, $this->int_fields, true ) ) {
				$value = (int) $value;
			} elseif ( in_array( $key, $this->float_fields, true ) ) {
				$value = null === $value ? null : (float) $value;
			} elseif ( in_array( $key, $this->bool_fields, true ) ) {
				$value = (bool) (int) $value;
			}

			$this->attributes[ $key ] = $value;
		}
	}

	/**
	 * Nitelik okur.
	 *
	 * @param string $key     Anahtar.
	 * @param mixed  $default Varsayılan.
	 * @return mixed
	 */
	public function get( string $key, $default = null ) {
		return $this->attributes[ $key ] ?? $default;
	}

	/**
	 * Nitelik yazar.
	 *
	 * @param string $key   Anahtar.
	 * @param mixed  $value Değer.
	 * @return void
	 */
	public function set( string $key, $value ): void {
		$this->attributes[ $key ] = $value;
	}

	/**
	 * Kimlik.
	 *
	 * @return int
	 */
	public function id(): int {
		return (int) ( $this->attributes['id'] ?? 0 );
	}

	/**
	 * Nesnenin veritabanında karşılığı var mı?
	 *
	 * @return bool
	 */
	public function exists(): bool {
		return $this->id() > 0;
	}

	/**
	 * Tüm nitelikleri dizi olarak döndürür.
	 *
	 * @return array<string, mixed>
	 */
	public function to_array(): array {
		return $this->attributes;
	}

	/**
	 * Frontend'e gönderilecek güvenli gösterim.
	 *
	 * Alt sınıflar hassas alanları burada gizler (örn. müşteri notları).
	 *
	 * @return array<string, mixed>
	 */
	public function to_public_array(): array {
		return $this->to_array();
	}

	/**
	 * Sihirli okuma.
	 *
	 * @param string $key Anahtar.
	 * @return mixed
	 */
	public function __get( string $key ) {
		return $this->get( $key );
	}

	/**
	 * Sihirli yazma.
	 *
	 * @param string $key   Anahtar.
	 * @param mixed  $value Değer.
	 * @return void
	 */
	public function __set( string $key, $value ): void {
		$this->set( $key, $value );
	}

	/**
	 * Sihirli isset.
	 *
	 * @param string $key Anahtar.
	 * @return bool
	 */
	public function __isset( string $key ): bool {
		return isset( $this->attributes[ $key ] );
	}

	/**
	 * ArrayAccess: var mı?
	 *
	 * @param mixed $offset Anahtar.
	 * @return bool
	 */
	#[\ReturnTypeWillChange]
	public function offsetExists( $offset ): bool {
		return isset( $this->attributes[ (string) $offset ] );
	}

	/**
	 * ArrayAccess: oku.
	 *
	 * @param mixed $offset Anahtar.
	 * @return mixed
	 */
	#[\ReturnTypeWillChange]
	public function offsetGet( $offset ) {
		return $this->get( (string) $offset );
	}

	/**
	 * ArrayAccess: yaz.
	 *
	 * @param mixed $offset Anahtar.
	 * @param mixed $value  Değer.
	 * @return void
	 */
	#[\ReturnTypeWillChange]
	public function offsetSet( $offset, $value ): void {
		if ( null === $offset ) {
			return;
		}

		$this->set( (string) $offset, $value );
	}

	/**
	 * ArrayAccess: sil.
	 *
	 * @param mixed $offset Anahtar.
	 * @return void
	 */
	#[\ReturnTypeWillChange]
	public function offsetUnset( $offset ): void {
		unset( $this->attributes[ (string) $offset ] );
	}

	/**
	 * JSON serileştirme — güvenli gösterimi kullanır.
	 *
	 * @return array<string, mixed>
	 */
	#[\ReturnTypeWillChange]
	public function jsonSerialize(): array {
		return $this->to_public_array();
	}
}
