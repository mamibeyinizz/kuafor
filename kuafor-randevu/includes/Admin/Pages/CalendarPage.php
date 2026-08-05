<?php
/**
 * Takvim ekranı.
 *
 * @package KuaforRandevu\Admin\Pages
 */

declare( strict_types = 1 );

namespace KuaforRandevu\Admin\Pages;

use KuaforRandevu\Core\Capabilities;
use KuaforRandevu\Repositories\ServiceRepository;
use KuaforRandevu\Repositories\StaffRepository;
use KuaforRandevu\Services\SettingsService;
use KuaforRandevu\Support\DateTimeHelper;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Gün / hafta / ay görünümlü takvim.
 *
 * Takvim tamamen istemci tarafında (assets/js/calendar.js) çizilir;
 * bu sayfa yalnızca kabuğu ve filtre verilerini sağlar.
 */
final class CalendarPage extends AbstractPage {

	/**
	 * Gerekli yetki.
	 *
	 * @return string
	 */
	public function capability(): string {
		return Capabilities::MANAGE_APPOINTMENTS;
	}

	/**
	 * Şablon adı.
	 *
	 * @return string
	 */
	protected function template(): string {
		return 'admin/calendar';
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
		/** @var SettingsService $settings */
		$settings = $this->container->get( SettingsService::class );

		$branch_id = $settings->branch_id();

		return array(
			'staff'    => $staff->get_active( $branch_id ),
			'services' => $services->get_with_category( $branch_id ),
			'today'    => DateTimeHelper::today(),
			'view'     => in_array( $this->query( 'view' ), array( 'day', 'week', 'month' ), true )
				? $this->query( 'view' )
				: 'week',
		);
	}
}
