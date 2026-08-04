<?php
/**
 * Veritabanı kurulumu ve şema tanımı.
 *
 * @package KuaforRandevu\Core
 */

declare( strict_types = 1 );

namespace KuaforRandevu\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Tabloları oluşturur, varsayılan verileri ekler.
 *
 * Şema dbDelta ile yönetilir; dbDelta idempotent olduğu için her
 * aktivasyonda güvenle çalıştırılabilir (yalnızca eksikleri ekler).
 */
final class Installer {

	/**
	 * Tablo son eki => oluşturma SQL'i eşleşmesi için kullanılan önek.
	 */
	public const PREFIX = 'kfr_';

	/**
	 * Yönetilen tablo son ekleri.
	 *
	 * @var string[]
	 */
	public const TABLES = array(
		'branches',
		'categories',
		'services',
		'staff',
		'staff_services',
		'staff_schedules',
		'staff_timeoff',
		'holidays',
		'customers',
		'customer_notes',
		'appointments',
		'appointment_items',
		'appointment_logs',
		'notifications',
	);

	/**
	 * Öneki uygulanmış tam tablo adını döndürür.
	 *
	 * @param string $suffix Tablo son eki (örn. "appointments").
	 * @return string
	 */
	public static function table( string $suffix ): string {
		global $wpdb;

		return $wpdb->prefix . self::PREFIX . $suffix;
	}

	/**
	 * Kurulumu çalıştırır.
	 *
	 * @return void
	 */
	public static function install(): void {
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		foreach ( self::get_schema() as $sql ) {
			dbDelta( $sql );
		}

		self::seed();

		update_option( 'kfr_db_version', KFR_VERSION, false );

		/**
		 * Tablolar kurulduktan sonra tetiklenir.
		 *
		 * @param string $version Kurulan sürüm.
		 */
		do_action( 'kfr_installed', KFR_VERSION );
	}

	/**
	 * Tüm tablolar için CREATE TABLE ifadelerini döndürür.
	 *
	 * @return string[]
	 */
	public static function get_schema(): array {
		global $wpdb;

		$charset = $wpdb->get_charset_collate();
		$p       = $wpdb->prefix . self::PREFIX;
		$schema  = array();

		/*
		 * ŞUBELER
		 * Tek şubeli kurulumda id=1 kullanılır. Çok şubeli sürüme geçiş
		 * için yalnızca yeni satır eklemek yeterlidir; tüm diğer tablolar
		 * zaten branch_id taşır.
		 */
		$schema[] = "CREATE TABLE {$p}branches (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			name VARCHAR(191) NOT NULL DEFAULT '',
			slug VARCHAR(191) NOT NULL DEFAULT '',
			phone VARCHAR(32) NOT NULL DEFAULT '',
			whatsapp VARCHAR(32) NOT NULL DEFAULT '',
			email VARCHAR(191) NOT NULL DEFAULT '',
			address TEXT NULL,
			map_url TEXT NULL,
			latitude DECIMAL(10,7) NULL DEFAULT NULL,
			longitude DECIMAL(10,7) NULL DEFAULT NULL,
			logo_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
			timezone VARCHAR(64) NOT NULL DEFAULT '',
			business_hours LONGTEXT NULL,
			is_active TINYINT(1) NOT NULL DEFAULT 1,
			created_at DATETIME NOT NULL DEFAULT '0000-00-00 00:00:00',
			updated_at DATETIME NOT NULL DEFAULT '0000-00-00 00:00:00',
			PRIMARY KEY  (id),
			UNIQUE KEY slug (slug),
			KEY is_active (is_active)
		) {$charset};";

		/* HİZMET KATEGORİLERİ */
		$schema[] = "CREATE TABLE {$p}categories (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			branch_id BIGINT UNSIGNED NOT NULL DEFAULT 1,
			name VARCHAR(191) NOT NULL DEFAULT '',
			slug VARCHAR(191) NOT NULL DEFAULT '',
			description TEXT NULL,
			image_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
			color VARCHAR(7) NOT NULL DEFAULT '#c2185b',
			sort_order INT NOT NULL DEFAULT 0,
			is_active TINYINT(1) NOT NULL DEFAULT 1,
			created_at DATETIME NOT NULL DEFAULT '0000-00-00 00:00:00',
			updated_at DATETIME NOT NULL DEFAULT '0000-00-00 00:00:00',
			PRIMARY KEY  (id),
			KEY branch_active (branch_id,is_active),
			KEY sort_order (sort_order)
		) {$charset};";

		/*
		 * HİZMETLER
		 * buffer_before/after: randevu arası hazırlık-temizlik payı.
		 * capacity: grup hizmetleri için ileriye dönük alan (v1'de her zaman 1).
		 */
		$schema[] = "CREATE TABLE {$p}services (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			branch_id BIGINT UNSIGNED NOT NULL DEFAULT 1,
			category_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
			name VARCHAR(191) NOT NULL DEFAULT '',
			slug VARCHAR(191) NOT NULL DEFAULT '',
			description TEXT NULL,
			duration SMALLINT UNSIGNED NOT NULL DEFAULT 30,
			buffer_before SMALLINT UNSIGNED NOT NULL DEFAULT 0,
			buffer_after SMALLINT UNSIGNED NOT NULL DEFAULT 0,
			price DECIMAL(10,2) NOT NULL DEFAULT 0.00,
			sale_price DECIMAL(10,2) NULL DEFAULT NULL,
			image_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
			color VARCHAR(7) NOT NULL DEFAULT '',
			capacity SMALLINT UNSIGNED NOT NULL DEFAULT 1,
			sort_order INT NOT NULL DEFAULT 0,
			is_active TINYINT(1) NOT NULL DEFAULT 1,
			created_at DATETIME NOT NULL DEFAULT '0000-00-00 00:00:00',
			updated_at DATETIME NOT NULL DEFAULT '0000-00-00 00:00:00',
			PRIMARY KEY  (id),
			KEY category_active (category_id,is_active),
			KEY branch_active (branch_id,is_active),
			KEY sort_order (sort_order)
		) {$charset};";

		/* PERSONELLER */
		$schema[] = "CREATE TABLE {$p}staff (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			branch_id BIGINT UNSIGNED NOT NULL DEFAULT 1,
			user_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
			first_name VARCHAR(100) NOT NULL DEFAULT '',
			last_name VARCHAR(100) NOT NULL DEFAULT '',
			phone VARCHAR(32) NOT NULL DEFAULT '',
			email VARCHAR(191) NOT NULL DEFAULT '',
			title VARCHAR(191) NOT NULL DEFAULT '',
			specialty VARCHAR(191) NOT NULL DEFAULT '',
			bio TEXT NULL,
			photo_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
			color VARCHAR(7) NOT NULL DEFAULT '#7c3aed',
			sort_order INT NOT NULL DEFAULT 0,
			is_active TINYINT(1) NOT NULL DEFAULT 1,
			created_at DATETIME NOT NULL DEFAULT '0000-00-00 00:00:00',
			updated_at DATETIME NOT NULL DEFAULT '0000-00-00 00:00:00',
			PRIMARY KEY  (id),
			KEY branch_active (branch_id,is_active),
			KEY user_id (user_id)
		) {$charset};";

		/*
		 * PERSONEL ↔ HİZMET (çoka-çok)
		 * price_override / duration_override: kıdemli personelin farklı
		 * ücretlendirilmesi sektör standardıdır.
		 */
		$schema[] = "CREATE TABLE {$p}staff_services (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			staff_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
			service_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
			price_override DECIMAL(10,2) NULL DEFAULT NULL,
			duration_override SMALLINT UNSIGNED NULL DEFAULT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY staff_service (staff_id,service_id),
			KEY service_id (service_id)
		) {$charset};";

		/* PERSONEL HAFTALIK MESAİSİ (0 = Pazar ... 6 = Cumartesi) */
		$schema[] = "CREATE TABLE {$p}staff_schedules (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			staff_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
			day_of_week TINYINT UNSIGNED NOT NULL DEFAULT 0,
			start_time TIME NOT NULL DEFAULT '09:00:00',
			end_time TIME NOT NULL DEFAULT '19:00:00',
			break_start TIME NULL DEFAULT NULL,
			break_end TIME NULL DEFAULT NULL,
			is_working TINYINT(1) NOT NULL DEFAULT 1,
			PRIMARY KEY  (id),
			UNIQUE KEY staff_day (staff_id,day_of_week)
		) {$charset};";

		/* PERSONEL İZİN ARALIKLARI */
		$schema[] = "CREATE TABLE {$p}staff_timeoff (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			staff_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
			start_date DATE NOT NULL DEFAULT '1970-01-01',
			end_date DATE NOT NULL DEFAULT '1970-01-01',
			start_time TIME NULL DEFAULT NULL,
			end_time TIME NULL DEFAULT NULL,
			reason VARCHAR(191) NOT NULL DEFAULT '',
			created_at DATETIME NOT NULL DEFAULT '0000-00-00 00:00:00',
			PRIMARY KEY  (id),
			KEY staff_range (staff_id,start_date,end_date)
		) {$charset};";

		/* TATİL GÜNLERİ (resmi + salon özel) */
		$schema[] = "CREATE TABLE {$p}holidays (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			branch_id BIGINT UNSIGNED NOT NULL DEFAULT 1,
			title VARCHAR(191) NOT NULL DEFAULT '',
			date DATE NOT NULL DEFAULT '1970-01-01',
			end_date DATE NULL DEFAULT NULL,
			is_recurring TINYINT(1) NOT NULL DEFAULT 0,
			type VARCHAR(20) NOT NULL DEFAULT 'custom',
			created_at DATETIME NOT NULL DEFAULT '0000-00-00 00:00:00',
			PRIMARY KEY  (id),
			KEY branch_date (branch_id,date),
			KEY type (type)
		) {$charset};";

		/*
		 * MÜŞTERİLER
		 * Telefon doğal anahtardır: aynı şubede aynı telefon tek müşteridir.
		 * birth_date / marketing_consent: kampanya modülü için hazır alanlar.
		 */
		$schema[] = "CREATE TABLE {$p}customers (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			branch_id BIGINT UNSIGNED NOT NULL DEFAULT 1,
			user_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
			first_name VARCHAR(100) NOT NULL DEFAULT '',
			last_name VARCHAR(100) NOT NULL DEFAULT '',
			phone VARCHAR(32) NOT NULL DEFAULT '',
			email VARCHAR(191) NOT NULL DEFAULT '',
			birth_date DATE NULL DEFAULT NULL,
			gender VARCHAR(20) NOT NULL DEFAULT '',
			total_appointments INT UNSIGNED NOT NULL DEFAULT 0,
			completed_appointments INT UNSIGNED NOT NULL DEFAULT 0,
			cancelled_appointments INT UNSIGNED NOT NULL DEFAULT 0,
			no_show_count INT UNSIGNED NOT NULL DEFAULT 0,
			total_spent DECIMAL(12,2) NOT NULL DEFAULT 0.00,
			last_appointment_at DATETIME NULL DEFAULT NULL,
			is_blocked TINYINT(1) NOT NULL DEFAULT 0,
			kvkk_consent TINYINT(1) NOT NULL DEFAULT 0,
			kvkk_consent_at DATETIME NULL DEFAULT NULL,
			marketing_consent TINYINT(1) NOT NULL DEFAULT 0,
			created_at DATETIME NOT NULL DEFAULT '0000-00-00 00:00:00',
			updated_at DATETIME NOT NULL DEFAULT '0000-00-00 00:00:00',
			PRIMARY KEY  (id),
			UNIQUE KEY branch_phone (branch_id,phone),
			KEY email (email),
			KEY last_appointment_at (last_appointment_at),
			KEY is_blocked (is_blocked)
		) {$charset};";

		/*
		 * GİZLİ MÜŞTERİ NOTLARI
		 * Yalnızca kfr_view_customer_notes yetkisine sahip kullanıcılar
		 * okuyabilir; hiçbir frontend uç noktasından erişilmez.
		 */
		$schema[] = "CREATE TABLE {$p}customer_notes (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			customer_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
			author_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
			note TEXT NULL,
			type VARCHAR(32) NOT NULL DEFAULT 'general',
			is_pinned TINYINT(1) NOT NULL DEFAULT 0,
			created_at DATETIME NOT NULL DEFAULT '0000-00-00 00:00:00',
			PRIMARY KEY  (id),
			KEY customer_created (customer_id,created_at),
			KEY is_pinned (is_pinned)
		) {$charset};";

		/*
		 * RANDEVULAR — çekirdek tablo
		 *
		 * slot_hash: ÇİFT REZERVASYON KİLİDİ.
		 * Aktif (beklemede/onaylı) randevularda md5(branch|staff|start) değerini,
		 * iptal/red durumunda NULL alır. MySQL UNIQUE indeksleri çoklu NULL'a
		 * izin verdiği için bu, veritabanı seviyesinde çakışmayı imkânsız kılar;
		 * uygulama mantığı atlansa dahi ikinci INSERT reddedilir.
		 *
		 * service_name / staff_name / price / duration alanları randevu anındaki
		 * değerlerin kopyasıdır: hizmet fiyatı sonradan değişse bile geçmiş
		 * raporlar bozulmaz.
		 */
		$schema[] = "CREATE TABLE {$p}appointments (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			reference_code VARCHAR(20) NOT NULL DEFAULT '',
			branch_id BIGINT UNSIGNED NOT NULL DEFAULT 1,
			customer_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
			staff_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
			service_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
			category_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
			appointment_date DATE NOT NULL DEFAULT '1970-01-01',
			start_time TIME NOT NULL DEFAULT '00:00:00',
			end_time TIME NOT NULL DEFAULT '00:00:00',
			start_datetime DATETIME NOT NULL DEFAULT '0000-00-00 00:00:00',
			end_datetime DATETIME NOT NULL DEFAULT '0000-00-00 00:00:00',
			duration SMALLINT UNSIGNED NOT NULL DEFAULT 0,
			price DECIMAL(10,2) NOT NULL DEFAULT 0.00,
			service_name VARCHAR(191) NOT NULL DEFAULT '',
			staff_name VARCHAR(191) NOT NULL DEFAULT '',
			status VARCHAR(20) NOT NULL DEFAULT 'pending',
			slot_hash CHAR(32) NULL DEFAULT NULL,
			customer_note TEXT NULL,
			admin_note TEXT NULL,
			source VARCHAR(20) NOT NULL DEFAULT 'frontend',
			kvkk_consent TINYINT(1) NOT NULL DEFAULT 0,
			kvkk_consent_at DATETIME NULL DEFAULT NULL,
			ip_address VARCHAR(45) NOT NULL DEFAULT '',
			created_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
			approved_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
			cancelled_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
			approved_at DATETIME NULL DEFAULT NULL,
			cancelled_at DATETIME NULL DEFAULT NULL,
			completed_at DATETIME NULL DEFAULT NULL,
			cancel_reason VARCHAR(255) NOT NULL DEFAULT '',
			created_at DATETIME NOT NULL DEFAULT '0000-00-00 00:00:00',
			updated_at DATETIME NOT NULL DEFAULT '0000-00-00 00:00:00',
			PRIMARY KEY  (id),
			UNIQUE KEY reference_code (reference_code),
			UNIQUE KEY slot_hash (slot_hash),
			KEY staff_date_status (staff_id,appointment_date,status),
			KEY date_status (appointment_date,status),
			KEY customer_id (customer_id),
			KEY datetime_range (start_datetime,end_datetime),
			KEY branch_id (branch_id),
			KEY service_id (service_id),
			KEY status (status)
		) {$charset};";

		/*
		 * RANDEVU KALEMLERİ
		 * v1'de randevu başına tek satır yazılır. "Paket randevu"
		 * (kesim + boya + bakım) özelliği şema değişikliği gerektirmez.
		 */
		$schema[] = "CREATE TABLE {$p}appointment_items (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			appointment_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
			service_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
			staff_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
			service_name VARCHAR(191) NOT NULL DEFAULT '',
			duration SMALLINT UNSIGNED NOT NULL DEFAULT 0,
			price DECIMAL(10,2) NOT NULL DEFAULT 0.00,
			sort_order INT NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			KEY appointment_id (appointment_id),
			KEY service_id (service_id)
		) {$charset};";

		/* DENETİM İZİ — "bu randevuyu kim değiştirdi?" */
		$schema[] = "CREATE TABLE {$p}appointment_logs (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			appointment_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
			user_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
			action VARCHAR(32) NOT NULL DEFAULT '',
			from_status VARCHAR(20) NOT NULL DEFAULT '',
			to_status VARCHAR(20) NOT NULL DEFAULT '',
			note VARCHAR(255) NOT NULL DEFAULT '',
			ip_address VARCHAR(45) NOT NULL DEFAULT '',
			created_at DATETIME NOT NULL DEFAULT '0000-00-00 00:00:00',
			PRIMARY KEY  (id),
			KEY appointment_id (appointment_id),
			KEY created_at (created_at)
		) {$charset};";

		/* PANEL BİLDİRİMLERİ */
		$schema[] = "CREATE TABLE {$p}notifications (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			type VARCHAR(50) NOT NULL DEFAULT '',
			title VARCHAR(191) NOT NULL DEFAULT '',
			message TEXT NULL,
			appointment_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
			customer_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
			is_read TINYINT(1) NOT NULL DEFAULT 0,
			read_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
			read_at DATETIME NULL DEFAULT NULL,
			created_at DATETIME NOT NULL DEFAULT '0000-00-00 00:00:00',
			PRIMARY KEY  (id),
			KEY unread (is_read,created_at),
			KEY appointment_id (appointment_id)
		) {$charset};";

		return $schema;
	}

	/**
	 * Varsayılan verileri ekler (yalnızca ilk kurulumda).
	 *
	 * @return void
	 */
	private static function seed(): void {
		global $wpdb;

		$now       = current_time( 'mysql' );
		$branches  = self::table( 'branches' );
		$has_branch = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$branches}" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Tablo adı güvenli şekilde üretiliyor.

		if ( 0 === $has_branch ) {
			$wpdb->insert(
				$branches,
				array(
					'name'           => get_bloginfo( 'name' ),
					'slug'           => 'ana-sube',
					'email'          => get_option( 'admin_email' ),
					'timezone'       => wp_timezone_string(),
					'business_hours' => wp_json_encode( self::default_business_hours() ),
					'is_active'      => 1,
					'created_at'     => $now,
					'updated_at'     => $now,
				),
				array( '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%s' )
			);
		}

		// Varsayılan ayarlar yalnızca hiç yoksa yazılır (güncellemede ezilmez).
		if ( false === get_option( 'kfr_settings', false ) ) {
			add_option( 'kfr_settings', \KuaforRandevu\Services\SettingsService::defaults(), '', 'yes' );
		}
	}

	/**
	 * Varsayılan haftalık çalışma saatleri.
	 *
	 * Anahtarlar 0 (Pazar) - 6 (Cumartesi) arasıdır; PHP'nin `w` biçimiyle
	 * uyumludur.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function default_business_hours(): array {
		$hours = array();

		for ( $day = 0; $day <= 6; $day++ ) {
			$hours[ $day ] = array(
				'closed'      => ( 0 === $day ), // Pazar varsayılan olarak kapalı.
				'open'        => '09:00',
				'close'       => '19:00',
				'break_start' => '',
				'break_end'   => '',
			);
		}

		return $hours;
	}

	/**
	 * Tüm eklenti tablolarını siler (kaldırma sırasında kullanılır).
	 *
	 * @return void
	 */
	public static function drop_tables(): void {
		global $wpdb;

		// Bağımlılık sırası tersten: önce çocuk tablolar.
		foreach ( array_reverse( self::TABLES ) as $suffix ) {
			$table = self::table( $suffix );
			$wpdb->query( "DROP TABLE IF EXISTS {$table}" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery -- Tablo adı dahili olarak üretiliyor.
		}
	}
}
