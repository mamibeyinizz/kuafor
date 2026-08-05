<?php
/**
 * Personel yönetimi ekranı.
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
use KuaforRandevu\Support\DateTimeHelper;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Personel kartları, yetkili hizmetler, haftalık mesai ve izin günleri.
 */
final class StaffPage extends AbstractPage {

	/**
	 * Gerekli yetki.
	 *
	 * @return string
	 */
	public function capability(): string {
		return Capabilities::MANAGE_STAFF;
	}

	/**
	 * Şablon adı.
	 *
	 * @return string
	 */
	protected function template(): string {
		return 'admin/staff';
	}

	/**
	 * Görünüm verisi.
	 *
	 * @return array<string, mixed>
	 */
	protected function view_data(): array {
		/** @var StaffRepository $staff */
		$staff = $this->container->get( StaffRepository::class );
		/** @var ServiceRepository $services */
		$services = $this->container->get( ServiceRepository::class );
		/** @var CategoryRepository $categories */
		$categories = $this->container->get( CategoryRepository::class );
		/** @var SettingsService $settings */
		$settings = $this->container->get( SettingsService::class );

		$branch_id = $settings->branch_id();

		// Hizmetleri kategoriye göre gruplayarak checkbox listesini hazırla.
		$grouped = array();

		foreach ( $services->get_with_category( $branch_id ) as $service ) {
			$key = (string) ( $service['category_name'] ?? __( 'Kategorisiz', 'kuafor-randevu' ) );

			if ( ! isset( $grouped[ $key ] ) ) {
				$grouped[ $key ] = array();
			}

			$grouped[ $key ][] = $service;
		}

		return array(
			'staff'            => $staff->all( array( 'branch_id' => $branch_id ), 'sort_order', 'ASC' ),
			'grouped_services' => $grouped,
			'categories'       => $categories->get_all_with_counts( $branch_id ),
			'day_names'        => DateTimeHelper::day_names(),
			'repository'       => $staff,
		);
	}
}
