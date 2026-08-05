<?php
/**
 * Randevu sihirbazı kabuğu.
 *
 * Tema tarafından geçersiz kılınabilir:
 *   {tema}/kuafor-randevu/frontend/wizard.php
 *
 * Not: Bu şablonda inline CSS bulunmaz. Marka renkleri Assets sınıfı
 * tarafından stil dosyasına CSS değişkeni olarak eklenir.
 *
 * @package KuaforRandevu
 *
 * @var string                                        $instance_id   Benzersiz örnek kimliği.
 * @var \KuaforRandevu\Models\Branch                  $branch        Şube.
 * @var int                                           $branch_id     Şube kimliği.
 * @var array<string, int>                            $preselect     Ön seçimler.
 * @var array<int, array{key: string, label: string}> $steps         Adımlar.
 * @var bool                                          $show_prices   Fiyat gösterilsin mi?
 * @var bool                                          $show_staff    Personel adımı var mı?
 * @var bool                                          $show_title    Başlık gösterilsin mi?
 * @var string                                        $heading       Başlık metni.
 * @var string                                        $theme         light | dark | auto.
 * @var string                                        $kvkk_text     KVKK metni.
 * @var bool                                          $require_email E-posta zorunlu mu?
 * @var bool                                          $require_kvkk  KVKK zorunlu mu?
 * @var string                                        $min_date      En erken tarih.
 * @var string                                        $max_date      En geç tarih.
 * @var int                                           $max_items     Azami hizmet sayısı.
 * @var array<string, mixed>                          $bootstrap     Ön yüklenen veri.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$kfr_title = '' !== trim( $heading ) ? $heading : __( 'Online Randevu', 'kuafor-randevu' );

$kfr_root_classes = array( 'kfr-scope', 'kfr-wizard' );

if ( 'dark' === $theme ) {
	$kfr_root_classes[] = 'kfr-scope--dark';
} elseif ( 'auto' === $theme ) {
	$kfr_root_classes[] = 'kfr-scope--auto';
}
?>
<div
	id="<?php echo esc_attr( $instance_id ); ?>"
	class="<?php echo esc_attr( implode( ' ', $kfr_root_classes ) ); ?>"
	data-kfr-wizard
	data-branch="<?php echo esc_attr( (string) $branch_id ); ?>"
	data-preselect-category="<?php echo esc_attr( (string) $preselect['category'] ); ?>"
	data-preselect-service="<?php echo esc_attr( (string) $preselect['service'] ); ?>"
	data-preselect-staff="<?php echo esc_attr( (string) $preselect['staff'] ); ?>"
	data-show-prices="<?php echo $show_prices ? '1' : '0'; ?>"
	data-show-staff="<?php echo $show_staff ? '1' : '0'; ?>"
	data-require-email="<?php echo $require_email ? '1' : '0'; ?>"
	data-require-kvkk="<?php echo $require_kvkk ? '1' : '0'; ?>"
	data-min-date="<?php echo esc_attr( $min_date ); ?>"
	data-max-date="<?php echo esc_attr( $max_date ); ?>"
	data-max-items="<?php echo esc_attr( (string) $max_items ); ?>"
>
	<?php
	/*
	 * Ön yüklenen veri. JSON_HEX_* bayrakları, veride bulunabilecek
	 * "</script>" gibi dizilerin script bloğunu kapatmasını engeller.
	 */
	?>
	<script type="application/json" data-kfr-bootstrap>
		<?php echo wp_json_encode( $bootstrap, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ); ?>
	</script>

	<?php if ( $show_title ) : ?>
		<header class="kfr-wizard__header">
			<h2 class="kfr-wizard__title"><?php echo esc_html( $kfr_title ); ?></h2>
			<p class="kfr-wizard__subtitle">
				<?php esc_html_e( 'Dilediğiniz kadar hizmet seçin, tek randevuda tamamlayın.', 'kuafor-randevu' ); ?>
			</p>
		</header>
	<?php endif; ?>

	<div class="kfr-progress" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0">
		<div class="kfr-progress__bar" data-kfr-progress-bar></div>
	</div>

	<nav class="kfr-steps" aria-label="<?php esc_attr_e( 'Randevu adımları', 'kuafor-randevu' ); ?>">
		<ol class="kfr-steps__list">
			<?php foreach ( $steps as $kfr_index => $kfr_step ) : ?>
				<li
					class="kfr-steps__item<?php echo 0 === $kfr_index ? ' kfr-steps__item--active' : ''; ?>"
					data-kfr-step-indicator="<?php echo esc_attr( $kfr_step['key'] ); ?>"
				>
					<span class="kfr-steps__badge"><?php echo esc_html( (string) ( $kfr_index + 1 ) ); ?></span>
					<span class="kfr-steps__label"><?php echo esc_html( $kfr_step['label'] ); ?></span>
				</li>
			<?php endforeach; ?>
		</ol>
	</nav>

	<div class="kfr-alert" data-kfr-alert role="alert" hidden></div>

	<div class="kfr-wizard__body">

		<!-- ADIM: KATEGORİ -->
		<section class="kfr-step" data-kfr-step="category" hidden>
			<h3 class="kfr-step__title"><?php esc_html_e( 'Hangi kategoriden hizmet almak istersiniz?', 'kuafor-randevu' ); ?></h3>
			<p class="kfr-step__hint"><?php esc_html_e( 'Bir kategori seçin, ardından istediğiniz kadar hizmet ekleyebilirsiniz.', 'kuafor-randevu' ); ?></p>
			<div class="kfr-grid kfr-grid--categories" data-kfr-categories></div>
		</section>

		<!-- ADIM: HİZMETLER (ÇOKLU SEÇİM) -->
		<section class="kfr-step" data-kfr-step="services" hidden>
			<h3 class="kfr-step__title"><?php esc_html_e( 'Hizmetlerinizi seçin', 'kuafor-randevu' ); ?></h3>
			<p class="kfr-step__hint">
				<?php
				printf(
					/* translators: %d: azami hizmet sayısı */
					esc_html__( 'Birden fazla hizmet seçebilirsiniz. Tek randevuda en fazla %d hizmet alınabilir.', 'kuafor-randevu' ),
					(int) $max_items
				);
				?>
			</p>

			<div class="kfr-grid kfr-grid--services" data-kfr-services></div>

			<div class="kfr-mt">
				<button type="button" class="kfr-btn kfr-btn--ghost" data-kfr-change-category hidden>
					<?php esc_html_e( 'Başka kategoriden de ekle', 'kuafor-randevu' ); ?>
				</button>
			</div>

			<!-- Sepet -->
			<div class="kfr-cart" data-kfr-cart>
				<div class="kfr-cart__header">
					<span class="kfr-cart__title"><?php esc_html_e( 'Seçilen Hizmetler', 'kuafor-randevu' ); ?></span>
					<span class="kfr-cart__count" data-kfr-cart-count>0</span>
				</div>

				<div class="kfr-cart__list" data-kfr-cart-list></div>

				<div class="kfr-cart__footer" data-kfr-cart-footer hidden>
					<div class="kfr-cart__totals">
						<span class="kfr-cart__total-label"><?php esc_html_e( 'Toplam', 'kuafor-randevu' ); ?></span>
						<span class="kfr-cart__total-duration" data-kfr-cart-duration></span>
					</div>
					<span class="kfr-cart__total-price" data-kfr-cart-price></span>
				</div>
			</div>
		</section>

		<!-- ADIM: PERSONEL ATAMASI -->
		<section class="kfr-step" data-kfr-step="staff" hidden>
			<h3 class="kfr-step__title"><?php esc_html_e( 'Personel tercihiniz', 'kuafor-randevu' ); ?></h3>
			<p class="kfr-step__hint"><?php esc_html_e( 'Her hizmet için ayrı personel seçebilir veya bize bırakabilirsiniz.', 'kuafor-randevu' ); ?></p>
			<div data-kfr-assignments></div>
		</section>

		<!-- ADIM: TARİH -->
		<section class="kfr-step" data-kfr-step="date" hidden>
			<h3 class="kfr-step__title"><?php esc_html_e( 'Tarih seçin', 'kuafor-randevu' ); ?></h3>
			<p class="kfr-step__hint" data-kfr-date-hint></p>

			<div class="kfr-calendar" data-kfr-calendar>
				<div class="kfr-calendar__head">
					<button type="button" class="kfr-calendar__nav" data-kfr-cal-prev
						aria-label="<?php esc_attr_e( 'Önceki ay', 'kuafor-randevu' ); ?>">&#8249;</button>
					<span class="kfr-calendar__title" data-kfr-cal-title></span>
					<button type="button" class="kfr-calendar__nav" data-kfr-cal-next
						aria-label="<?php esc_attr_e( 'Sonraki ay', 'kuafor-randevu' ); ?>">&#8250;</button>
				</div>
				<div class="kfr-calendar__weekdays" data-kfr-cal-weekdays></div>
				<div class="kfr-calendar__grid" data-kfr-cal-grid></div>
			</div>

			<p class="kfr-hint">
				<?php
				printf(
					/* translators: 1: en erken tarih, 2: en geç tarih */
					esc_html__( 'Randevu alabileceğiniz tarih aralığı: %1$s – %2$s', 'kuafor-randevu' ),
					esc_html( \KuaforRandevu\Support\Formatter::date( $min_date, false ) ),
					esc_html( \KuaforRandevu\Support\Formatter::date( $max_date, false ) )
				);
				?>
			</p>
		</section>

		<!-- ADIM: SAAT -->
		<section class="kfr-step" data-kfr-step="time" hidden>
			<h3 class="kfr-step__title"><?php esc_html_e( 'Başlangıç saatini seçin', 'kuafor-randevu' ); ?></h3>
			<p class="kfr-step__hint" data-kfr-time-hint></p>

			<div class="kfr-legend">
				<span class="kfr-legend__item">
					<i class="kfr-legend__dot kfr-legend__dot--free"></i>
					<?php esc_html_e( 'Müsait', 'kuafor-randevu' ); ?>
				</span>
				<span class="kfr-legend__item">
					<i class="kfr-legend__dot kfr-legend__dot--busy"></i>
					<?php esc_html_e( 'Dolu', 'kuafor-randevu' ); ?>
				</span>
			</div>

			<div data-kfr-slots></div>
		</section>

		<!-- ADIM: BİLGİLER -->
		<section class="kfr-step" data-kfr-step="details" hidden>
			<h3 class="kfr-step__title"><?php esc_html_e( 'İletişim bilgileriniz', 'kuafor-randevu' ); ?></h3>
			<p class="kfr-step__hint"><?php esc_html_e( 'Randevunuzu onaylayabilmemiz için size ulaşmamız gerekiyor.', 'kuafor-randevu' ); ?></p>

			<form class="kfr-form" data-kfr-form novalidate>
				<div class="kfr-form__row">
					<div class="kfr-field">
						<label class="kfr-field__label" for="<?php echo esc_attr( $instance_id ); ?>-first">
							<?php esc_html_e( 'Ad', 'kuafor-randevu' ); ?>
							<span class="kfr-field__required">*</span>
						</label>
						<input type="text" class="kfr-input" id="<?php echo esc_attr( $instance_id ); ?>-first"
							name="first_name" autocomplete="given-name" required
							placeholder="<?php esc_attr_e( 'Adınız', 'kuafor-randevu' ); ?>">
						<span class="kfr-field__error" data-kfr-error="first_name"></span>
					</div>

					<div class="kfr-field">
						<label class="kfr-field__label" for="<?php echo esc_attr( $instance_id ); ?>-last">
							<?php esc_html_e( 'Soyad', 'kuafor-randevu' ); ?>
							<span class="kfr-field__required">*</span>
						</label>
						<input type="text" class="kfr-input" id="<?php echo esc_attr( $instance_id ); ?>-last"
							name="last_name" autocomplete="family-name" required
							placeholder="<?php esc_attr_e( 'Soyadınız', 'kuafor-randevu' ); ?>">
						<span class="kfr-field__error" data-kfr-error="last_name"></span>
					</div>
				</div>

				<div class="kfr-form__row">
					<div class="kfr-field">
						<label class="kfr-field__label" for="<?php echo esc_attr( $instance_id ); ?>-phone">
							<?php esc_html_e( 'Telefon', 'kuafor-randevu' ); ?>
							<span class="kfr-field__required">*</span>
						</label>
						<input type="tel" class="kfr-input" id="<?php echo esc_attr( $instance_id ); ?>-phone"
							name="phone" inputmode="tel" autocomplete="tel" required
							placeholder="0532 123 45 67" data-kfr-phone>
						<span class="kfr-field__error" data-kfr-error="phone"></span>
					</div>

					<div class="kfr-field">
						<label class="kfr-field__label" for="<?php echo esc_attr( $instance_id ); ?>-email">
							<?php esc_html_e( 'E-Posta', 'kuafor-randevu' ); ?>
							<?php if ( $require_email ) : ?>
								<span class="kfr-field__required">*</span>
							<?php else : ?>
								<span class="kfr-field__optional"><?php esc_html_e( '(isteğe bağlı)', 'kuafor-randevu' ); ?></span>
							<?php endif; ?>
						</label>
						<input type="email" class="kfr-input" id="<?php echo esc_attr( $instance_id ); ?>-email"
							name="email" autocomplete="email" <?php echo $require_email ? 'required' : ''; ?>
							placeholder="ornek@eposta.com">
						<span class="kfr-field__error" data-kfr-error="email"></span>
					</div>
				</div>

				<div class="kfr-field">
					<label class="kfr-field__label" for="<?php echo esc_attr( $instance_id ); ?>-note">
						<?php esc_html_e( 'Notunuz', 'kuafor-randevu' ); ?>
						<span class="kfr-field__optional"><?php esc_html_e( '(isteğe bağlı)', 'kuafor-randevu' ); ?></span>
					</label>
					<textarea class="kfr-input kfr-input--textarea" id="<?php echo esc_attr( $instance_id ); ?>-note"
						name="note" rows="3" maxlength="500"
						placeholder="<?php esc_attr_e( 'Belirtmek istediğiniz bir konu varsa yazabilirsiniz.', 'kuafor-randevu' ); ?>"></textarea>
				</div>

				<?php if ( $require_kvkk ) : ?>
					<div class="kfr-field kfr-consent">
						<label class="kfr-checkbox">
							<input type="checkbox" class="kfr-checkbox__input" name="kvkk_consent" value="1" data-kfr-kvkk required>
							<span class="kfr-checkbox__box" aria-hidden="true"></span>
							<span class="kfr-checkbox__text"><?php echo wp_kses_post( $kvkk_text ); ?></span>
						</label>
						<span class="kfr-field__error" data-kfr-error="kvkk_consent"></span>
					</div>
				<?php endif; ?>
			</form>
		</section>

		<!-- ADIM: ONAY -->
		<section class="kfr-step" data-kfr-step="confirm" hidden>
			<h3 class="kfr-step__title"><?php esc_html_e( 'Randevu özeti', 'kuafor-randevu' ); ?></h3>
			<p class="kfr-step__hint"><?php esc_html_e( 'Bilgileri kontrol edip randevunuzu oluşturun.', 'kuafor-randevu' ); ?></p>
			<div class="kfr-summary" data-kfr-summary></div>
		</section>

		<!-- BAŞARI EKRANI -->
		<section class="kfr-step kfr-success" data-kfr-step="success" hidden>
			<div class="kfr-success__icon" aria-hidden="true">
				<svg viewBox="0 0 52 52" width="72" height="72">
					<circle class="kfr-success__circle" cx="26" cy="26" r="24" fill="none" />
					<path class="kfr-success__check" fill="none" d="M14 27l8 8 16-16" />
				</svg>
			</div>
			<h3 class="kfr-success__title"><?php esc_html_e( 'Randevunuz oluşturuldu!', 'kuafor-randevu' ); ?></h3>
			<p class="kfr-success__message" data-kfr-success-message></p>
			<div class="kfr-success__details" data-kfr-success-details></div>
			<div class="kfr-success__contact" data-kfr-success-contact></div>
		</section>

		<div class="kfr-loader" data-kfr-loader hidden>
			<span class="kfr-loader__spinner" aria-hidden="true"></span>
			<span class="kfr-loader__text"><?php esc_html_e( 'Yükleniyor…', 'kuafor-randevu' ); ?></span>
		</div>
	</div>

	<footer class="kfr-wizard__footer" data-kfr-footer>
		<button type="button" class="kfr-btn kfr-btn--ghost" data-kfr-prev>
			<span aria-hidden="true">&#8592;</span> <?php esc_html_e( 'Geri', 'kuafor-randevu' ); ?>
		</button>

		<div class="kfr-wizard__mini" data-kfr-mini-summary></div>

		<button type="button" class="kfr-btn kfr-btn--primary" data-kfr-next>
			<span data-kfr-next-label><?php esc_html_e( 'Devam Et', 'kuafor-randevu' ); ?></span>
			<span aria-hidden="true">&#8594;</span>
		</button>
	</footer>
</div>
