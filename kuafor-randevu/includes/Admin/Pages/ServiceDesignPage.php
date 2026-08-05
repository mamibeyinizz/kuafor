<?php
/**
 * Hizmet tasarımı ekranı.
 *
 * @package KuaforRandevu\Admin\Pages
 */

declare( strict_types = 1 );

namespace KuaforRandevu\Admin\Pages;

use KuaforRandevu\Core\Capabilities;
use KuaforRandevu\Frontend\ServicesShortcode;
use KuaforRandevu\Repositories\CategoryRepository;
use KuaforRandevu\Services\SettingsService;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * [krs_services] vitrininin şablonunu ve tüm görünüm ayarlarını yönetir.
 */
final class ServiceDesignPage extends AbstractPage {

	/**
	 * Gerekli yetki.
	 *
	 * @return string
	 */
	public function capability(): string {
		return Capabilities::MANAGE_SETTINGS;
	}

	/**
	 * Şablon adı.
	 *
	 * @return string
	 */
	protected function template(): string {
		return 'admin/service-design';
	}

	/**
	 * Görünüm verisi.
	 *
	 * @return array<string, mixed>
	 */
	protected function view_data(): array {
		/** @var SettingsService $settings */
		$settings = $this->container->get( SettingsService::class );
		/** @var CategoryRepository $categories */
		$categories = $this->container->get( CategoryRepository::class );

		$module = (array) $settings->get( 'services_module', array() );

		return array(
			'module'     => $module,
			'templates'  => ServicesShortcode::template_catalog(),
			'categories' => $categories->get_all_with_counts( $settings->branch_id() ),
			'pages'      => get_pages( array( 'post_status' => 'publish' ) ),
		);
	}
}
