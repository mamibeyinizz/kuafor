<?php
/**
 * Takvim ekranı.
 *
 * @package KuaforRandevu
 *
 * @var \KuaforRandevu\Models\Staff[]     $staff    Aktif personel.
 * @var array<int, array<string, mixed>>  $services Hizmetler.
 * @var string                            $today    Bugünün tarihi.
 * @var string                            $view     Varsayılan görünüm.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wrap kfr-app">

	<div class="kfr-page-head">
		<div>
			<h1 class="kfr-page-head__title"><?php esc_html_e( 'Takvim', 'kuafor-randevu' ); ?></h1>
			<p class="kfr-page-head__subtitle">
				<?php esc_html_e( 'Boş bir saate tıklayarak hızlı randevu oluşturabilirsiniz.', 'kuafor-randevu' ); ?>
			</p>
		</div>
	</div>

	<div data-kfr-calendar-app data-view="<?php echo esc_attr( $view ); ?>">

		<div class="kfr-cal-toolbar">
			<div class="kfr-cal-nav">
				<button type="button" class="kfr-btn kfr-btn--icon" data-kfr-cal-prev
					aria-label="<?php esc_attr_e( 'Önceki', 'kuafor-randevu' ); ?>">&#8249;</button>
				<button type="button" class="kfr-btn" data-kfr-cal-today>
					<?php esc_html_e( 'Bugün', 'kuafor-randevu' ); ?>
				</button>
				<button type="button" class="kfr-btn kfr-btn--icon" data-kfr-cal-next
					aria-label="<?php esc_attr_e( 'Sonraki', 'kuafor-randevu' ); ?>">&#8250;</button>
				<span class="kfr-cal-title" data-kfr-cal-title></span>
			</div>

			<div class="kfr-flex kfr-gap kfr-wrap">
				<select class="kfr-select" data-kfr-cal-staff aria-label="<?php esc_attr_e( 'Personel filtresi', 'kuafor-randevu' ); ?>">
					<option value="0"><?php esc_html_e( 'Tüm personel', 'kuafor-randevu' ); ?></option>
					<?php foreach ( $staff as $kfr_member ) : ?>
						<option value="<?php echo esc_attr( (string) $kfr_member->id() ); ?>">
							<?php echo esc_html( $kfr_member->full_name() ); ?>
						</option>
					<?php endforeach; ?>
				</select>

				<div class="kfr-cal-views">
					<button type="button" class="kfr-cal-views__btn<?php echo 'day' === $view ? ' kfr-cal-views__btn--active' : ''; ?>" data-kfr-cal-view="day">
						<?php esc_html_e( 'Gün', 'kuafor-randevu' ); ?>
					</button>
					<button type="button" class="kfr-cal-views__btn<?php echo 'week' === $view ? ' kfr-cal-views__btn--active' : ''; ?>" data-kfr-cal-view="week">
						<?php esc_html_e( 'Hafta', 'kuafor-randevu' ); ?>
					</button>
					<button type="button" class="kfr-cal-views__btn<?php echo 'month' === $view ? ' kfr-cal-views__btn--active' : ''; ?>" data-kfr-cal-view="month">
						<?php esc_html_e( 'Ay', 'kuafor-randevu' ); ?>
					</button>
				</div>
			</div>
		</div>

		<div class="kfr-cal" data-kfr-cal-grid></div>

		<div class="kfr-cal-legend">
			<span class="kfr-cal-legend__item kfr-cal-legend__item--confirmed">
				<i class="kfr-cal-legend__swatch"></i> <?php esc_html_e( 'Onaylandı', 'kuafor-randevu' ); ?>
			</span>
			<span class="kfr-cal-legend__item kfr-cal-legend__item--pending">
				<i class="kfr-cal-legend__swatch"></i> <?php esc_html_e( 'Beklemede (çizgili)', 'kuafor-randevu' ); ?>
			</span>
			<span class="kfr-cal-legend__item kfr-cal-legend__item--completed">
				<i class="kfr-cal-legend__swatch"></i> <?php esc_html_e( 'Tamamlandı', 'kuafor-randevu' ); ?>
			</span>
			<span class="kfr-cal-legend__item kfr-cal-legend__item--holiday">
				<i class="kfr-cal-legend__swatch"></i> <?php esc_html_e( 'Tatil günü', 'kuafor-randevu' ); ?>
			</span>
		</div>
	</div>

	<!-- Hızlı randevu formu şablonu (yan panele kopyalanır) -->
	<template data-kfr-quick-form>
		<div class="kfr-grid-2">
			<div class="kfr-field">
				<label class="kfr-field__label" for="kfr-q-service"><?php esc_html_e( 'Hizmet', 'kuafor-randevu' ); ?> *</label>
				<select class="kfr-select" id="kfr-q-service" name="service_id">
					<option value=""><?php esc_html_e( 'Seçiniz', 'kuafor-randevu' ); ?></option>
					<?php foreach ( $services as $kfr_service ) : ?>
						<option value="<?php echo esc_attr( (string) $kfr_service['id'] ); ?>">
							<?php
							echo esc_html(
								(string) ( $kfr_service['category_name'] ?? '' ) . ' — ' . (string) $kfr_service['name']
							);
							?>
						</option>
					<?php endforeach; ?>
				</select>
			</div>

			<div class="kfr-field">
				<label class="kfr-field__label" for="kfr-q-staff"><?php esc_html_e( 'Personel', 'kuafor-randevu' ); ?></label>
				<select class="kfr-select" id="kfr-q-staff" name="staff_id">
					<option value="0"><?php esc_html_e( 'İlk müsait personel', 'kuafor-randevu' ); ?></option>
					<?php foreach ( $staff as $kfr_member ) : ?>
						<option value="<?php echo esc_attr( (string) $kfr_member->id() ); ?>">
							<?php echo esc_html( $kfr_member->full_name() ); ?>
						</option>
					<?php endforeach; ?>
				</select>
			</div>

			<div class="kfr-field">
				<label class="kfr-field__label" for="kfr-q-date"><?php esc_html_e( 'Tarih', 'kuafor-randevu' ); ?> *</label>
				<input type="date" class="kfr-input" id="kfr-q-date" name="date" value="<?php echo esc_attr( $today ); ?>">
			</div>

			<div class="kfr-field">
				<label class="kfr-field__label" for="kfr-q-time"><?php esc_html_e( 'Saat', 'kuafor-randevu' ); ?> *</label>
				<select class="kfr-select" id="kfr-q-time" name="time">
					<option value=""><?php esc_html_e( 'Önce hizmet ve tarih seçiniz', 'kuafor-randevu' ); ?></option>
				</select>
			</div>

			<div class="kfr-field">
				<label class="kfr-field__label" for="kfr-q-first"><?php esc_html_e( 'Ad', 'kuafor-randevu' ); ?> *</label>
				<input type="text" class="kfr-input" id="kfr-q-first" name="first_name">
			</div>

			<div class="kfr-field">
				<label class="kfr-field__label" for="kfr-q-last"><?php esc_html_e( 'Soyad', 'kuafor-randevu' ); ?></label>
				<input type="text" class="kfr-input" id="kfr-q-last" name="last_name">
			</div>

			<div class="kfr-field">
				<label class="kfr-field__label" for="kfr-q-phone"><?php esc_html_e( 'Telefon', 'kuafor-randevu' ); ?> *</label>
				<input type="tel" class="kfr-input" id="kfr-q-phone" name="phone" placeholder="0532 123 45 67">
			</div>

			<div class="kfr-field">
				<label class="kfr-field__label" for="kfr-q-email"><?php esc_html_e( 'E-Posta', 'kuafor-randevu' ); ?></label>
				<input type="email" class="kfr-input" id="kfr-q-email" name="email">
			</div>
		</div>

		<div class="kfr-field">
			<label class="kfr-field__label" for="kfr-q-note"><?php esc_html_e( 'Müşteri notu', 'kuafor-randevu' ); ?></label>
			<textarea class="kfr-textarea" id="kfr-q-note" name="note" rows="2"></textarea>
		</div>

		<div class="kfr-field">
			<label class="kfr-field__label" for="kfr-q-admin-note"><?php esc_html_e( 'Personel notu', 'kuafor-randevu' ); ?></label>
			<textarea class="kfr-textarea" id="kfr-q-admin-note" name="admin_note" rows="2"
				placeholder="<?php esc_attr_e( 'Yalnızca panelde görünür', 'kuafor-randevu' ); ?>"></textarea>
		</div>
	</template>
</div>
