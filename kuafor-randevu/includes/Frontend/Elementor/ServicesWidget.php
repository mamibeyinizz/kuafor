<?php
/**
 * Elementor hizmet vitrini widget'ı.
 *
 * @package KuaforRandevu\Frontend\Elementor
 */

declare( strict_types = 1 );

namespace KuaforRandevu\Frontend\Elementor;

use Elementor\Controls_Manager;
use Elementor\Widget_Base;
use KuaforRandevu\Frontend\ServicesShortcode;
use KuaforRandevu\Repositories\CategoryRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * [krs_services] vitrinini Elementor sayfalarına ekler.
 *
 * Widget kendi HTML'ini üretmez; kısa kodun render metodunu çağırır.
 * Böylece panel ayarları, şablonlar ve kısa kod tek bir görünüm
 * kaynağından beslenir.
 */
class ServicesWidget extends Widget_Base {

	/**
	 * Widget adı.
	 *
	 * @return string
	 */
	public function get_name(): string {
		return 'krs_services';
	}

	/**
	 * Widget başlığı.
	 *
	 * @return string
	 */
	public function get_title(): string {
		return __( 'Hizmet Listesi', 'kuafor-randevu' );
	}

	/**
	 * Widget ikonu.
	 *
	 * @return string
	 */
	public function get_icon(): string {
		return 'eicon-price-list';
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
		return array( 'hizmet', 'fiyat', 'liste', 'service', 'price', 'salon', 'kuaför' );
	}

	/**
	 * Bağımlı stiller.
	 *
	 * @return string[]
	 */
	public function get_style_depends(): array {
		return array( 'kfr-frontend', 'kfr-services' );
	}

	/**
	 * Bağımlı betikler.
	 *
	 * @return string[]
	 */
	public function get_script_depends(): array {
		return array( 'kfr-services' );
	}

	/**
	 * Kontrolleri kaydeder.
	 *
	 * @return void
	 */
	protected function register_controls(): void {
		$this->register_content_controls();
		$this->register_visibility_controls();
		$this->register_layout_controls();
	}

	/**
	 * İçerik sekmesi.
	 *
	 * @return void
	 */
	private function register_content_controls(): void {
		$this->start_controls_section(
			'section_query',
			array(
				'label' => __( 'Hizmetler', 'kuafor-randevu' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'category',
			array(
				'label'       => __( 'Kategori', 'kuafor-randevu' ),
				'type'        => Controls_Manager::SELECT,
				'options'     => $this->get_category_options(),
				'default'     => '',
				'description' => __( 'Boş bırakılırsa tüm kategoriler listelenir.', 'kuafor-randevu' ),
			)
		);

		$this->add_control(
			'ids',
			array(
				'label'       => __( 'Yalnızca Bu Hizmetler', 'kuafor-randevu' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => '',
				'placeholder' => '3,7,8',
				'description' => __( 'Hizmet kimliklerini virgülle ayırın. Verilen sırayla gösterilir.', 'kuafor-randevu' ),
			)
		);

		$this->add_control(
			'limit',
			array(
				'label'       => __( 'Gösterilecek Adet', 'kuafor-randevu' ),
				'type'        => Controls_Manager::NUMBER,
				'min'         => 0,
				'max'         => 200,
				'default'     => 0,
				'description' => __( '0 = sınırsız.', 'kuafor-randevu' ),
			)
		);

		$this->add_control(
			'orderby',
			array(
				'label'   => __( 'Sıralama Ölçütü', 'kuafor-randevu' ),
				'type'    => Controls_Manager::SELECT,
				'options' => array(
					''           => __( 'Panel ayarı', 'kuafor-randevu' ),
					'sort_order' => __( 'Panel sırası', 'kuafor-randevu' ),
					'title'      => __( 'Hizmet adı', 'kuafor-randevu' ),
					'price'      => __( 'Fiyat', 'kuafor-randevu' ),
					'duration'   => __( 'Süre', 'kuafor-randevu' ),
					'id'         => __( 'Eklenme sırası', 'kuafor-randevu' ),
				),
				'default' => '',
			)
		);

		$this->add_control(
			'order',
			array(
				'label'   => __( 'Yön', 'kuafor-randevu' ),
				'type'    => Controls_Manager::SELECT,
				'options' => array(
					''     => __( 'Panel ayarı', 'kuafor-randevu' ),
					'ASC'  => __( 'Artan', 'kuafor-randevu' ),
					'DESC' => __( 'Azalan', 'kuafor-randevu' ),
				),
				'default' => '',
			)
		);

		$this->end_controls_section();

		$this->start_controls_section(
			'section_header',
			array(
				'label' => __( 'Başlık ve Buton', 'kuafor-randevu' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'show_header',
			array(
				'label'     => __( 'Başlık Bölümü', 'kuafor-randevu' ),
				'type'      => Controls_Manager::SELECT,
				'options'   => $this->tri_state(),
				'default'   => '',
			)
		);

		$this->add_control(
			'subtitle',
			array(
				'label'   => __( 'Alt Başlık', 'kuafor-randevu' ),
				'type'    => Controls_Manager::TEXT,
				'default' => '',
			)
		);

		$this->add_control(
			'title',
			array(
				'label'   => __( 'Başlık', 'kuafor-randevu' ),
				'type'    => Controls_Manager::TEXT,
				'default' => '',
			)
		);

		$this->add_control(
			'description',
			array(
				'label'   => __( 'Açıklama', 'kuafor-randevu' ),
				'type'    => Controls_Manager::TEXTAREA,
				'default' => '',
			)
		);

		$this->add_control(
			'show_button',
			array(
				'label'   => __( 'Buton', 'kuafor-randevu' ),
				'type'    => Controls_Manager::SELECT,
				'options' => $this->tri_state(),
				'default' => '',
			)
		);

		$this->add_control(
			'button_text',
			array(
				'label'     => __( 'Buton Yazısı', 'kuafor-randevu' ),
				'type'      => Controls_Manager::TEXT,
				'default'   => '',
				'condition' => array( 'show_button!' => 'no' ),
			)
		);

		$this->add_control(
			'button_link',
			array(
				'label'       => __( 'Buton Linki', 'kuafor-randevu' ),
				'type'        => Controls_Manager::URL,
				'default'     => array( 'url' => '' ),
				'description' => __( 'Boş bırakılırsa buton, aynı sayfadaki randevu formuna hizmeti ekler.', 'kuafor-randevu' ),
				'condition'   => array( 'show_button!' => 'no' ),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Görünürlük sekmesi.
	 *
	 * @return void
	 */
	private function register_visibility_controls(): void {
		$this->start_controls_section(
			'section_fields',
			array(
				'label' => __( 'Gösterilecek Alanlar', 'kuafor-randevu' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$fields = array(
			'show_image'       => __( 'Fotoğraf', 'kuafor-randevu' ),
			'show_category'    => __( 'Kategori', 'kuafor-randevu' ),
			'show_price'       => __( 'Fiyat', 'kuafor-randevu' ),
			'show_duration'    => __( 'Süre', 'kuafor-randevu' ),
			'show_description' => __( 'Açıklama', 'kuafor-randevu' ),
			'show_staff'       => __( 'Personel', 'kuafor-randevu' ),
		);

		foreach ( $fields as $key => $label ) {
			$this->add_control(
				$key,
				array(
					'label'   => $label,
					'type'    => Controls_Manager::SELECT,
					'options' => $this->tri_state(),
					'default' => '',
				)
			);
		}

		$this->end_controls_section();
	}

	/**
	 * Görünüm sekmesi.
	 *
	 * @return void
	 */
	private function register_layout_controls(): void {
		$this->start_controls_section(
			'section_design',
			array(
				'label' => __( 'Tasarım', 'kuafor-randevu' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$options = array( '' => __( 'Panel ayarı', 'kuafor-randevu' ) );

		foreach ( ServicesShortcode::template_catalog() as $id => $template ) {
			$options[ (string) $id ] = sprintf(
				/* translators: 1: şablon numarası, 2: şablon adı */
				__( 'Şablon %1$d — %2$s', 'kuafor-randevu' ),
				(int) $id,
				$template['name']
			);
		}

		$this->add_control(
			'template',
			array(
				'label'   => __( 'Şablon', 'kuafor-randevu' ),
				'type'    => Controls_Manager::SELECT,
				'options' => $options,
				'default' => '',
			)
		);

		$this->add_control(
			'columns',
			array(
				'label'   => __( 'Sütun (masaüstü)', 'kuafor-randevu' ),
				'type'    => Controls_Manager::SELECT,
				'options' => array(
					''  => __( 'Panel ayarı', 'kuafor-randevu' ),
					'1' => '1',
					'2' => '2',
					'3' => '3',
					'4' => '4',
					'5' => '5',
					'6' => '6',
				),
				'default' => '',
			)
		);

		$this->add_control(
			'columns_mobile',
			array(
				'label'   => __( 'Sütun (mobil)', 'kuafor-randevu' ),
				'type'    => Controls_Manager::SELECT,
				'options' => array(
					''  => __( 'Panel ayarı', 'kuafor-randevu' ),
					'1' => '1',
					'2' => '2',
					'3' => '3',
				),
				'default' => '',
			)
		);

		$this->add_control(
			'radius',
			array(
				'label'   => __( 'Kart Yuvarlaklığı (px)', 'kuafor-randevu' ),
				'type'    => Controls_Manager::NUMBER,
				'min'     => 0,
				'max'     => 40,
				'step'    => 2,
				'default' => '',
			)
		);

		$this->add_control(
			'shadow',
			array(
				'label'   => __( 'Kart Gölgesi', 'kuafor-randevu' ),
				'type'    => Controls_Manager::SELECT,
				'options' => array(
					''       => __( 'Panel ayarı', 'kuafor-randevu' ),
					'none'   => __( 'Yok', 'kuafor-randevu' ),
					'soft'   => __( 'Yumuşak', 'kuafor-randevu' ),
					'medium' => __( 'Orta', 'kuafor-randevu' ),
					'strong' => __( 'Belirgin', 'kuafor-randevu' ),
				),
				'default' => '',
			)
		);

		$this->add_control(
			'hover',
			array(
				'label'   => __( 'Hover Efekti', 'kuafor-randevu' ),
				'type'    => Controls_Manager::SELECT,
				'options' => array(
					''     => __( 'Panel ayarı', 'kuafor-randevu' ),
					'none' => __( 'Yok', 'kuafor-randevu' ),
					'lift' => __( 'Yükselme', 'kuafor-randevu' ),
					'zoom' => __( 'Görsel Yakınlaşma', 'kuafor-randevu' ),
					'glow' => __( 'Renkli Çerçeve', 'kuafor-randevu' ),
				),
				'default' => '',
			)
		);

		$this->add_control(
			'animation',
			array(
				'label'   => __( 'Giriş Animasyonu', 'kuafor-randevu' ),
				'type'    => Controls_Manager::SELECT,
				'options' => array(
					''        => __( 'Panel ayarı', 'kuafor-randevu' ),
					'none'    => __( 'Yok', 'kuafor-randevu' ),
					'fade'    => __( 'Belirme', 'kuafor-randevu' ),
					'fade-up' => __( 'Aşağıdan Belirme', 'kuafor-randevu' ),
					'scale'   => __( 'Büyüyerek Belirme', 'kuafor-randevu' ),
				),
				'default' => '',
			)
		);

		$this->add_control(
			'padding',
			array(
				'label'   => __( 'Kart İç Boşluğu (px)', 'kuafor-randevu' ),
				'type'    => Controls_Manager::NUMBER,
				'min'     => 0,
				'max'     => 80,
				'step'    => 8,
				'default' => '',
			)
		);

		$this->add_control(
			'margin',
			array(
				'label'   => __( 'Kartlar Arası Boşluk (px)', 'kuafor-randevu' ),
				'type'    => Controls_Manager::NUMBER,
				'min'     => 0,
				'max'     => 120,
				'step'    => 8,
				'default' => '',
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

		$atts = array();

		// Metin/sayı alanları doğrudan aktarılır; boş olanlar panel ayarını korur.
		$passthrough = array(
			'category',
			'ids',
			'limit',
			'columns',
			'columns_mobile',
			'template',
			'title',
			'subtitle',
			'description',
			'button_text',
			'order',
			'orderby',
			'hover',
			'animation',
			'radius',
			'shadow',
			'padding',
			'margin',
			'show_header',
			'show_image',
			'show_category',
			'show_price',
			'show_duration',
			'show_staff',
			'show_description',
			'show_button',
		);

		foreach ( $passthrough as $key ) {
			$value = isset( $settings[ $key ] ) ? (string) $settings[ $key ] : '';

			if ( '' !== $value ) {
				$atts[ $key ] = $value;
			}
		}

		// Elementor URL kontrolü dizi döndürür.
		if ( ! empty( $settings['button_link']['url'] ) ) {
			$atts['button_link'] = (string) $settings['button_link']['url'];
		}

		/*
		 * Kısa kodun kendi render'ı kullanılır: tek görünüm kaynağı.
		 * Çıktı ServicesShortcode::render() içinde şablon katmanında kaçışlanır.
		 */
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Çıktı şablon katmanında kaçışlanıyor.
		echo \KuaforRandevu\kfr()->get( ServicesShortcode::class )->render( $atts );
	}

	/**
	 * Aç / kapat / panel ayarı seçenekleri.
	 *
	 * @return array<string, string>
	 */
	private function tri_state(): array {
		return array(
			''    => __( 'Panel ayarı', 'kuafor-randevu' ),
			'yes' => __( 'Göster', 'kuafor-randevu' ),
			'no'  => __( 'Gizle', 'kuafor-randevu' ),
		);
	}

	/**
	 * Kategori seçenekleri (slug değerli).
	 *
	 * @return array<string, string>
	 */
	private function get_category_options(): array {
		$options = array( '' => __( '— Tümü —', 'kuafor-randevu' ) );

		try {
			$repository = new CategoryRepository();

			foreach ( $repository->get_active_with_counts( 1, false ) as $category ) {
				$slug = (string) $category->get( 'slug' );

				$options[ '' !== $slug ? $slug : (string) $category->id() ] = (string) $category->get( 'name' );
			}
		} catch ( \Throwable $e ) {
			// Tablolar henüz kurulmamış olabilir; boş liste döndür.
			unset( $e );
		}

		return $options;
	}
}
