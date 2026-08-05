<?php
/**
 * Gösterge paneli ekranı.
 *
 * @package KuaforRandevu\Admin\Pages
 */

declare( strict_types = 1 );

namespace KuaforRandevu\Admin\Pages;

use KuaforRandevu\Core\Capabilities;
use KuaforRandevu\Repositories\AppointmentRepository;
use KuaforRandevu\Repositories\ServiceRepository;
use KuaforRandevu\Services\ReportService;
use KuaforRandevu\Services\SettingsService;
use KuaforRandevu\Support\DateTimeHelper;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Bugünkü randevular, bekleyen onaylar, doluluk oranı ve son randevular.
 */
final class DashboardPage extends AbstractPage {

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
		return 'admin/dashboard';
	}

	/**
	 * Görünüm verisi.
	 *
	 * @return array<string, mixed>
	 */
	protected function view_data(): array {
		/** @var ReportService $reports */
		$reports = $this->container->get( ReportService::class );
		/** @var AppointmentRepository $appointments */
		$appointments = $this->container->get( AppointmentRepository::class );
		/** @var ServiceRepository $services */
		$services = $this->container->get( ServiceRepository::class );
		/** @var SettingsService $settings */
		$settings = $this->container->get( SettingsService::class );

		$today = DateTimeHelper::today();

		return array(
			'stats'      => $reports->get_dashboard_stats(),
			'trend'      => $reports->get_daily_trend( 7 ),
			'recent'     => $appointments->get_recent( 8 ),
			'today'      => $appointments->get_day_schedule( $today ),
			'upcoming'   => $appointments->get_upcoming( 7, 6 ),
			'popular'    => $services->get_popular(
				DateTimeHelper::now()->modify( '-30 days' )->format( DateTimeHelper::DATE_FORMAT ),
				$today,
				5
			),
			'setup_done' => $settings->is_setup_completed(),
			'today_date' => $today,
		);
	}
}
