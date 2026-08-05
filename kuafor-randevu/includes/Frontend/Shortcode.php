<?php
/**
 * [kuafor_randevu] kısa kodu.
 *
 * @package KuaforRandevu\Frontend
 */

declare( strict_types = 1 );

namespace KuaforRandevu\Frontend;

use KuaforRandevu\Core\Assets;
use KuaforRandevu\Core\Container;
use KuaforRandevu\Repositories\BranchRepository;
use KuaforRandevu\Repositories\CategoryRepository;
use KuaforRandevu\Repositories\ServiceRepository;
use KuaforRandevu\Repositories\StaffRepository;
use KuaforRandevu\Services\AvailabilityService;
use KuaforRandevu\Services\SettingsService;
use KuaforRandevu\Support\Template;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Randevu sihirbazını herhangi bir sayfaya gömer.
 *
 * Tek kısa kod kullanılır; Elementor widget'ı da aynı render metodunu
 * çağırır, böylece iki ayrı kod yolu bakımı gerekmez.
 */
final class Shortcode {

	/** Kısa kod etiketi. */
	public const TAG = 'kuafor_randevu';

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
	 * Varsayılan öznitelikler.
	 *
	 * @return array<string, string>
	 */
	public static function defaults(): array {
		return array(
			'branch'      => '0',
			'category'    => '0',
			'service'     => '0',
			'staff'       => '0',
			'hide_prices' => 'no',
			'hide_staff'  => 'no',
			'theme'       => '',
			'accent'      => '',
			'title'       => 'yes',
			'heading'     => '',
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
		$assets->enqueue_frontend();

		/** @var SettingsService $settings */
		$settings = $this->container->get( SettingsService::class );
		/** @var BranchRepository $branches */
		$branches = $this->container->get( BranchRepository::class );
		/** @var AvailabilityService $availability */
		$availability = $this->container->get( AvailabilityService::class );

		$branch_id = absint( $atts['branch'] );
		$branch_id = $branch_id > 0 ? $branch_id : $settings->branch_id();

		// Ön seçimler: belirtilen adımlar atlanır.
		$preselect = array(
			'category' => absint( $atts['category'] ),
			'service'  => absint( $atts['service'] ),
			'staff'    => absint( $atts['staff'] ),
		);

		$show_prices = ( 'yes' !== strtolower( (string) $atts['hide_prices'] ) )
			&& $settings->get_bool( 'wizard.show_prices', true );

		$show_staff = ( 'yes' !== strtolower( (string) $atts['hide_staff'] ) )
			&& $settings->get_bool( 'wizard.show_staff_step', true )
			&& $preselect['staff'] <= 0;

		$theme = in_array( strtolower( (string) $atts['theme'] ), array( 'light', 'dark' ), true )
			? strtolower( (string) $atts['theme'] )
			: (string) $settings->get( 'wizard.theme', 'light' );

		$accent = sanitize_hex_color( (string) $atts['accent'] );
		$accent = ( null === $accent || '' === $accent )
			? (string) $settings->get( 'wizard.primary_color', '#c2185b' )
			: $accent;

		$context = array(
			'instance_id'  => 'kfr-wizard-' . wp_generate_password( 6, false, false ),
			'branch'       => $branches->get_or_default( $branch_id ),
			'branch_id'    => $branch_id,
			'preselect'    => $preselect,
			'steps'        => $this->build_steps( $preselect, $show_staff ),
			'show_prices'  => $show_prices,
			'show_staff'   => $show_staff,
			'show_title'   => ( 'no' !== strtolower( (string) $atts['title'] ) ),
			'heading'      => (string) $atts['heading'],
			'theme'        => $theme,
			'accent'       => $accent,
			'accent_dark'  => $this->darken( $accent, 12 ),
			'secondary'    => (string) $settings->get( 'wizard.accent_color', '#7c3aed' ),
			'radius'       => $settings->get_int( 'wizard.radius', 16 ),
			'kvkk_text'    => $settings->kvkk_text(),
			'require_email' => $settings->get_bool( 'wizard.require_email', false ),
			'require_kvkk' => $settings->get_bool( 'wizard.terms_required', true ),
			'min_date'     => $availability->get_min_date(),
			'max_date'     => $availability->get_max_date(),
			'bootstrap'    => $this->build_bootstrap( $preselect, $branch_id ),
		);

		return Template::get( 'frontend/wizard', $context );
	}

	/**
	 * Görüntülenecek adımları belirler.
	 *
	 * Ön seçim yapılan adımlar listeden çıkarılır; müşteri gereksiz
	 * tıklama yapmaz.
	 *
	 * @param array<string, int> $preselect  Ön seçimler.
	 * @param bool               $show_staff Personel adımı gösterilsin mi?
	 * @return array<int, array{key: string, label: string}>
	 */
	private function build_steps( array $preselect, bool $show_staff ): array {
		$steps = array();

		if ( $preselect['category'] <= 0 && $preselect['service'] <= 0 ) {
			$steps[] = array(
				'key'   => 'category',
				'label' => __( 'Kategori', 'kuafor-randevu' ),
			);
		}

		if ( $preselect['service'] <= 0 ) {
			$steps[] = array(
				'key'   => 'service',
				'label' => __( 'Hizmet', 'kuafor-randevu' ),
			);
		}

		if ( $show_staff ) {
			$steps[] = array(
				'key'   => 'staff',
				'label' => __( 'Personel', 'kuafor-randevu' ),
			);
		}

		$steps[] = array(
			'key'   => 'date',
			'label' => __( 'Tarih', 'kuafor-randevu' ),
		);
		$steps[] = array(
			'key'   => 'time',
			'label' => __( 'Saat', 'kuafor-randevu' ),
		);
		$steps[] = array(
			'key'   => 'details',
			'label' => __( 'Bilgiler', 'kuafor-randevu' ),
		);
		$steps[] = array(
			'key'   => 'confirm',
			'label' => __( 'Onay', 'kuafor-randevu' ),
		);

		/**
		 * Sihirbaz adımlarını değiştirir.
		 *
		 * @param array<int, array{key: string, label: string}> $steps     Adımlar.
		 * @param array<string, int>                            $preselect Ön seçimler.
		 */
		return apply_filters( 'kfr_wizard_steps', $steps, $preselect );
	}

	/**
	 * İlk adım verisini sunucu tarafında hazırlar.
	 *
	 * Böylece sihirbaz açılır açılmaz içerik görünür; ilk AJAX isteği
	 * beklenmez (algılanan performans ve SEO için önemlidir).
	 *
	 * @param array<string, int> $preselect Ön seçimler.
	 * @param int                $branch_id Şube kimliği.
	 * @return array<string, mixed>
	 */
	private function build_bootstrap( array $preselect, int $branch_id ): array {
		/** @var CategoryRepository $categories */
		$categories = $this->container->get( CategoryRepository::class );
		/** @var ServiceRepository $services */
		$services = $this->container->get( ServiceRepository::class );
		/** @var StaffRepository $staff */
		$staff = $this->container->get( StaffRepository::class );

		$bootstrap = array(
			'categories' => array(),
			'services'   => array(),
			'staff'      => array(),
		);

		if ( $preselect['service'] > 0 ) {
			foreach ( $staff->get_by_service( $preselect['service'] ) as $member ) {
				$bootstrap['staff'][] = $member->to_public_array();
			}

			$service = $services->find( $preselect['service'] );

			if ( null !== $service ) {
				$bootstrap['services'][] = $service->to_public_array();
			}

			return $bootstrap;
		}

		if ( $preselect['category'] > 0 ) {
			foreach ( $services->get_by_category( $preselect['category'] ) as $service ) {
				if ( empty( $staff->get_by_service( $service->id() ) ) ) {
					continue;
				}

				$bootstrap['services'][] = $service->to_public_array();
			}

			return $bootstrap;
		}

		foreach ( $categories->get_active_with_counts( $branch_id, true ) as $category ) {
			$bootstrap['categories'][] = $category->to_public_array();
		}

		return $bootstrap;
	}

	/**
	 * HEX rengi belirtilen oranda koyulaştırır (hover durumu için).
	 *
	 * @param string $hex     Renk.
	 * @param int    $percent Koyulaştırma yüzdesi.
	 * @return string
	 */
	private function darken( string $hex, int $percent ): string {
		$hex = ltrim( $hex, '#' );

		if ( 3 === strlen( $hex ) ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}

		if ( 6 !== strlen( $hex ) ) {
			return '#' . $hex;
		}

		$factor = max( 0, min( 100, $percent ) ) / 100;
		$out    = '#';

		for ( $i = 0; $i < 3; $i++ ) {
			$value = (int) hexdec( substr( $hex, $i * 2, 2 ) );
			$value = (int) max( 0, round( $value * ( 1 - $factor ) ) );
			$out  .= str_pad( dechex( $value ), 2, '0', STR_PAD_LEFT );
		}

		return $out;
	}
}
