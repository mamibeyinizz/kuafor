<?php
/**
 * Randevu listesi ekranı.
 *
 * @package KuaforRandevu\Admin\Pages
 */

declare( strict_types = 1 );

namespace KuaforRandevu\Admin\Pages;

use KuaforRandevu\Core\Capabilities;
use KuaforRandevu\Models\Appointment;
use KuaforRandevu\Repositories\AppointmentRepository;
use KuaforRandevu\Repositories\ServiceRepository;
use KuaforRandevu\Repositories\StaffRepository;
use KuaforRandevu\Services\SettingsService;
use KuaforRandevu\Support\Sanitizer;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Filtrelenebilir randevu listesi ve hızlı işlem butonları.
 */
final class AppointmentsPage extends AbstractPage {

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
		return 'admin/appointments';
	}

	/**
	 * Görünüm verisi.
	 *
	 * @return array<string, mixed>
	 */
	protected function view_data(): array {
		/** @var AppointmentRepository $appointments */
		$appointments = $this->container->get( AppointmentRepository::class );
		/** @var StaffRepository $staff */
		$staff = $this->container->get( StaffRepository::class );
		/** @var ServiceRepository $services */
		$services = $this->container->get( ServiceRepository::class );
		/** @var SettingsService $settings */
		$settings = $this->container->get( SettingsService::class );

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Salt okunur filtreler.
		$query = $_GET;

		$filters = array(
			'status'     => Sanitizer::enum( $query, 'status', Appointment::statuses(), '' ),
			'staff_id'   => $this->query_int( 'staff_id' ),
			'service_id' => $this->query_int( 'service_id' ),
			'date_from'  => Sanitizer::date( $query, 'date_from' ),
			'date_to'    => Sanitizer::date( $query, 'date_to' ),
			'search'     => $this->query( 's' ),
			'page'       => max( 1, $this->query_int( 'paged', 1 ) ),
			'per_page'   => 20,
		);

		$branch_id = $settings->branch_id();

		return array(
			'filters'   => $filters,
			'result'    => $appointments->search( $filters ),
			'counts'    => $appointments->count_by_status(),
			'staff'     => $staff->get_active( $branch_id ),
			'services'  => $services->get_active( $branch_id ),
			'statuses'  => \KuaforRandevu\Support\Formatter::status_labels(),
		);
	}
}
