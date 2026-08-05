<?php
/**
 * CSS/JS varlık yönetimi.
 *
 * @package KuaforRandevu\Core
 */

declare( strict_types = 1 );

namespace KuaforRandevu\Core;

use KuaforRandevu\Services\SettingsService;
use KuaforRandevu\Support\DateTimeHelper;
use KuaforRandevu\Support\Security;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Varlıkları kaydeder ve koşullu olarak yükler.
 *
 * Frontend varlıkları YALNIZCA sayfada kısa kod/widget varsa yüklenir;
 * böylece eklenti sitenin genel performansını etkilemez.
 */
final class Assets {

	/**
	 * Frontend varlıkları bu istekte yüklendi mi?
	 *
	 * @var bool
	 */
	private bool $frontend_enqueued = false;

	/**
	 * Hizmet vitrini varlıkları bu istekte yüklendi mi?
	 *
	 * @var bool
	 */
	private bool $services_enqueued = false;

	/**
	 * Kancaları bağlar.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'wp_enqueue_scripts', array( $this, 'register_frontend' ), 5 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin' ) );
	}

	/**
	 * Frontend varlıklarını kaydeder (henüz yüklemez).
	 *
	 * @return void
	 */
	public function register_frontend(): void {
		// Ortak tasarım belirteçleri — hem sihirbaz hem vitrin kullanır.
		wp_register_style(
			'kfr-frontend',
			KFR_PLUGIN_URL . 'assets/css/frontend.css',
			array(),
			KFR_VERSION
		);

		wp_register_style(
			'kfr-wizard',
			KFR_PLUGIN_URL . 'assets/css/wizard.css',
			array( 'kfr-frontend' ),
			KFR_VERSION
		);

		wp_register_style(
			'kfr-services',
			KFR_PLUGIN_URL . 'assets/css/services.css',
			array( 'kfr-frontend' ),
			KFR_VERSION
		);

		wp_register_script(
			'kfr-wizard',
			KFR_PLUGIN_URL . 'assets/js/wizard.js',
			array(),
			KFR_VERSION,
			true
		);

		wp_register_script(
			'kfr-services',
			KFR_PLUGIN_URL . 'assets/js/services.js',
			array(),
			KFR_VERSION,
			true
		);

		/*
		 * Marka renkleri stil dosyasına inline değişken olarak eklenir.
		 * Böylece şablonlarda style="" özniteliği kullanılmaz; renk
		 * ayarı tek bir yerden yönetilir.
		 */
		wp_add_inline_style( 'kfr-frontend', $this->build_theme_variables() );
	}

	/**
	 * Ayarlardan CSS özel değişkenlerini üretir.
	 *
	 * @return string CSS.
	 */
	private function build_theme_variables(): string {
		$settings = SettingsService::instance();

		$primary = sanitize_hex_color( (string) $settings->get( 'wizard.primary_color', '#c2185b' ) );
		$accent  = sanitize_hex_color( (string) $settings->get( 'wizard.accent_color', '#d4af37' ) );
		$radius  = $settings->get_int( 'wizard.radius', 14 );

		$rules = array();

		if ( $primary ) {
			$rules[] = '--kfr-primary:' . $primary;
			$rules[] = '--kfr-primary-600:' . $this->shade( $primary, -10 );
			$rules[] = '--kfr-primary-700:' . $this->shade( $primary, -20 );
			$rules[] = '--kfr-shadow-focus:0 0 0 3px ' . $this->rgba( $primary, 0.16 );
		}

		if ( $accent ) {
			$rules[] = '--kfr-accent:' . $accent;
			$rules[] = '--kfr-accent-deep:' . $this->shade( $accent, -14 );
		}

		$rules[] = '--kfr-radius-lg:' . max( 0, min( 40, $radius ) ) . 'px';

		return '.kfr-scope{' . implode( ';', $rules ) . '}';
	}

	/**
	 * HEX rengi açar veya koyulaştırır.
	 *
	 * @param string $hex     Renk.
	 * @param int    $percent Negatif = koyulaştır, pozitif = açıklaştır.
	 * @return string
	 */
	private function shade( string $hex, int $percent ): string {
		$hex = ltrim( $hex, '#' );

		if ( 3 === strlen( $hex ) ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}

		if ( 6 !== strlen( $hex ) ) {
			return '#' . $hex;
		}

		$factor = max( -100, min( 100, $percent ) ) / 100;
		$out    = '#';

		for ( $i = 0; $i < 3; $i++ ) {
			$value = (int) hexdec( substr( $hex, $i * 2, 2 ) );

			$value = $factor < 0
				? (int) round( $value * ( 1 + $factor ) )
				: (int) round( $value + ( 255 - $value ) * $factor );

			$out .= str_pad( dechex( max( 0, min( 255, $value ) ) ), 2, '0', STR_PAD_LEFT );
		}

		return $out;
	}

	/**
	 * HEX rengi rgba() gösterimine çevirir.
	 *
	 * @param string $hex   Renk.
	 * @param float  $alpha Saydamlık.
	 * @return string
	 */
	private function rgba( string $hex, float $alpha ): string {
		$hex = ltrim( $hex, '#' );

		if ( 3 === strlen( $hex ) ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}

		if ( 6 !== strlen( $hex ) ) {
			return 'rgba(194,24,91,' . $alpha . ')';
		}

		return sprintf(
			'rgba(%d,%d,%d,%s)',
			hexdec( substr( $hex, 0, 2 ) ),
			hexdec( substr( $hex, 2, 2 ) ),
			hexdec( substr( $hex, 4, 2 ) ),
			$alpha
		);
	}

	/**
	 * Hizmet vitrini varlıklarını yükler.
	 *
	 * @return void
	 */
	public function enqueue_services(): void {
		if ( $this->services_enqueued ) {
			return;
		}

		$this->services_enqueued = true;

		if ( ! wp_style_is( 'kfr-services', 'registered' ) ) {
			$this->register_frontend();
		}

		wp_enqueue_style( 'kfr-services' );
		wp_enqueue_script( 'kfr-services' );

		wp_localize_script(
			'kfr-services',
			'KFR_SERVICES',
			array(
				/*
				 * Buton linki verilmediğinde randevu sihirbazına kaydırma
				 * ve hizmeti ön seçme için kullanılır.
				 */
				'wizardSelector' => '[data-kfr-wizard]',
			)
		);
	}

	/**
	 * Frontend varlıklarını yükler ve yapılandırmayı aktarır.
	 *
	 * Kısa kod render edilirken çağrılır.
	 *
	 * @return void
	 */
	public function enqueue_frontend(): void {
		if ( $this->frontend_enqueued ) {
			return;
		}

		$this->frontend_enqueued = true;

		// Kayıt yapılmadıysa (örn. AJAX bağlamı) şimdi yap.
		if ( ! wp_style_is( 'kfr-wizard', 'registered' ) ) {
			$this->register_frontend();
		}

		wp_enqueue_style( 'kfr-wizard' );
		wp_enqueue_script( 'kfr-wizard' );

		$settings = SettingsService::instance();

		$config = array(
			'ajaxUrl'  => admin_url( 'admin-ajax.php' ),
			'nonce'    => Security::public_nonce(),
			'rules'    => array(
				'minLeadDays'    => $settings->get_int( 'booking.min_lead_days', 1 ),
				'maxAdvanceDays' => $settings->get_int( 'booking.max_advance_days', 14 ),
				'allowSameDay'   => $settings->get_bool( 'booking.allow_same_day', false ),
				'requireEmail'   => $settings->get_bool( 'wizard.require_email', false ),
				'requireKvkk'    => $settings->get_bool( 'wizard.terms_required', true ),
				'showPrices'     => $settings->get_bool( 'wizard.show_prices', true ),
			),
			'calendar' => array(
				'months'     => array_values( DateTimeHelper::month_names() ),
				'days'       => array_values( DateTimeHelper::short_day_names() ),
				'weekStarts' => $settings->get_int( 'general.week_starts_on', 1 ),
			),
			'i18n'     => $this->get_frontend_strings(),
		);

		/**
		 * Sihirbaz JS yapılandırmasını değiştirir.
		 *
		 * @param array<string, mixed> $config Yapılandırma.
		 */
		$config = apply_filters( 'kfr_wizard_settings', $config );

		wp_localize_script( 'kfr-wizard', 'KFR_WIZARD', $config );
	}

	/**
	 * Yönetim paneli varlıklarını yükler.
	 *
	 * @param string $hook Mevcut ekran kancası.
	 * @return void
	 */
	public function enqueue_admin( string $hook ): void {
		// Yalnızca eklentiye ait ekranlarda yükle.
		if ( false === strpos( $hook, 'kuafor-randevu' ) && false === strpos( $hook, 'kfr-' ) ) {
			return;
		}

		$is_setup = ( false !== strpos( $hook, 'kfr-setup' ) );

		wp_enqueue_style(
			'kfr-admin',
			KFR_PLUGIN_URL . 'assets/css/admin.css',
			array(),
			KFR_VERSION
		);

		// Görsel seçici (logo, hizmet ve personel fotoğrafları).
		wp_enqueue_media();

		wp_enqueue_script(
			'kfr-admin',
			KFR_PLUGIN_URL . 'assets/js/admin.js',
			array( 'jquery' ),
			KFR_VERSION,
			true
		);

		// Takvim yalnızca takvim ekranında yüklenir.
		if ( false !== strpos( $hook, 'kfr-calendar' ) ) {
			wp_enqueue_script(
				'kfr-calendar',
				KFR_PLUGIN_URL . 'assets/js/calendar.js',
				array( 'kfr-admin' ),
				KFR_VERSION,
				true
			);
		}

		if ( $is_setup ) {
			wp_enqueue_style(
				'kfr-setup',
				KFR_PLUGIN_URL . 'assets/css/setup.css',
				array( 'kfr-admin' ),
				KFR_VERSION
			);

			wp_enqueue_script(
				'kfr-setup',
				KFR_PLUGIN_URL . 'assets/js/setup.js',
				array( 'kfr-admin' ),
				KFR_VERSION,
				true
			);
		}

		$config = array(
			'ajaxUrl'  => admin_url( 'admin-ajax.php' ),
			'nonce'    => Security::admin_nonce(),
			'calendar' => array(
				'months'     => array_values( DateTimeHelper::month_names() ),
				'days'       => array_values( DateTimeHelper::day_names() ),
				'shortDays'  => array_values( DateTimeHelper::short_day_names() ),
				'weekStarts' => SettingsService::instance()->get_int( 'general.week_starts_on', 1 ),
				'today'      => DateTimeHelper::today(),
			),
			'i18n'     => $this->get_admin_strings(),
		);

		wp_localize_script( 'kfr-admin', 'KFR_ADMIN', $config );
	}

	/**
	 * Frontend çeviri dizeleri.
	 *
	 * @return array<string, string>
	 */
	private function get_frontend_strings(): array {
		return array(
			'loading'         => __( 'Yükleniyor…', 'kuafor-randevu' ),
			'error'           => __( 'Bir hata oluştu. Lütfen tekrar deneyiniz.', 'kuafor-randevu' ),
			'networkError'    => __( 'Bağlantı hatası. İnternet bağlantınızı kontrol ediniz.', 'kuafor-randevu' ),
			'noCategories'    => __( 'Şu anda görüntülenecek kategori bulunmuyor.', 'kuafor-randevu' ),
			'noServices'      => __( 'Bu kategoride hizmet bulunmuyor.', 'kuafor-randevu' ),
			'noStaff'         => __( 'Bu hizmeti veren personel bulunmuyor.', 'kuafor-randevu' ),
			'noSlots'         => __( 'Seçtiğiniz tarihte müsait saat bulunmuyor. Lütfen başka bir gün seçiniz.', 'kuafor-randevu' ),
			'selectDate'      => __( 'Lütfen bir tarih seçiniz.', 'kuafor-randevu' ),
			'selectTime'      => __( 'Lütfen bir saat seçiniz.', 'kuafor-randevu' ),
			'anyStaff'        => __( 'Fark etmez', 'kuafor-randevu' ),
			'anyStaffDesc'    => __( 'İlk müsait personel atanır', 'kuafor-randevu' ),
			'submitting'      => __( 'Randevunuz oluşturuluyor…', 'kuafor-randevu' ),
			'morning'         => __( 'Sabah', 'kuafor-randevu' ),
			'afternoon'       => __( 'Öğleden Sonra', 'kuafor-randevu' ),
			'evening'         => __( 'Akşam', 'kuafor-randevu' ),
			'requiredField'   => __( 'Bu alan zorunludur.', 'kuafor-randevu' ),
			'invalidPhone'    => __( 'Geçerli bir telefon numarası giriniz.', 'kuafor-randevu' ),
			'invalidEmail'    => __( 'Geçerli bir e-posta adresi giriniz.', 'kuafor-randevu' ),
			'kvkkRequired'    => __( 'Devam etmek için KVKK metnini onaylamanız gerekmektedir.', 'kuafor-randevu' ),
			'slotTaken'       => __( 'Seçtiğiniz saat az önce dolmuş. Lütfen başka bir saat seçiniz.', 'kuafor-randevu' ),
			'booked'          => __( 'Dolu', 'kuafor-randevu' ),
			'available'       => __( 'Müsait', 'kuafor-randevu' ),

			// Buton ve özet etiketleri.
			'continueLabel'      => __( 'Devam Et', 'kuafor-randevu' ),
			'createAppointment'  => __( 'Randevu Oluştur', 'kuafor-randevu' ),
			'serviceCount'       => __( 'hizmet', 'kuafor-randevu' ),
			'categoryLabel'      => __( 'Kategori', 'kuafor-randevu' ),
			'serviceLabel'       => __( 'Hizmet', 'kuafor-randevu' ),
			'staffLabel'         => __( 'Personel', 'kuafor-randevu' ),
			'dateLabel'          => __( 'Tarih', 'kuafor-randevu' ),
			'timeLabel'          => __( 'Saat', 'kuafor-randevu' ),
			'durationLabel'      => __( 'Süre', 'kuafor-randevu' ),
			'priceLabel'         => __( 'Ücret', 'kuafor-randevu' ),
			'nameLabel'          => __( 'Ad Soyad', 'kuafor-randevu' ),
			'phoneLabel'         => __( 'Telefon', 'kuafor-randevu' ),
			'emailLabel'         => __( 'E-Posta', 'kuafor-randevu' ),
			'noteLabel'          => __( 'Not', 'kuafor-randevu' ),
			'statusLabel'        => __( 'Durum', 'kuafor-randevu' ),
			'referenceLabel'     => __( 'Takip Kodu', 'kuafor-randevu' ),
			'approvalNotice'     => __( 'Randevunuz onay bekleyecek; onaylandığında sizinle iletişime geçilecektir.', 'kuafor-randevu' ),

			// Çoklu hizmet (sepet) akışı.
			'servicesLabel'      => __( 'Hizmetler', 'kuafor-randevu' ),
			'appointmentLabel'   => __( 'Randevu', 'kuafor-randevu' ),
			'cartEmpty'          => __( 'Henüz hizmet seçmediniz.', 'kuafor-randevu' ),
			'cartRequired'       => __( 'Lütfen en az bir hizmet seçiniz.', 'kuafor-randevu' ),
			'selectCategory'     => __( 'Lütfen bir kategori seçiniz.', 'kuafor-randevu' ),
			'remove'             => __( 'Kaldır', 'kuafor-randevu' ),
			/* translators: %d: azami hizmet sayısı */
			'maxItems'           => __( 'Tek randevuda en fazla %d hizmet seçebilirsiniz.', 'kuafor-randevu' ),
			/* translators: %s: toplam süre */
			'totalDurationHint'  => __( 'Seçtiğiniz hizmetler toplam %s sürecek.', 'kuafor-randevu' ),
			/* translators: %s: toplam süre */
			'blockHint'          => __( 'Bu saatten itibaren %s kesintisiz ayırmanız gerekmektedir.', 'kuafor-randevu' ),
			'minutesShort'       => __( 'dk', 'kuafor-randevu' ),
			'hoursShort'         => __( 'sa', 'kuafor-randevu' ),
			'currency'           => (string) SettingsService::instance()->get( 'general.currency', '₺' ),
		);
	}

	/**
	 * Yönetim paneli çeviri dizeleri.
	 *
	 * @return array<string, string>
	 */
	private function get_admin_strings(): array {
		return array(
			'loading'          => __( 'Yükleniyor…', 'kuafor-randevu' ),
			'saving'           => __( 'Kaydediliyor…', 'kuafor-randevu' ),
			'saved'            => __( 'Kaydedildi.', 'kuafor-randevu' ),
			'error'            => __( 'Bir hata oluştu.', 'kuafor-randevu' ),
			'confirmDelete'    => __( 'Bu kaydı silmek istediğinize emin misiniz? Bu işlem geri alınamaz.', 'kuafor-randevu' ),
			'confirmApprove'   => __( 'Randevuyu onaylamak istediğinize emin misiniz?', 'kuafor-randevu' ),
			'confirmReject'    => __( 'Randevuyu reddetmek istediğinize emin misiniz? Saat yeniden müsait hâle gelecektir.', 'kuafor-randevu' ),
			'rejectReason'     => __( 'Red sebebi (isteğe bağlı):', 'kuafor-randevu' ),
			'cancelReason'     => __( 'İptal sebebi (isteğe bağlı):', 'kuafor-randevu' ),
			'noResults'        => __( 'Kayıt bulunamadı.', 'kuafor-randevu' ),
			'selectImage'      => __( 'Görsel Seç', 'kuafor-randevu' ),
			'useImage'         => __( 'Bu görseli kullan', 'kuafor-randevu' ),
			'today'            => __( 'Bugün', 'kuafor-randevu' ),
			'day'              => __( 'Gün', 'kuafor-randevu' ),
			'week'             => __( 'Hafta', 'kuafor-randevu' ),
			'month'            => __( 'Ay', 'kuafor-randevu' ),
			'noAppointments'   => __( 'Randevu yok', 'kuafor-randevu' ),
			'newAppointment'   => __( 'Yeni Randevu', 'kuafor-randevu' ),
			'requiredFields'   => __( 'Lütfen zorunlu alanları doldurunuz.', 'kuafor-randevu' ),

			// Modal ve ortak eylemler.
			'close'            => __( 'Kapat', 'kuafor-randevu' ),
			'cancel'           => __( 'Vazgeç', 'kuafor-randevu' ),
			'save'             => __( 'Kaydet', 'kuafor-randevu' ),
			'apply'            => __( 'Uygula', 'kuafor-randevu' ),
			'edit'             => __( 'Düzenle', 'kuafor-randevu' ),
			'delete'           => __( 'Sil', 'kuafor-randevu' ),

			// Hizmet yönetimi.
			'newService'       => __( 'Yeni Hizmet', 'kuafor-randevu' ),
			'editService'      => __( 'Hizmet Düzenle', 'kuafor-randevu' ),
			'noServices'       => __( 'Bu filtreye uyan hizmet bulunamadı.', 'kuafor-randevu' ),
			'uncategorized'    => __( 'Kategorisiz', 'kuafor-randevu' ),
			'passive'          => __( 'Pasif', 'kuafor-randevu' ),
			'staffCountLabel'  => __( 'personel', 'kuafor-randevu' ),
			'noStaffAssigned'  => __( 'Personel atanmadı', 'kuafor-randevu' ),
			'selectServices'   => __( 'Lütfen en az bir hizmet seçiniz.', 'kuafor-randevu' ),
			'confirmBulkDelete' => __( 'Seçili hizmetler silinecek. Randevu kaydı bulunanlar silinmez, pasife alınır. Devam edilsin mi?', 'kuafor-randevu' ),
			'confirmBulkStatus' => __( 'Seçili hizmetlerin durumu değiştirilecek. Devam edilsin mi?', 'kuafor-randevu' ),
			'bulkPriceTitle'   => __( 'Toplu Fiyat Güncelleme', 'kuafor-randevu' ),
			'bulkDurationTitle' => __( 'Toplu Süre Güncelleme', 'kuafor-randevu' ),
			/* translators: %d: seçili hizmet sayısı */
			'bulkPriceIntro'   => __( 'Seçili %d hizmetin fiyatı güncellenecek.', 'kuafor-randevu' ),
			/* translators: %d: seçili hizmet sayısı */
			'bulkDurationIntro' => __( 'Seçili %d hizmetin süresi güncellenecek. Süre 5–720 dakika aralığına sabitlenir.', 'kuafor-randevu' ),

			// CSV içe aktarma.
			'importTitle'      => __( 'CSV İçe Aktar', 'kuafor-randevu' ),
			'import'           => __( 'İçe Aktar', 'kuafor-randevu' ),
			'importEmpty'      => __( 'Lütfen bir CSV dosyası seçin veya içeriği yapıştırın.', 'kuafor-randevu' ),
			'importReadError'  => __( 'Dosya okunamadı.', 'kuafor-randevu' ),

			// Hizmet tasarımı.
			'designSaved'      => __( 'Hizmet tasarımı kaydedildi.', 'kuafor-randevu' ),
		);
	}
}
