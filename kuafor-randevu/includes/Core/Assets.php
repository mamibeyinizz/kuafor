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
		wp_register_style(
			'kfr-wizard',
			KFR_PLUGIN_URL . 'assets/css/wizard.css',
			array(),
			KFR_VERSION
		);

		wp_register_script(
			'kfr-wizard',
			KFR_PLUGIN_URL . 'assets/js/wizard.js',
			array(),
			KFR_VERSION,
			true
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
		);
	}
}
