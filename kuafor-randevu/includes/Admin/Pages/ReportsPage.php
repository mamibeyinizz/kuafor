<?php
/**
 * Raporlar ekranı.
 *
 * @package KuaforRandevu\Admin\Pages
 */

declare( strict_types = 1 );

namespace KuaforRandevu\Admin\Pages;

use KuaforRandevu\Core\Capabilities;
use KuaforRandevu\Services\ReportService;
use KuaforRandevu\Support\DateTimeHelper;
use KuaforRandevu\Support\Sanitizer;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Tarih aralığı bazlı performans ve ciro raporları.
 */
final class ReportsPage extends AbstractPage {

	/**
	 * Gerekli yetki.
	 *
	 * @return string
	 */
	public function capability(): string {
		return Capabilities::VIEW_REPORTS;
	}

	/**
	 * Şablon adı.
	 *
	 * @return string
	 */
	protected function template(): string {
		return 'admin/reports';
	}

	/**
	 * Görünüm verisi.
	 *
	 * @return array<string, mixed>
	 */
	protected function view_data(): array {
		/** @var ReportService $reports */
		$reports = $this->container->get( ReportService::class );

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Salt okunur filtre.
		$query = $_GET;

		$from = Sanitizer::date( $query, 'from' );
		$to   = Sanitizer::date( $query, 'to' );

		if ( '' === $from ) {
			$from = DateTimeHelper::now()->modify( '-29 days' )->format( DateTimeHelper::DATE_FORMAT );
		}

		if ( '' === $to || $to < $from ) {
			$to = DateTimeHelper::today();
		}

		return array(
			'from'      => $from,
			'to'        => $to,
			'report'    => $reports->get_report( $from, $to ),
			'trend'     => $reports->get_daily_trend( 30 ),
			'day_names' => DateTimeHelper::short_day_names(),
		);
	}
}
