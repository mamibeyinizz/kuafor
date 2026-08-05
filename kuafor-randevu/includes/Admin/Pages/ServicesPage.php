<?php
/**
 * Hizmet ve kategori yönetimi ekranı.
 *
 * @package KuaforRandevu\Admin\Pages
 */

declare( strict_types = 1 );

namespace KuaforRandevu\Admin\Pages;

use KuaforRandevu\Core\Capabilities;
use KuaforRandevu\Repositories\CategoryRepository;
use KuaforRandevu\Repositories\ServiceRepository;
use KuaforRandevu\Repositories\StaffRepository;
use KuaforRandevu\Services\SettingsService;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Solda kategoriler, sağda seçili kategorinin hizmetleri.
 */
final class ServicesPage extends AbstractPage {

	/**
	 * Gerekli yetki.
	 *
	 * @return string
	 */
	public function capability(): string {
		return Capabilities::MANAGE_SERVICES;
	}

	/**
	 * Şablon adı.
	 *
	 * @return string
	 */
	protected function template(): string {
		return 'admin/services';
	}

	/**
	 * Görünüm verisi.
	 *
	 * @return array<string, mixed>
	 */
	protected function view_data(): array {
		/** @var CategoryRepository $categories */
		$categories = $this->container->get( CategoryRepository::class );
		/** @var ServiceRepository $services */
		$services = $this->container->get( ServiceRepository::class );
		/** @var StaffRepository $staff */
		$staff = $this->container->get( StaffRepository::class );
		/** @var SettingsService $settings */
		$settings = $this->container->get( SettingsService::class );

		$branch_id  = $settings->branch_id();
		$all_staff  = $staff->get_active( $branch_id );
		$staff_map  = array();

		// Hangi personelin hangi hizmeti verdiğini önden yükle (N+1 önlenir).
		foreach ( $all_staff as $member ) {
			foreach ( $staff->get_service_ids( $member->id() ) as $service_id ) {
				$staff_map[ $service_id ][] = $member->id();
			}
		}

		return array(
			'categories' => $categories->get_all_with_counts( $branch_id ),
			'services'   => $services->get_with_category( $branch_id ),
			'staff'      => $all_staff,
			'staff_map'  => $staff_map,
			'active_category' => $this->query_int( 'category' ),
		);
	}
}
