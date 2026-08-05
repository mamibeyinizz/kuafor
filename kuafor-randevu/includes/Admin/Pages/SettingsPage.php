<?php
/**
 * Ayarlar ekranı.
 *
 * @package KuaforRandevu\Admin\Pages
 */

declare( strict_types = 1 );

namespace KuaforRandevu\Admin\Pages;

use KuaforRandevu\Core\Capabilities;
use KuaforRandevu\Notifications\NotificationManager;
use KuaforRandevu\Repositories\BranchRepository;
use KuaforRandevu\Repositories\HolidayRepository;
use KuaforRandevu\Services\SettingsService;
use KuaforRandevu\Support\DateTimeHelper;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * İşletme, randevu kuralları, sihirbaz ve bildirim ayarları.
 */
final class SettingsPage extends AbstractPage {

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
		return 'admin/settings';
	}

	/**
	 * Görünüm verisi.
	 *
	 * @return array<string, mixed>
	 */
	protected function view_data(): array {
		/** @var SettingsService $settings */
		$settings = $this->container->get( SettingsService::class );
		/** @var BranchRepository $branches */
		$branches = $this->container->get( BranchRepository::class );
		/** @var HolidayRepository $holidays */
		$holidays = $this->container->get( HolidayRepository::class );
		/** @var NotificationManager $notifications */
		$notifications = $this->container->get( NotificationManager::class );

		$branch_id = $settings->branch_id();
		$tabs      = array( 'business', 'booking', 'wizard', 'notify', 'advanced' );
		$active    = $this->query( 'tab', 'business' );

		return array(
			'settings'  => $settings->all(),
			'branch'    => $branches->get_or_default( $branch_id ),
			'holidays'  => $holidays->all( array( 'branch_id' => $branch_id ), 'date', 'ASC' ),
			'channels'  => $notifications->get_channels(),
			'manager'   => $notifications,
			'day_names' => DateTimeHelper::day_names(),
			'tabs'      => $tabs,
			'active_tab' => in_array( $active, $tabs, true ) ? $active : 'business',
			'pages'     => get_pages( array( 'post_status' => 'publish' ) ),
		);
	}
}
