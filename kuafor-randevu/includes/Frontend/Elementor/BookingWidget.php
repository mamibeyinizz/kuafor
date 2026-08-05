<?php
/**
 * Elementor randevu widget'ı.
 *
 * @package KuaforRandevu\Frontend\Elementor
 */

declare( strict_types = 1 );

namespace KuaforRandevu\Frontend\Elementor;

use Elementor\Controls_Manager;
use Elementor\Widget_Base;
use KuaforRandevu\Repositories\CategoryRepository;
use KuaforRandevu\Repositories\ServiceRepository;
use KuaforRandevu\Repositories\StaffRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Randevu sihirbazını Elementor sayfalarına ekler.
 *
 * Widget bilinçli olarak kendi HTML'ini üretmez; kısa kodun render
 * metodunu çağırır. Böylece tek bir görünüm kaynağı olur ve iki ayrı
 * kod yolunun zamanla birbirinden ayrışması engellenir.
 */
class BookingWidget extends Widget_Base {

	/**
	 * Widget adı.
	 *
	 * @return string
	 */
	public function get_name(): string {
		return 'kuafor_randevu';
	}

	/**
	 * Widget başlığı.
	 *
	 * @return string
	 */
	public function get_title(): string {
		return __( 'Randevu Formu', 'kuafor-randevu' );
	}

	/**
	 * Widget ikonu.
	 *
	 * @return string
	 */
	public function get_icon(): string {
		return 'eicon-calendar';
	}

	/**
	 * Widget kategorileri.
	 *
	 * @return string[]
	 */
	public function get_categories(): array {
		return array( ElementorLoader::CATEGORY );
	}

	/**
	 * Arama anahtar kelimeleri.
	 *
	 * @return string[]
	 */
	public function get_keywords(): array {
		return array( 'randevu', 'kuaför', 'booking', 'appointment', 'salon', 'güzellik' );
	}

	/**
	 * Widget'ın bağımlı olduğu stiller.
	 *
	 * @return string[]
	 */
	public function get_style_depends(): array {
		return array( 'kfr-wizard' );
	}

	/**
	 * Widget'ın bağımlı olduğu betikler.
	 *
	 * @return string[]
	 */
	public function get_script_depends(): array {
		return array( 'kfr-wizard' );
	}

	/**
	 * Kontrolleri kaydeder.
	 *
	 * @return void
	 */
	protected function register_controls(): void {
		$this->start_controls_section(
			'section_content',
			array(
				'label' => __( 'Randevu Ayarları', 'kuafor-randevu' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'heading',
			array(
				'label'       => __( 'Başlık', 'kuafor-randevu' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => __( 'Online Randevu', 'kuafor-randevu' ),
				'placeholder' => __( 'Online Randevu', 'kuafor-randevu' ),
			)
		);

		$this->add_control(
			'show_title',
			array(
				'label'        => __( 'Başlığı Göster', 'kuafor-randevu' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => __( 'Evet', 'kuafor-randevu' ),
				'label_off'    => __( 'Hayır', 'kuafor-randevu' ),
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'category',
			array(
				'label'       => __( 'Ön Seçili Kategori', 'kuafor-randevu' ),
				'type'        => Controls_Manager::SELECT,
				'options'     => $this->get_category_options(),
				'default'     => '0',
				'description' => __( 'Kategori seçilirse sihirbaz doğrudan hizmet adımından başlar.', 'kuafor-randevu' ),
			)
		);

		$this->add_control(
			'service',
			array(
				'label'       => __( 'Ön Seçili Hizmet', 'kuafor-randevu' ),
				'type'        => Controls_Manager::SELECT,
				'options'     => $this->get_service_options(),
				'default'     => '0',
				'description' => __( 'Tek hizmete özel sayfa oluşturmak için kullanınız.', 'kuafor-randevu' ),
			)
		);

		$this->add_control(
			'staff',
			array(
				'label'   => __( 'Ön Seçili Personel', 'kuafor-randevu' ),
				'type'    => Controls_Manager::SELECT,
				'options' => $this->get_staff_options(),
				'default' => '0',
			)
		);

		$this->add_control(
			'hide_prices',
			array(
				'label'        => __( 'Fiyatları Gizle', 'kuafor-randevu' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => __( 'Gizle', 'kuafor-randevu' ),
				'label_off'    => __( 'Göster', 'kuafor-randevu' ),
				'return_value' => 'yes',
				'default'      => '',
			)
		);

		$this->add_control(
			'hide_staff',
			array(
				'label'        => __( 'Personel Adımını Gizle', 'kuafor-randevu' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => __( 'Gizle', 'kuafor-randevu' ),
				'label_off'    => __( 'Göster', 'kuafor-randevu' ),
				'return_value' => 'yes',
				'default'      => '',
				'description'  => __( 'Gizlendiğinde ilk müsait personel otomatik atanır.', 'kuafor-randevu' ),
			)
		);

		$this->end_controls_section();

		$this->start_controls_section(
			'section_style',
			array(
				'label' => __( 'Görünüm', 'kuafor-randevu' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_control(
			'theme',
			array(
				'label'   => __( 'Tema', 'kuafor-randevu' ),
				'type'    => Controls_Manager::SELECT,
				'options' => array(
					''      => __( 'Ayarlardaki tema', 'kuafor-randevu' ),
					'light' => __( 'Açık', 'kuafor-randevu' ),
					'dark'  => __( 'Koyu', 'kuafor-randevu' ),
				),
				'default' => '',
			)
		);

		$this->add_control(
			'accent',
			array(
				'label'       => __( 'Vurgu Rengi', 'kuafor-randevu' ),
				'type'        => Controls_Manager::COLOR,
				'default'     => '',
				'description' => __( 'Boş bırakılırsa eklenti ayarlarındaki renk kullanılır.', 'kuafor-randevu' ),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Widget'ı render eder.
	 *
	 * @return void
	 */
	protected function render(): void {
		$settings = $this->get_settings_for_display();

		$atts = array(
			'category'    => (string) ( $settings['category'] ?? '0' ),
			'service'     => (string) ( $settings['service'] ?? '0' ),
			'staff'       => (string) ( $settings['staff'] ?? '0' ),
			'hide_prices' => ! empty( $settings['hide_prices'] ) ? 'yes' : 'no',
			'hide_staff'  => ! empty( $settings['hide_staff'] ) ? 'yes' : 'no',
			'theme'       => (string) ( $settings['theme'] ?? '' ),
			'accent'      => (string) ( $settings['accent'] ?? '' ),
			'title'       => ! empty( $settings['show_title'] ) ? 'yes' : 'no',
			'heading'     => (string) ( $settings['heading'] ?? '' ),
		);

		/*
		 * Kısa kodun kendi render'ı kullanılır: tek görünüm kaynağı.
		 * Çıktı Shortcode::render() içinde şablon katmanında kaçışlanır.
		 */
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Çıktı şablon katmanında kaçışlanıyor.
		echo \KuaforRandevu\kfr()->get( \KuaforRandevu\Frontend\Shortcode::class )->render( $atts );
	}

	/**
	 * Kategori seçenekleri.
	 *
	 * @return array<string, string>
	 */
	private function get_category_options(): array {
		$options = array( '0' => __( '— Seçilmedi —', 'kuafor-randevu' ) );

		try {
			$repository = new CategoryRepository();

			foreach ( $repository->get_active_with_counts( 1, false ) as $category ) {
				$options[ (string) $category->id() ] = (string) $category->get( 'name' );
			}
		} catch ( \Throwable $e ) {
			// Tablolar henüz kurulmamış olabilir; boş liste döndür.
			unset( $e );
		}

		return $options;
	}

	/**
	 * Hizmet seçenekleri.
	 *
	 * @return array<string, string>
	 */
	private function get_service_options(): array {
		$options = array( '0' => __( '— Seçilmedi —', 'kuafor-randevu' ) );

		try {
			$repository = new ServiceRepository();

			foreach ( $repository->get_active( 1 ) as $service ) {
				$options[ (string) $service->id() ] = (string) $service->get( 'name' );
			}
		} catch ( \Throwable $e ) {
			unset( $e );
		}

		return $options;
	}

	/**
	 * Personel seçenekleri.
	 *
	 * @return array<string, string>
	 */
	private function get_staff_options(): array {
		$options = array( '0' => __( '— Seçilmedi —', 'kuafor-randevu' ) );

		try {
			$repository = new StaffRepository();

			foreach ( $repository->get_active( 1 ) as $member ) {
				$options[ (string) $member->id() ] = $member->full_name();
			}
		} catch ( \Throwable $e ) {
			unset( $e );
		}

		return $options;
	}
}
