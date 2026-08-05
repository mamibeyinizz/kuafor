<?php
/**
 * [krs_services] hizmet vitrini kısa kodu.
 *
 * @package KuaforRandevu\Frontend
 */

declare( strict_types = 1 );

namespace KuaforRandevu\Frontend;

use KuaforRandevu\Core\Assets;
use KuaforRandevu\Core\Container;
use KuaforRandevu\Models\Category;
use KuaforRandevu\Models\Service;
use KuaforRandevu\Repositories\CategoryRepository;
use KuaforRandevu\Repositories\ServiceRepository;
use KuaforRandevu\Repositories\StaffRepository;
use KuaforRandevu\Services\SettingsService;
use KuaforRandevu\Support\Template;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Hizmetleri, randevu sihirbazından bağımsız olarak listeler.
 *
 * Görünüm tamamen yönetim panelindeki "Hizmet Tasarımı" ayarlarından
 * yönetilir; kısa kod parametreleri bu ayarları tek tek geçersiz kılar.
 */
final class ServicesShortcode {

	/** Kısa kod etiketi. */
	public const TAG = 'krs_services';

	/** Desteklenen tasarım şablonları. */
	public const TEMPLATES = array(
		1 => 'premium-card',
		2 => 'minimal-grid',
		3 => 'luxury-beauty',
	);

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
	 * Kısa kodu kaydeder.
	 *
	 * @return void
	 */
	public function register(): void {
		add_shortcode( self::TAG, array( $this, 'render' ) );
	}

	/**
	 * Şablon kimliğinden CSS slug'ı üretir.
	 *
	 * @param int $template Şablon numarası.
	 * @return string
	 */
	public static function template_slug( int $template ): string {
		return self::TEMPLATES[ $template ] ?? self::TEMPLATES[1];
	}

	/**
	 * Şablon adları (yönetim panelinde gösterilir).
	 *
	 * @return array<int, array{name: string, description: string}>
	 */
	public static function template_catalog(): array {
		return array(
			1 => array(
				'name'        => __( 'Premium Card', 'kuafor-randevu' ),
				'description' => __( 'Büyük görselli, yumuşak gölgeli kartlar. Fiyat ve süre rozetleri görselin üzerinde durur. Vitrin sayfaları için idealdir.', 'kuafor-randevu' ),
			),
			2 => array(
				'name'        => __( 'Minimal Grid', 'kuafor-randevu' ),
				'description' => __( 'Görselsiz, çizgi tabanlı sade liste. Fiyat sağda hizalanır. Uzun hizmet listeleri ve fiyat listesi sayfaları için uygundur.', 'kuafor-randevu' ),
			),
			3 => array(
				'name'        => __( 'Luxury Beauty', 'kuafor-randevu' ),
				'description' => __( 'Altın çerçeve detaylı, serif başlıklı lüks görünüm. Görsel üzerinde koyu degrade ve altın ayraç kullanır.', 'kuafor-randevu' ),
			),
		);
	}

	/**
	 * Kısa kod varsayılan öznitelikleri.
	 *
	 * Boş dize = "panel ayarını kullan". Böylece kısa kodda belirtilmeyen
	 * her seçenek yönetim panelinden yönetilmeye devam eder.
	 *
	 * @return array<string, string>
	 */
	public static function defaults(): array {
		return array(
			'category'         => '',
			'ids'              => '',
			'limit'            => '',
			'columns'          => '',
			'columns_mobile'   => '',
			'template'         => '',
			'show_price'       => '',
			'show_image'       => '',
			'show_button'      => '',
			'show_category'    => '',
			'show_duration'    => '',
			'show_staff'       => '',
			'show_description' => '',
			'show_header'      => '',
			'button_text'      => '',
			'button_link'      => '',
			'title'            => '',
			'subtitle'         => '',
			'description'      => '',
			'order'            => '',
			'orderby'          => '',
			'hover'            => '',
			'animation'        => '',
			'radius'           => '',
			'shadow'           => '',
			'padding'          => '',
			'margin'           => '',
		);
	}

	/**
	 * Kısa kodu render eder.
	 *
	 * @param array<string, mixed>|string $atts Öznitelikler.
	 * @return string HTML.
	 */
	public function render( $atts = array() ): string {
		$atts = shortcode_atts( self::defaults(), (array) $atts, self::TAG );

		/** @var Assets $assets */
		$assets = $this->container->get( Assets::class );
		$assets->enqueue_services();

		/** @var SettingsService $settings */
		$settings = $this->container->get( SettingsService::class );

		$config = $this->resolve_config( $atts, $settings );
		$items  = $this->query_services( $atts, $config );

		return Template::get(
			'frontend/services',
			array(
				'config'      => $config,
				'items'       => $items,
				'instance_id' => 'krs-services-' . wp_generate_password( 6, false, false ),
			)
		);
	}

	/**
	 * Panel ayarları ile kısa kod özniteliklerini birleştirir.
	 *
	 * @param array<string, string> $atts     Öznitelikler.
	 * @param SettingsService       $settings Ayar servisi.
	 * @return array<string, mixed>
	 */
	private function resolve_config( array $atts, SettingsService $settings ): array {
		$stored = (array) $settings->get( 'services_module', array() );

		/**
		 * Kısa koddaki değeri, yoksa panel ayarını döndürür.
		 *
		 * @param string $key      Öznitelik anahtarı.
		 * @param string $setting  Ayar anahtarı.
		 * @param mixed  $fallback Varsayılan.
		 * @return mixed
		 */
		$pick = static function ( string $key, string $setting, $fallback ) use ( $atts, $stored ) {
			$value = trim( (string) ( $atts[ $key ] ?? '' ) );

			if ( '' !== $value ) {
				return $value;
			}

			return $stored[ $setting ] ?? $fallback;
		};

		/**
		 * Mantıksal seçenekleri çözümler ("yes"/"no"/"1"/"0" kabul edilir).
		 *
		 * @param string $key     Öznitelik anahtarı.
		 * @param string $setting Ayar anahtarı.
		 * @param bool   $default Varsayılan.
		 * @return bool
		 */
		$flag = static function ( string $key, string $setting, bool $default ) use ( $atts, $stored ) {
			$value = strtolower( trim( (string) ( $atts[ $key ] ?? '' ) ) );

			if ( '' !== $value ) {
				return in_array( $value, array( 'yes', '1', 'true', 'on', 'evet' ), true );
			}

			return isset( $stored[ $setting ] ) ? (bool) $stored[ $setting ] : $default;
		};

		$template = (int) $pick( 'template', 'template', 1 );
		$template = isset( self::TEMPLATES[ $template ] ) ? $template : 1;

		$hover = (string) $pick( 'hover', 'hover_effect', 'lift' );
		$hover = in_array( $hover, array( 'none', 'lift', 'zoom', 'glow' ), true ) ? $hover : 'lift';

		$animation = (string) $pick( 'animation', 'animation', 'fade-up' );
		$animation = in_array( $animation, array( 'none', 'fade', 'fade-up', 'scale' ), true ) ? $animation : 'fade-up';

		$shadow = (string) $pick( 'shadow', 'card_shadow', 'soft' );
		$shadow = in_array( $shadow, array( 'none', 'soft', 'medium', 'strong' ), true ) ? $shadow : 'soft';

		$orderby = (string) $pick( 'orderby', 'orderby', 'sort_order' );
		$orderby = in_array( $orderby, array( 'sort_order', 'title', 'name', 'price', 'duration', 'id' ), true )
			? $orderby
			: 'sort_order';

		// "title" kullanıcı dostu bir takma addır; sütun adı "name".
		if ( 'title' === $orderby ) {
			$orderby = 'name';
		}

		$order = strtoupper( (string) $pick( 'order', 'order', 'ASC' ) );
		$order = ( 'DESC' === $order ) ? 'DESC' : 'ASC';

		return array(
			'template'         => $template,
			'template_slug'    => self::template_slug( $template ),
			'title'            => (string) $pick( 'title', 'title', '' ),
			'subtitle'         => (string) $pick( 'subtitle', 'subtitle', '' ),
			'description'      => (string) $pick( 'description', 'description', '' ),
			'show_header'      => $flag( 'show_header', 'show_header', true ),
			'show_image'       => $flag( 'show_image', 'show_image', true ),
			'show_category'    => $flag( 'show_category', 'show_category', true ),
			'show_price'       => $flag( 'show_price', 'show_price', true ),
			'show_duration'    => $flag( 'show_duration', 'show_duration', true ),
			'show_staff'       => $flag( 'show_staff', 'show_staff', false ),
			'show_description' => $flag( 'show_description', 'show_description', true ),
			'show_button'      => $flag( 'show_button', 'show_button', true ),
			'button_text'      => (string) $pick( 'button_text', 'button_text', '' ),
			'button_link'      => (string) $pick( 'button_link', 'button_link', '' ),
			'hover'            => $hover,
			'animation'        => $animation,
			'radius'           => max( 0, min( 40, (int) $pick( 'radius', 'card_radius', 18 ) ) ),
			'shadow'           => $shadow,
			'columns'          => max( 1, min( 6, (int) $pick( 'columns', 'columns', 3 ) ) ),
			'columns_mobile'   => max( 1, min( 3, (int) $pick( 'columns_mobile', 'columns_mobile', 1 ) ) ),
			'padding'          => max( 0, min( 80, (int) $pick( 'padding', 'padding', 24 ) ) ),
			'margin'           => max( 0, min( 120, (int) $pick( 'margin', 'margin', 0 ) ) ),
			'limit'            => max( 0, (int) $pick( 'limit', 'limit', 0 ) ),
			'orderby'          => $orderby,
			'order'            => $order,
		);
	}

	/**
	 * Kısa kod filtrelerine göre hizmetleri sorgular.
	 *
	 * @param array<string, string> $atts   Öznitelikler.
	 * @param array<string, mixed>  $config Çözümlenmiş yapılandırma.
	 * @return array<int, array<string, mixed>>
	 */
	private function query_services( array $atts, array $config ): array {
		/** @var ServiceRepository $services */
		$services = $this->container->get( ServiceRepository::class );
		/** @var CategoryRepository $categories */
		$categories = $this->container->get( CategoryRepository::class );
		/** @var StaffRepository $staff */
		$staff = $this->container->get( StaffRepository::class );
		/** @var SettingsService $settings */
		$settings = $this->container->get( SettingsService::class );

		$branch_id = $settings->branch_id();

		// Kategori adları için tek seferlik harita.
		$category_map = array();

		foreach ( $categories->get_all_with_counts( $branch_id ) as $row ) {
			$category_map[ (int) $row['id'] ] = array(
				'name'  => (string) $row['name'],
				'slug'  => (string) $row['slug'],
				'color' => (string) $row['color'],
			);
		}

		$explicit_ids = array_values(
			array_filter( array_map( 'absint', explode( ',', (string) $atts['ids'] ) ) )
		);

		/** @var Service[] $all */
		$all = $services->get_active( $branch_id );

		$filtered = array();

		foreach ( $all as $service ) {
			$category_id = (int) $service->get( 'category_id' );

			// ids parametresi verildiyse yalnızca o hizmetler.
			if ( ! empty( $explicit_ids ) && ! in_array( $service->id(), $explicit_ids, true ) ) {
				continue;
			}

			// category parametresi: slug, ad veya kimlik kabul edilir.
			$category_filter = trim( (string) $atts['category'] );

			if ( '' !== $category_filter && empty( $explicit_ids ) ) {
				if ( ! $this->matches_category( $category_filter, $category_id, $category_map ) ) {
					continue;
				}
			}

			$filtered[] = $service;
		}

		// Sıralama.
		$orderby = (string) $config['orderby'];
		$order   = (string) $config['order'];

		usort(
			$filtered,
			static function ( Service $a, Service $b ) use ( $orderby, $order ) {
				switch ( $orderby ) {
					case 'name':
						$result = strcoll( (string) $a->get( 'name' ), (string) $b->get( 'name' ) );
						break;
					case 'price':
						$result = $a->effective_price() <=> $b->effective_price();
						break;
					case 'duration':
						$result = (int) $a->get( 'duration' ) <=> (int) $b->get( 'duration' );
						break;
					case 'id':
						$result = $a->id() <=> $b->id();
						break;
					default:
						$result = (int) $a->get( 'sort_order' ) <=> (int) $b->get( 'sort_order' );

						if ( 0 === $result ) {
							$result = $a->id() <=> $b->id();
						}
				}

				return 'DESC' === $order ? -$result : $result;
			}
		);

		// ids parametresi verildiyse verilen sıra korunur.
		if ( ! empty( $explicit_ids ) && '' === trim( (string) $atts['orderby'] ) ) {
			usort(
				$filtered,
				static function ( Service $a, Service $b ) use ( $explicit_ids ) {
					return array_search( $a->id(), $explicit_ids, true )
						<=> array_search( $b->id(), $explicit_ids, true );
				}
			);
		}

		if ( $config['limit'] > 0 ) {
			$filtered = array_slice( $filtered, 0, (int) $config['limit'] );
		}

		$items = array();

		foreach ( $filtered as $service ) {
			$category_id = (int) $service->get( 'category_id' );
			$category    = $category_map[ $category_id ] ?? null;

			$staff_names = array();

			if ( $config['show_staff'] ) {
				foreach ( $staff->get_by_service( $service->id() ) as $member ) {
					$staff_names[] = $member->full_name();
				}
			}

			$items[] = array(
				'id'             => $service->id(),
				'name'           => (string) $service->get( 'name' ),
				'description'    => (string) $service->get( 'description' ),
				'image'          => $service->image_url( 'medium_large' ),
				'duration'       => (int) $service->get( 'duration' ),
				'duration_label' => \KuaforRandevu\Support\Formatter::duration( (int) $service->get( 'duration' ) ),
				'price'          => $service->effective_price(),
				'price_label'    => \KuaforRandevu\Support\Formatter::price( $service->effective_price() ),
				'base_price'     => (float) $service->get( 'price', 0 ),
				'base_price_label' => \KuaforRandevu\Support\Formatter::price( (float) $service->get( 'price', 0 ) ),
				'on_sale'        => $service->is_on_sale(),
				'category_id'    => $category_id,
				'category_name'  => null === $category ? '' : $category['name'],
				'category_color' => null === $category ? '' : $category['color'],
				'staff'          => $staff_names,
			);
		}

		/**
		 * Vitrinde gösterilecek hizmet listesini değiştirir.
		 *
		 * @param array<int, array<string, mixed>> $items  Hizmetler.
		 * @param array<string, mixed>             $config Yapılandırma.
		 */
		return apply_filters( 'kfr_services_module_items', $items, $config );
	}

	/**
	 * Kategori filtresinin eşleşip eşleşmediğini denetler.
	 *
	 * Virgülle ayrılmış çoklu değer, slug, ad veya kimlik kabul edilir.
	 *
	 * @param string                         $filter      Filtre metni.
	 * @param int                            $category_id Hizmetin kategorisi.
	 * @param array<int, array<string, string>> $map       Kategori haritası.
	 * @return bool
	 */
	private function matches_category( string $filter, int $category_id, array $map ): bool {
		$category = $map[ $category_id ] ?? null;

		if ( null === $category ) {
			return false;
		}

		foreach ( explode( ',', $filter ) as $needle ) {
			$needle = trim( $needle );

			if ( '' === $needle ) {
				continue;
			}

			if ( ctype_digit( $needle ) && (int) $needle === $category_id ) {
				return true;
			}

			// Türkçe karakterler için hem slug hem de ad karşılaştırılır.
			if ( sanitize_title( $needle ) === $category['slug'] ) {
				return true;
			}

			if ( 0 === strcasecmp( $needle, $category['name'] ) ) {
				return true;
			}

			if ( sanitize_title( $needle ) === sanitize_title( $category['name'] ) ) {
				return true;
			}
		}

		return false;
	}
}
