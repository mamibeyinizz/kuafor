<?php
/**
 * Elementor entegrasyonu.
 *
 * @package KuaforRandevu\Frontend\Elementor
 */

declare( strict_types = 1 );

namespace KuaforRandevu\Frontend\Elementor;

use KuaforRandevu\Core\Container;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Elementor widget'ını ve kategorisini kaydeder.
 *
 * Elementor kurulu değilse hiçbir şey yapmaz; eklenti bağımsız çalışır.
 */
final class ElementorLoader {

	/** Elementor widget kategorisi. */
	public const CATEGORY = 'kuafor-randevu';

	/**
	 * Servis konteyneri.
	 *
	 * @var Container
	 */
	private Container $container;

	/**
	 * Kurucu.
	 *
	 * @param Container $container Konteyner.
	 */
	public function __construct( Container $container ) {
		$this->container = $container;
	}

	/**
	 * Kancaları bağlar.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'elementor/widgets/register', array( $this, 'register_widgets' ) );
		add_action( 'elementor/elements/categories_registered', array( $this, 'register_category' ) );
	}

	/**
	 * Elementor yüklü mü?
	 *
	 * @return bool
	 */
	public function is_elementor_active(): bool {
		return did_action( 'elementor/loaded' ) > 0 && class_exists( '\Elementor\Widget_Base' );
	}

	/**
	 * Widget kategorisini kaydeder.
	 *
	 * @param mixed $manager Elementor kategori yöneticisi.
	 * @return void
	 */
	public function register_category( $manager ): void {
		if ( ! is_object( $manager ) || ! method_exists( $manager, 'add_category' ) ) {
			return;
		}

		$manager->add_category(
			self::CATEGORY,
			array(
				'title' => __( 'Kuaför Randevu', 'kuafor-randevu' ),
				'icon'  => 'eicon-calendar',
			)
		);
	}

	/**
	 * Widget'ları kaydeder.
	 *
	 * @param mixed $manager Elementor widget yöneticisi.
	 * @return void
	 */
	public function register_widgets( $manager ): void {
		if ( ! $this->is_elementor_active() ) {
			return;
		}

		if ( ! is_object( $manager ) || ! method_exists( $manager, 'register' ) ) {
			return;
		}

		// Widget sınıfları yalnızca Elementor mevcutken yüklenir.
		require_once __DIR__ . '/BookingWidget.php';
		require_once __DIR__ . '/ServicesWidget.php';

		$manager->register( new BookingWidget() );
		$manager->register( new ServicesWidget() );
	}
}
