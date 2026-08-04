<?php
/**
 * Hafif bağımlılık enjeksiyon konteyneri.
 *
 * @package KuaforRandevu\Core
 */

declare( strict_types = 1 );

namespace KuaforRandevu\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Servisleri tembel (lazy) olarak üreten basit konteyner.
 *
 * Amaç: sınıfların birbirini doğrudan "new" ile oluşturmasını önlemek
 * (DIP), böylece her servis tek örnek olarak paylaşılır ve test edilirken
 * kolayca sahte (mock) nesnelerle değiştirilebilir.
 */
final class Container {

	/**
	 * Servis fabrikaları: kimlik => closure.
	 *
	 * @var array<string, callable>
	 */
	private array $factories = array();

	/**
	 * Çözümlenmiş servis örnekleri.
	 *
	 * @var array<string, mixed>
	 */
	private array $instances = array();

	/**
	 * Servis fabrikası kaydeder.
	 *
	 * @param string   $id      Servis kimliği (genelde sınıf adı).
	 * @param callable $factory Container alan ve servisi döndüren closure.
	 * @return void
	 */
	public function set( string $id, callable $factory ): void {
		$this->factories[ $id ] = $factory;
		unset( $this->instances[ $id ] );
	}

	/**
	 * Hazır bir nesneyi doğrudan kaydeder.
	 *
	 * @param string $id       Servis kimliği.
	 * @param mixed  $instance Nesne.
	 * @return void
	 */
	public function instance( string $id, $instance ): void {
		$this->instances[ $id ] = $instance;
	}

	/**
	 * Servisin kayıtlı olup olmadığını bildirir.
	 *
	 * @param string $id Servis kimliği.
	 * @return bool
	 */
	public function has( string $id ): bool {
		return isset( $this->instances[ $id ] ) || isset( $this->factories[ $id ] );
	}

	/**
	 * Servisi çözümler (ilk çağrıda üretir, sonra önbellekten döner).
	 *
	 * @param string $id Servis kimliği.
	 * @return mixed
	 * @throws \RuntimeException Servis kayıtlı değilse.
	 */
	public function get( string $id ) {
		if ( isset( $this->instances[ $id ] ) ) {
			return $this->instances[ $id ];
		}

		if ( ! isset( $this->factories[ $id ] ) ) {
			throw new \RuntimeException(
				sprintf( 'Kuaför Randevu: "%s" servisi konteynerde kayıtlı değil.', esc_html( $id ) )
			);
		}

		$this->instances[ $id ] = ( $this->factories[ $id ] )( $this );

		return $this->instances[ $id ];
	}
}
