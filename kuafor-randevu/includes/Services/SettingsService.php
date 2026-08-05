<?php
/**
 * Ayar yönetimi.
 *
 * @package KuaforRandevu\Services
 */

declare( strict_types = 1 );

namespace KuaforRandevu\Services;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Tüm eklenti ayarlarının tek doğruluk kaynağı.
 *
 * Ayarlar tek bir wp_options anahtarında (kfr_settings) iç içe dizi
 * olarak tutulur; "booking.min_lead_days" gibi nokta gösterimiyle
 * okunur. Böylece her ayar için ayrı option satırı oluşmaz ve tek
 * sorguda (autoload) yüklenir.
 */
final class SettingsService {

	/** Ayarların saklandığı option anahtarı. */
	public const OPTION_KEY = 'kfr_settings';

	/**
	 * Tekil örnek.
	 *
	 * @var SettingsService|null
	 */
	private static ?SettingsService $instance = null;

	/**
	 * Çözümlenmiş ayarlar.
	 *
	 * @var array<string, mixed>|null
	 */
	private ?array $settings = null;

	/**
	 * Tekil örneği döndürür.
	 *
	 * @return SettingsService
	 */
	public static function instance(): SettingsService {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Varsayılan ayarlar.
	 *
	 * @return array<string, mixed>
	 */
	public static function defaults(): array {
		$defaults = array(
			'general' => array(
				'branch_id'         => 1,
				'currency'          => '₺',
				'currency_position' => 'right',
				'week_starts_on'    => 1, // Pazartesi.
			),

			/*
			 * Randevu kuralları — kullanıcı şartnamesindeki varsayılanlar:
			 * en erken 1 gün sonrası, en geç 14 gün sonrası, aynı gün yasak,
			 * admin onayı zorunlu, müşteri iptal/değişiklik yapamaz.
			 */
			'booking' => array(
				'min_lead_days'            => 1,
				'max_advance_days'         => 14,
				'allow_same_day'           => false,
				'slot_interval'            => 15,
				'require_admin_approval'   => true,
				'customer_can_cancel'      => false,
				'customer_can_reschedule'  => false,
				'hold_pending_slots'       => true,
				'max_pending_per_customer' => 2,
				'block_after_no_show'      => 3,
				'auto_assign_staff'        => true,
			),

			'wizard' => array(
				'show_prices'      => true,
				'show_staff_step'  => true,
				'require_email'    => false,
				'primary_color'    => '#c2185b',
				'accent_color'     => '#7c3aed',
				'radius'           => 16,
				'theme'            => 'light',
				'kvkk_page_id'     => 0,
				'kvkk_text'        => '',
				'success_message'  => '',
				'terms_required'   => true,
			),

			/*
			 * [krs_services] hizmet vitrini modülü.
			 * Tüm görünüm seçenekleri panelden açılıp kapatılabilir;
			 * kısa kod parametreleri bu değerleri geçersiz kılar.
			 */
			'services_module' => array(
				'template'         => 1,          // 1 = Premium Card, 2 = Minimal Grid, 3 = Luxury Beauty.
				'title'            => '',
				'subtitle'         => '',
				'description'      => '',
				'show_header'      => true,
				'show_image'       => true,
				'show_category'    => true,
				'show_price'       => true,
				'show_duration'    => true,
				'show_staff'       => false,
				'show_description' => true,
				'show_button'      => true,
				'button_text'      => '',
				'button_link'      => '',
				'hover_effect'     => 'lift',     // none | lift | zoom | glow.
				'animation'        => 'fade-up',  // none | fade | fade-up | scale.
				'card_radius'      => 18,
				'card_shadow'      => 'soft',     // none | soft | medium | strong.
				'columns'          => 3,
				'columns_mobile'   => 1,
				'padding'          => 24,
				'margin'           => 0,
				'limit'            => 0,          // 0 = sınırsız.
				'orderby'          => 'sort_order',
				'order'            => 'ASC',
			),

			'notify' => array(
				'admin_panel' => true,
				'email'       => false,
				'sms'         => false,
				'whatsapp'    => false,
				'admin_email' => '',
				'providers'   => array(
					'sms'      => array(
						'driver'  => '',
						'api_key' => '',
						'sender'  => '',
					),
					'whatsapp' => array(
						'driver'   => '',
						'api_key'  => '',
						'phone_id' => '',
					),
				),
			),
		);

		/**
		 * Varsayılan ayarları değiştirir.
		 *
		 * @param array<string, mixed> $defaults Varsayılanlar.
		 */
		return apply_filters( 'kfr_default_settings', $defaults );
	}

	/**
	 * Tüm ayarları döndürür.
	 *
	 * @return array<string, mixed>
	 */
	public function all(): array {
		if ( null === $this->settings ) {
			$stored = get_option( self::OPTION_KEY, array() );
			$stored = is_array( $stored ) ? $stored : array();

			// Derin birleştirme: yeni sürümde eklenen anahtarlar otomatik gelir.
			$this->settings = $this->merge_deep( self::defaults(), $stored );
		}

		/**
		 * Çalışma anında ayarları değiştirir.
		 *
		 * @param array<string, mixed> $settings Ayarlar.
		 */
		return apply_filters( 'kfr_settings', $this->settings );
	}

	/**
	 * Nokta gösterimiyle ayar okur.
	 *
	 * @param string $path    "booking.min_lead_days" gibi yol.
	 * @param mixed  $default Bulunamazsa dönecek değer.
	 * @return mixed
	 */
	public function get( string $path, $default = null ) {
		$value = $this->all();

		foreach ( explode( '.', $path ) as $segment ) {
			if ( ! is_array( $value ) || ! array_key_exists( $segment, $value ) ) {
				return $default;
			}

			$value = $value[ $segment ];
		}

		return $value;
	}

	/**
	 * Tam sayı ayar.
	 *
	 * @param string $path    Yol.
	 * @param int    $default Varsayılan.
	 * @return int
	 */
	public function get_int( string $path, int $default = 0 ): int {
		return (int) $this->get( $path, $default );
	}

	/**
	 * Mantıksal ayar.
	 *
	 * @param string $path    Yol.
	 * @param bool   $default Varsayılan.
	 * @return bool
	 */
	public function get_bool( string $path, bool $default = false ): bool {
		$value = $this->get( $path, $default );

		return is_string( $value )
			? in_array( strtolower( $value ), array( '1', 'true', 'on', 'yes' ), true )
			: (bool) $value;
	}

	/**
	 * Bir bölümü topluca günceller.
	 *
	 * @param string               $section Bölüm ("booking", "wizard"...).
	 * @param array<string, mixed> $values  Değerler.
	 * @return bool
	 */
	public function update_section( string $section, array $values ): bool {
		$settings = $this->all();

		$settings[ $section ] = $this->merge_deep( $settings[ $section ] ?? array(), $values );

		return $this->save( $settings );
	}

	/**
	 * Ayarların tamamını kaydeder.
	 *
	 * @param array<string, mixed> $settings Ayarlar.
	 * @return bool
	 */
	public function save( array $settings ): bool {
		$this->settings = $settings;

		return update_option( self::OPTION_KEY, $settings, true );
	}

	/**
	 * Önbelleği temizler (test ve toplu güncelleme sonrası).
	 *
	 * @return void
	 */
	public function flush(): void {
		$this->settings = null;
	}

	/**
	 * Randevu kurallarını döndürür.
	 *
	 * @return array<string, mixed>
	 */
	public function booking_rules(): array {
		$rules = (array) $this->get( 'booking', array() );

		/**
		 * Randevu kurallarını çalışma anında değiştirir.
		 *
		 * @param array<string, mixed> $rules Kurallar.
		 */
		return apply_filters( 'kfr_booking_rules', $rules );
	}

	/**
	 * Aktif şube kimliği.
	 *
	 * @return int
	 */
	public function branch_id(): int {
		return max( 1, $this->get_int( 'general.branch_id', 1 ) );
	}

	/**
	 * Kurulum sihirbazı tamamlandı mı?
	 *
	 * @return bool
	 */
	public function is_setup_completed(): bool {
		return (bool) get_option( 'kfr_setup_completed', 0 );
	}

	/**
	 * KVKK metnini döndürür.
	 *
	 * @return string
	 */
	public function kvkk_text(): string {
		$text = (string) $this->get( 'wizard.kvkk_text', '' );

		if ( '' !== trim( $text ) ) {
			return $text;
		}

		$page_id = $this->get_int( 'wizard.kvkk_page_id', 0 );

		if ( $page_id > 0 ) {
			return sprintf(
				/* translators: %s: KVKK sayfası bağlantısı */
				__( '<a href="%s" target="_blank" rel="noopener">KVKK Aydınlatma Metni</a>\'ni okudum, kişisel verilerimin randevu işlemleri için işlenmesini onaylıyorum.', 'kuafor-randevu' ),
				esc_url( (string) get_permalink( $page_id ) )
			);
		}

		return __( 'Kişisel verilerimin randevu oluşturma amacıyla işlenmesini onaylıyorum.', 'kuafor-randevu' );
	}

	/**
	 * İki diziyi derinlemesine birleştirir.
	 *
	 * Sayısal dizilerde üzerine yazar (liste ayarları birikmesin diye),
	 * ilişkisel dizilerde birleştirir.
	 *
	 * @param array<string, mixed> $base     Temel dizi.
	 * @param array<string, mixed> $override Üzerine yazan dizi.
	 * @return array<string, mixed>
	 */
	private function merge_deep( array $base, array $override ): array {
		foreach ( $override as $key => $value ) {
			if ( is_array( $value ) && isset( $base[ $key ] ) && is_array( $base[ $key ] ) && ! $this->is_list( $value ) ) {
				$base[ $key ] = $this->merge_deep( $base[ $key ], $value );
				continue;
			}

			$base[ $key ] = $value;
		}

		return $base;
	}

	/**
	 * Dizi sıfırdan başlayan sayısal anahtarlı bir liste mi?
	 *
	 * @param array<mixed> $array Dizi.
	 * @return bool
	 */
	private function is_list( array $array ): bool {
		if ( empty( $array ) ) {
			return true;
		}

		return array_keys( $array ) === range( 0, count( $array ) - 1 );
	}
}
