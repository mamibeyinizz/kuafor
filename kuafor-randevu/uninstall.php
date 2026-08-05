<?php
/**
 * Eklenti kaldırma işlemleri.
 *
 * Bu dosya YALNIZCA kullanıcı eklentiyi WordPress panelinden sildiğinde
 * çalışır (deaktivasyonda değil).
 *
 * VERİ KORUMASI: Randevu ve müşteri verileri varsayılan olarak SİLİNMEZ.
 * Bir salonun yıllara yayılan müşteri geçmişini yanlışlıkla kaybetmesi
 * kabul edilemez bir risktir. Verilerin de silinmesi için siteye şu
 * sabitin eklenmesi gerekir:
 *
 *     define( 'KFR_REMOVE_ALL_DATA', true );
 *
 * @package KuaforRandevu
 */

declare( strict_types = 1 );

// WordPress tarafından çağrılmadıysa çık.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Tek bir sitedeki eklenti verilerini temizler.
 *
 * @return void
 */
function kfr_uninstall_site(): void {
	global $wpdb;

	// Zamanlanmış görevleri her durumda temizle.
	$timestamp = wp_next_scheduled( 'kfr_daily_maintenance' );

	while ( false !== $timestamp ) {
		wp_unschedule_event( $timestamp, 'kfr_daily_maintenance' );
		$timestamp = wp_next_scheduled( 'kfr_daily_maintenance' );
	}

	// Geçici (transient) kayıtları temizle — hız sınırı sayaçları vb.
	// phpcs:disable WordPress.DB.DirectDatabaseQuery
	$wpdb->query(
		"DELETE FROM {$wpdb->options}
		WHERE option_name LIKE '_transient_kfr_%'
		   OR option_name LIKE '_transient_timeout_kfr_%'"
	);
	// phpcs:enable

	// Kullanıcı açıkça istemediyse veriye dokunma.
	if ( ! defined( 'KFR_REMOVE_ALL_DATA' ) || ! KFR_REMOVE_ALL_DATA ) {
		return;
	}

	// Tablolar — bağımlılık sırası tersten silinir.
	$tables = array(
		'notifications',
		'appointment_logs',
		'appointment_items',
		'appointments',
		'customer_notes',
		'customers',
		'holidays',
		'staff_timeoff',
		'staff_schedules',
		'staff_services',
		'staff',
		'services',
		'categories',
		'branches',
	);

	foreach ( $tables as $suffix ) {
		$table = $wpdb->prefix . 'kfr_' . $suffix;

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery -- Tablo adı dahili sabitlerden üretiliyor.
		$wpdb->query( "DROP TABLE IF EXISTS {$table}" );
	}

	// Seçenekler.
	foreach ( array( 'kfr_settings', 'kfr_version', 'kfr_db_version', 'kfr_setup_completed', 'kfr_activation_redirect' ) as $option ) {
		delete_option( $option );
	}

	// Özel roller ve yetkiler.
	$capabilities = array(
		'kfr_manage_appointments',
		'kfr_manage_services',
		'kfr_manage_staff',
		'kfr_manage_customers',
		'kfr_view_customer_notes',
		'kfr_view_reports',
		'kfr_manage_settings',
	);

	$admin = get_role( 'administrator' );

	if ( $admin instanceof WP_Role ) {
		foreach ( $capabilities as $capability ) {
			$admin->remove_cap( $capability );
		}
	}

	remove_role( 'kfr_salon_manager' );
	remove_role( 'kfr_receptionist' );
}

// Çoklu site kurulumlarında her siteyi ayrı ayrı temizle.
if ( is_multisite() ) {
	$kfr_sites = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);

	foreach ( $kfr_sites as $kfr_site_id ) {
		switch_to_blog( (int) $kfr_site_id );
		kfr_uninstall_site();
		restore_current_blog();
	}
} else {
	kfr_uninstall_site();
}
