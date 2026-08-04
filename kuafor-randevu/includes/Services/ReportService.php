<?php
/**
 * Rapor ve gösterge paneli metrikleri.
 *
 * @package KuaforRandevu\Services
 */

declare( strict_types = 1 );

namespace KuaforRandevu\Services;

use KuaforRandevu\Core\Installer;
use KuaforRandevu\Models\Appointment;
use KuaforRandevu\Repositories\AppointmentRepository;
use KuaforRandevu\Repositories\CustomerRepository;
use KuaforRandevu\Repositories\NotificationRepository;
use KuaforRandevu\Repositories\ServiceRepository;
use KuaforRandevu\Support\DateTimeHelper;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Gösterge paneli kartları ve rapor sorguları.
 */
final class ReportService {

	/**
	 * Randevu deposu.
	 *
	 * @var AppointmentRepository
	 */
	private AppointmentRepository $appointments;

	/**
	 * Müşteri deposu.
	 *
	 * @var CustomerRepository
	 */
	private CustomerRepository $customers;

	/**
	 * Hizmet deposu.
	 *
	 * @var ServiceRepository
	 */
	private ServiceRepository $services;

	/**
	 * Bildirim deposu.
	 *
	 * @var NotificationRepository
	 */
	private NotificationRepository $notifications;

	/**
	 * Müsaitlik servisi.
	 *
	 * @var AvailabilityService
	 */
	private AvailabilityService $availability;

	/**
	 * Kurucu.
	 *
	 * @param AppointmentRepository  $appointments  Randevu deposu.
	 * @param CustomerRepository     $customers     Müşteri deposu.
	 * @param ServiceRepository      $services      Hizmet deposu.
	 * @param NotificationRepository $notifications Bildirim deposu.
	 * @param AvailabilityService    $availability  Müsaitlik servisi.
	 */
	public function __construct(
		AppointmentRepository $appointments,
		CustomerRepository $customers,
		ServiceRepository $services,
		NotificationRepository $notifications,
		AvailabilityService $availability
	) {
		$this->appointments  = $appointments;
		$this->customers     = $customers;
		$this->services      = $services;
		$this->notifications = $notifications;
		$this->availability  = $availability;
	}

	/**
	 * Gösterge paneli kart metriklerini döndürür.
	 *
	 * @return array<string, mixed>
	 */
	public function get_dashboard_stats(): array {
		$today     = DateTimeHelper::today();
		$occupancy = $this->availability->get_occupancy( $today );

		$week_end = DateTimeHelper::now()->modify( '+7 days' )->format( DateTimeHelper::DATE_FORMAT );

		$stats = array(
			'today_total' => $this->appointments->count( array( 'appointment_date' => $today ) ),

			'today_confirmed' => $this->appointments->count(
				array(
					'appointment_date' => $today,
					'status'           => Appointment::STATUS_CONFIRMED,
				)
			),

			'pending' => $this->appointments->count_pending(),

			'upcoming' => count( $this->appointments->get_upcoming( 7, 500 ) ),

			'occupancy_rate'     => $occupancy['rate'],
			'occupancy_busy'     => $occupancy['busy'],
			'occupancy_capacity' => $occupancy['capacity'],

			'today_revenue' => $this->appointments->sum_revenue(
				$today,
				$today,
				array( Appointment::STATUS_COMPLETED, Appointment::STATUS_CONFIRMED )
			),

			'month_revenue' => $this->appointments->sum_revenue(
				substr( $today, 0, 7 ) . '-01',
				$today,
				array( Appointment::STATUS_COMPLETED )
			),

			'total_customers' => $this->customers->count(),

			'unread_notifications' => $this->notifications->count_unread(),

			'week_end' => $week_end,
		);

		/**
		 * Gösterge paneli kartlarını değiştirir.
		 *
		 * @param array<string, mixed> $stats Metrikler.
		 */
		return apply_filters( 'kfr_dashboard_cards', $stats );
	}

	/**
	 * Son N günün randevu sayısı (grafik verisi).
	 *
	 * @param int $days Gün sayısı.
	 * @return array<int, array{date: string, label: string, total: int, revenue: float}>
	 */
	public function get_daily_trend( int $days = 7 ): array {
		global $wpdb;

		$days  = max( 1, min( 90, $days ) );
		$table = Installer::table( 'appointments' );

		$end   = DateTimeHelper::today();
		$start = DateTimeHelper::now()->modify( '-' . ( $days - 1 ) . ' days' )->format( DateTimeHelper::DATE_FORMAT );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT appointment_date, COUNT(*) AS total, SUM(price) AS revenue
				FROM {$table}
				WHERE appointment_date BETWEEN %s AND %s
				  AND status NOT IN ('cancelled', 'rejected')
				GROUP BY appointment_date",
				$start,
				$end
			),
			ARRAY_A
		);
		// phpcs:enable

		$indexed = array();

		foreach ( (array) $rows as $row ) {
			$indexed[ (string) $row['appointment_date'] ] = array(
				'total'   => (int) $row['total'],
				'revenue' => (float) $row['revenue'],
			);
		}

		$short_days = DateTimeHelper::short_day_names();
		$trend      = array();

		for ( $i = $days - 1; $i >= 0; $i-- ) {
			$date = DateTimeHelper::now()->modify( '-' . $i . ' days' );
			$key  = $date->format( DateTimeHelper::DATE_FORMAT );

			$trend[] = array(
				'date'    => $key,
				'label'   => $short_days[ (int) $date->format( 'w' ) ] ?? '',
				'day'     => (int) $date->format( 'j' ),
				'total'   => (int) ( $indexed[ $key ]['total'] ?? 0 ),
				'revenue' => (float) ( $indexed[ $key ]['revenue'] ?? 0 ),
			);
		}

		return $trend;
	}

	/**
	 * Tarih aralığı için tam rapor üretir.
	 *
	 * @param string $from Başlangıç (Y-m-d).
	 * @param string $to   Bitiş (Y-m-d).
	 * @return array<string, mixed>
	 */
	public function get_report( string $from, string $to ): array {
		$statuses = $this->appointments->count_by_status( $from, $to );
		$total    = array_sum( $statuses );

		$completed = (int) ( $statuses[ Appointment::STATUS_COMPLETED ] ?? 0 );
		$no_show   = (int) ( $statuses[ Appointment::STATUS_NO_SHOW ] ?? 0 );
		$cancelled = (int) ( $statuses[ Appointment::STATUS_CANCELLED ] ?? 0 )
			+ (int) ( $statuses[ Appointment::STATUS_REJECTED ] ?? 0 );

		$report = array(
			'range'    => array(
				'from' => $from,
				'to'   => $to,
			),
			'totals'   => array(
				'appointments'   => $total,
				'completed'      => $completed,
				'cancelled'      => $cancelled,
				'no_show'        => $no_show,
				'revenue'        => $this->appointments->sum_revenue( $from, $to ),
				'no_show_rate'   => $total > 0 ? round( ( $no_show / $total ) * 100, 1 ) : 0.0,
				'cancel_rate'    => $total > 0 ? round( ( $cancelled / $total ) * 100, 1 ) : 0.0,
				'completion_rate' => $total > 0 ? round( ( $completed / $total ) * 100, 1 ) : 0.0,
			),
			'statuses' => $statuses,
			'staff'    => $this->get_staff_performance( $from, $to ),
			'services' => $this->services->get_popular( $from, $to, 10 ),
			'customers' => $this->customers->count_new_vs_returning( $from, $to ),
			'peak'     => $this->get_peak_hours( $from, $to ),
		);

		/**
		 * Rapor metriklerini değiştirir.
		 *
		 * @param array<string, mixed> $report Rapor.
		 * @param string               $from   Başlangıç.
		 * @param string               $to     Bitiş.
		 */
		return apply_filters( 'kfr_report_metrics', $report, $from, $to );
	}

	/**
	 * Personel performansı.
	 *
	 * @param string $from Başlangıç.
	 * @param string $to   Bitiş.
	 * @return array<int, array<string, mixed>>
	 */
	public function get_staff_performance( string $from, string $to ): array {
		global $wpdb;

		$appointments = Installer::table( 'appointments' );
		$staff        = Installer::table( 'staff' );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT a.staff_id,
					CONCAT(s.first_name, ' ', s.last_name) AS staff_name,
					s.color,
					COUNT(*) AS total,
					SUM(CASE WHEN a.status = 'completed' THEN 1 ELSE 0 END) AS completed,
					SUM(CASE WHEN a.status = 'no_show' THEN 1 ELSE 0 END) AS no_show,
					SUM(CASE WHEN a.status = 'completed' THEN a.price ELSE 0 END) AS revenue,
					SUM(CASE WHEN a.status = 'completed' THEN a.duration ELSE 0 END) AS minutes
				FROM {$appointments} a
				LEFT JOIN {$staff} s ON s.id = a.staff_id
				WHERE a.appointment_date BETWEEN %s AND %s
				  AND a.status NOT IN ('cancelled', 'rejected')
				GROUP BY a.staff_id, staff_name, s.color
				ORDER BY revenue DESC",
				$from,
				$to
			),
			ARRAY_A
		);
		// phpcs:enable

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * En yoğun saat ve günler (ısı haritası verisi).
	 *
	 * @param string $from Başlangıç.
	 * @param string $to   Bitiş.
	 * @return array{hours: array<int, int>, days: array<int, int>}
	 */
	public function get_peak_hours( string $from, string $to ): array {
		global $wpdb;

		$table = Installer::table( 'appointments' );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT HOUR(start_time) AS hour, DAYOFWEEK(appointment_date) - 1 AS day, COUNT(*) AS total
				FROM {$table}
				WHERE appointment_date BETWEEN %s AND %s
				  AND status NOT IN ('cancelled', 'rejected')
				GROUP BY hour, day",
				$from,
				$to
			),
			ARRAY_A
		);
		// phpcs:enable

		$hours = array_fill( 0, 24, 0 );
		$days  = array_fill( 0, 7, 0 );

		foreach ( (array) $rows as $row ) {
			$hour = (int) $row['hour'];
			$day  = (int) $row['day'];

			if ( isset( $hours[ $hour ] ) ) {
				$hours[ $hour ] += (int) $row['total'];
			}

			if ( isset( $days[ $day ] ) ) {
				$days[ $day ] += (int) $row['total'];
			}
		}

		return array(
			'hours' => $hours,
			'days'  => $days,
		);
	}

	/**
	 * Randevuları CSV olarak dışa aktarır.
	 *
	 * @param string $from Başlangıç.
	 * @param string $to   Bitiş.
	 * @return string CSV içeriği.
	 */
	public function export_csv( string $from, string $to ): string {
		$result = $this->appointments->search(
			array(
				'date_from' => $from,
				'date_to'   => $to,
				'per_page'  => 5000,
				'order_by'  => 'start_datetime',
				'order'     => 'ASC',
			)
		);

		$headers = array(
			__( 'Takip Kodu', 'kuafor-randevu' ),
			__( 'Tarih', 'kuafor-randevu' ),
			__( 'Saat', 'kuafor-randevu' ),
			__( 'Müşteri', 'kuafor-randevu' ),
			__( 'Telefon', 'kuafor-randevu' ),
			__( 'Hizmet', 'kuafor-randevu' ),
			__( 'Personel', 'kuafor-randevu' ),
			__( 'Süre (dk)', 'kuafor-randevu' ),
			__( 'Ücret', 'kuafor-randevu' ),
			__( 'Durum', 'kuafor-randevu' ),
			__( 'Kaynak', 'kuafor-randevu' ),
			__( 'Oluşturulma', 'kuafor-randevu' ),
		);

		$handle = fopen( 'php://temp', 'r+' );

		if ( false === $handle ) {
			return '';
		}

		// Excel'in UTF-8 Türkçe karakterleri doğru okuması için BOM.
		fwrite( $handle, "\xEF\xBB\xBF" );
		fputcsv( $handle, $headers, ';' );

		foreach ( $result['items'] as $row ) {
			fputcsv(
				$handle,
				array(
					(string) ( $row['reference_code'] ?? '' ),
					(string) ( $row['appointment_date'] ?? '' ),
					substr( (string) ( $row['start_time'] ?? '' ), 0, 5 ),
					trim( (string) ( $row['customer_first_name'] ?? '' ) . ' ' . (string) ( $row['customer_last_name'] ?? '' ) ),
					(string) ( $row['customer_phone'] ?? '' ),
					(string) ( $row['service_name'] ?? '' ),
					(string) ( $row['staff_name'] ?? '' ),
					(string) ( $row['duration'] ?? '' ),
					(string) ( $row['price'] ?? '' ),
					\KuaforRandevu\Support\Formatter::status_label( (string) ( $row['status'] ?? '' ) ),
					(string) ( $row['source'] ?? '' ),
					(string) ( $row['created_at'] ?? '' ),
				),
				';'
			);
		}

		rewind( $handle );
		$csv = (string) stream_get_contents( $handle );
		fclose( $handle );

		return $csv;
	}
}
