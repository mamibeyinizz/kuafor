<?php
/**
 * Personel yönetimi ekranı.
 *
 * @package KuaforRandevu
 *
 * @var \KuaforRandevu\Models\Staff[]                    $staff            Personel listesi.
 * @var array<string, array<int, array<string, mixed>>>  $grouped_services Kategoriye göre hizmetler.
 * @var array<int, array<string, mixed>>                 $categories       Kategoriler.
 * @var array<int, string>                               $day_names        Gün adları.
 * @var \KuaforRandevu\Repositories\StaffRepository      $repository       Personel deposu.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wrap kfr-app">

	<div class="kfr-page-head">
		<div>
			<h1 class="kfr-page-head__title"><?php esc_html_e( 'Personeller', 'kuafor-randevu' ); ?></h1>
			<p class="kfr-page-head__subtitle">
				<?php esc_html_e( 'Her personel yalnızca yetkili olduğu hizmetler için randevu alabilir.', 'kuafor-randevu' ); ?>
			</p>
		</div>
		<div class="kfr-page-head__actions">
			<button type="button" class="kfr-btn kfr-btn--primary" data-kfr-staff-new>
				+ <?php esc_html_e( 'Personel Ekle', 'kuafor-randevu' ); ?>
			</button>
		</div>
	</div>

	<?php if ( empty( $grouped_services ) ) : ?>
		<div class="kfr-inline-alert kfr-inline-alert--warning">
			<?php esc_html_e( 'Henüz hizmet tanımlamadınız. Personele hizmet atayabilmek için önce hizmet eklemelisiniz.', 'kuafor-randevu' ); ?>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=kfr-services' ) ); ?>">
				<?php esc_html_e( 'Hizmet ekle →', 'kuafor-randevu' ); ?>
			</a>
		</div>
	<?php endif; ?>

	<?php if ( empty( $staff ) ) : ?>
		<div class="kfr-card">
			<div class="kfr-empty-state">
				<div class="kfr-empty-state__icon">💇</div>
				<div class="kfr-empty-state__title"><?php esc_html_e( 'Henüz personel eklenmemiş', 'kuafor-randevu' ); ?></div>
				<p><?php esc_html_e( 'Randevu alınabilmesi için en az bir aktif personel gereklidir.', 'kuafor-randevu' ); ?></p>
			</div>
		</div>
	<?php else : ?>
		<div class="kfr-people">
			<?php foreach ( $staff as $kfr_member ) : ?>
				<?php
				$kfr_id       = $kfr_member->id();
				$kfr_services = $repository->get_service_ids( $kfr_id );
				$kfr_schedule = $repository->get_schedule( $kfr_id );

				$kfr_working_days = array();

				foreach ( $kfr_schedule as $kfr_day => $kfr_config ) {
					if ( ! empty( $kfr_config['is_working'] ) ) {
						$kfr_working_days[] = $day_names[ $kfr_day ] ?? '';
					}
				}
				?>
				<div class="kfr-people__card<?php echo $kfr_member->get( 'is_active' ) ? '' : ' kfr-people__card--inactive'; ?>"
					data-kfr-staff-card="<?php echo esc_attr( (string) $kfr_id ); ?>">

					<div class="kfr-people__head">
						<span class="kfr-avatar kfr-avatar--lg kfr-avatar--tinted"
							data-kfr-color="<?php echo esc_attr( (string) $kfr_member->get( 'color', '#7c3aed' ) ); ?>">
							<?php if ( $kfr_member->photo_url( 'thumbnail' ) ) : ?>
								<img src="<?php echo esc_url( $kfr_member->photo_url( 'thumbnail' ) ); ?>" alt="">
							<?php else : ?>
								<?php echo esc_html( $kfr_member->initials() ); ?>
							<?php endif; ?>
						</span>
						<div>
							<div class="kfr-people__name"><?php echo esc_html( $kfr_member->full_name() ); ?></div>
							<?php if ( $kfr_member->get( 'title' ) ) : ?>
								<div class="kfr-people__title"><?php echo esc_html( (string) $kfr_member->get( 'title' ) ); ?></div>
							<?php endif; ?>
							<?php if ( ! $kfr_member->get( 'is_active' ) ) : ?>
								<span class="kfr-badge kfr-badge--neutral"><?php esc_html_e( 'Pasif', 'kuafor-randevu' ); ?></span>
							<?php endif; ?>
						</div>
					</div>

					<?php if ( $kfr_member->get( 'specialty' ) ) : ?>
						<p class="kfr-muted kfr-mb-0"><?php echo esc_html( (string) $kfr_member->get( 'specialty' ) ); ?></p>
					<?php endif; ?>

					<div class="kfr-people__tags">
						<span class="kfr-badge kfr-badge--soft">
							<?php
							printf(
								/* translators: %d: hizmet sayısı */
								esc_html__( '%d hizmet', 'kuafor-randevu' ),
								count( $kfr_services )
							);
							?>
						</span>
						<span class="kfr-badge kfr-badge--neutral">
							<?php
							printf(
								/* translators: %d: çalışma günü sayısı */
								esc_html__( 'Haftada %d gün', 'kuafor-randevu' ),
								count( $kfr_working_days )
							);
							?>
						</span>
					</div>

					<?php if ( $kfr_member->get( 'phone' ) ) : ?>
						<p class="kfr-muted kfr-mb-0">
							📞 <?php echo esc_html( \KuaforRandevu\Support\Formatter::phone( (string) $kfr_member->get( 'phone' ) ) ); ?>
						</p>
					<?php endif; ?>

					<div class="kfr-flex kfr-gap kfr-mt">
						<button type="button" class="kfr-btn kfr-btn--sm"
							data-kfr-staff-edit="<?php echo esc_attr( (string) $kfr_id ); ?>">
							<?php esc_html_e( 'Düzenle', 'kuafor-randevu' ); ?>
						</button>
						<button type="button" class="kfr-btn kfr-btn--sm"
							data-kfr-staff-timeoff="<?php echo esc_attr( (string) $kfr_id ); ?>">
							<?php esc_html_e( 'İzinler', 'kuafor-randevu' ); ?>
						</button>
						<button type="button" class="kfr-btn kfr-btn--sm kfr-btn--danger"
							data-kfr-staff-delete="<?php echo esc_attr( (string) $kfr_id ); ?>">
							<?php esc_html_e( 'Sil', 'kuafor-randevu' ); ?>
						</button>
					</div>
				</div>
			<?php endforeach; ?>
		</div>
	<?php endif; ?>

	<!-- Personel düzenleme formu şablonu -->
	<template data-kfr-staff-form>
		<form data-kfr-form-staff>
			<input type="hidden" name="id" value="0">

			<div class="kfr-flex kfr-gap kfr-mb kfr-align-center">
				<div class="kfr-media">
					<div class="kfr-media__preview">+</div>
					<input type="hidden" name="photo_id" value="0">
					<div class="kfr-flex kfr-gap">
						<button type="button" class="kfr-btn kfr-btn--sm" data-kfr-media>
							<?php esc_html_e( 'Fotoğraf Seç', 'kuafor-randevu' ); ?>
						</button>
						<button type="button" class="kfr-btn kfr-btn--sm" data-kfr-media-clear>
							<?php esc_html_e( 'Kaldır', 'kuafor-randevu' ); ?>
						</button>
					</div>
				</div>
			</div>

			<div class="kfr-grid-2">
				<div class="kfr-field">
					<label class="kfr-field__label" for="kfr-s-first"><?php esc_html_e( 'Ad', 'kuafor-randevu' ); ?> *</label>
					<input type="text" class="kfr-input" id="kfr-s-first" name="first_name" required>
				</div>
				<div class="kfr-field">
					<label class="kfr-field__label" for="kfr-s-last"><?php esc_html_e( 'Soyad', 'kuafor-randevu' ); ?></label>
					<input type="text" class="kfr-input" id="kfr-s-last" name="last_name">
				</div>
				<div class="kfr-field">
					<label class="kfr-field__label" for="kfr-s-title"><?php esc_html_e( 'Ünvan', 'kuafor-randevu' ); ?></label>
					<input type="text" class="kfr-input" id="kfr-s-title" name="title"
						placeholder="<?php esc_attr_e( 'Örn: Kıdemli Kuaför', 'kuafor-randevu' ); ?>">
				</div>
				<div class="kfr-field">
					<label class="kfr-field__label" for="kfr-s-specialty"><?php esc_html_e( 'Uzmanlık', 'kuafor-randevu' ); ?></label>
					<input type="text" class="kfr-input" id="kfr-s-specialty" name="specialty"
						placeholder="<?php esc_attr_e( 'Örn: Balyaj, Ombre', 'kuafor-randevu' ); ?>">
				</div>
				<div class="kfr-field">
					<label class="kfr-field__label" for="kfr-s-phone"><?php esc_html_e( 'Telefon', 'kuafor-randevu' ); ?></label>
					<input type="tel" class="kfr-input" id="kfr-s-phone" name="phone">
				</div>
				<div class="kfr-field">
					<label class="kfr-field__label" for="kfr-s-email"><?php esc_html_e( 'E-Posta', 'kuafor-randevu' ); ?></label>
					<input type="email" class="kfr-input" id="kfr-s-email" name="email">
				</div>
				<div class="kfr-field">
					<label class="kfr-field__label" for="kfr-s-color"><?php esc_html_e( 'Takvim Rengi', 'kuafor-randevu' ); ?></label>
					<input type="color" class="kfr-input" id="kfr-s-color" name="color" value="#7c3aed">
				</div>
				<div class="kfr-field">
					<label class="kfr-field__label"><?php esc_html_e( 'Durum', 'kuafor-randevu' ); ?></label>
					<label class="kfr-switch">
						<input type="checkbox" name="is_active" value="1" checked>
						<span class="kfr-switch__track"></span>
						<span><?php esc_html_e( 'Aktif', 'kuafor-randevu' ); ?></span>
					</label>
				</div>
			</div>

			<!-- Yetkili olduğu hizmetler -->
			<fieldset class="kfr-fieldset">
				<legend class="kfr-fieldset__legend"><?php esc_html_e( 'Yetkili Olduğu Hizmetler', 'kuafor-randevu' ); ?></legend>

				<?php if ( empty( $grouped_services ) ) : ?>
					<p class="kfr-muted"><?php esc_html_e( 'Henüz hizmet tanımlanmamış.', 'kuafor-randevu' ); ?></p>
				<?php endif; ?>

				<?php foreach ( $grouped_services as $kfr_category => $kfr_items ) : ?>
					<p class="kfr-field__label kfr-mt"><?php echo esc_html( (string) $kfr_category ); ?></p>
					<div class="kfr-checks">
						<?php foreach ( $kfr_items as $kfr_service ) : ?>
							<label class="kfr-check">
								<input type="checkbox" name="service_ids[]"
									value="<?php echo esc_attr( (string) $kfr_service['id'] ); ?>">
								<span><?php echo esc_html( (string) $kfr_service['name'] ); ?></span>
								<span class="kfr-check__meta"><?php echo esc_html( (string) $kfr_service['duration'] ); ?> dk</span>
							</label>
						<?php endforeach; ?>
					</div>
				<?php endforeach; ?>
			</fieldset>

			<!-- Haftalık mesai -->
			<fieldset class="kfr-fieldset">
				<legend class="kfr-fieldset__legend"><?php esc_html_e( 'Haftalık Çalışma Saatleri', 'kuafor-randevu' ); ?></legend>

				<div class="kfr-schedule">
					<?php foreach ( $day_names as $kfr_day => $kfr_day_name ) : ?>
						<div class="kfr-schedule__row" data-day="<?php echo esc_attr( (string) $kfr_day ); ?>">
							<label class="kfr-switch">
								<input type="checkbox" name="schedule[<?php echo esc_attr( (string) $kfr_day ); ?>][is_working]"
									value="1" data-kfr-day-toggle>
								<span class="kfr-switch__track"></span>
								<span><?php echo esc_html( $kfr_day_name ); ?></span>
							</label>

							<div class="kfr-schedule__times">
								<input type="time" name="schedule[<?php echo esc_attr( (string) $kfr_day ); ?>][start_time]" value="09:00">
								<span>–</span>
								<input type="time" name="schedule[<?php echo esc_attr( (string) $kfr_day ); ?>][end_time]" value="19:00">
								<span class="kfr-muted"><?php esc_html_e( 'Mola:', 'kuafor-randevu' ); ?></span>
								<input type="time" name="schedule[<?php echo esc_attr( (string) $kfr_day ); ?>][break_start]">
								<span>–</span>
								<input type="time" name="schedule[<?php echo esc_attr( (string) $kfr_day ); ?>][break_end]">
							</div>
						</div>
					<?php endforeach; ?>
				</div>

				<p class="kfr-field__help kfr-mt">
					<?php esc_html_e( 'Mola saatleri boş bırakılırsa gün boyunca kesintisiz randevu alınabilir. Mola aralığındaki saatler randevuya kapatılır.', 'kuafor-randevu' ); ?>
				</p>
			</fieldset>
		</form>
	</template>

	<!-- İzin yönetimi şablonu -->
	<template data-kfr-timeoff-form>
		<div class="kfr-fieldset">
			<div class="kfr-grid-2">
				<div class="kfr-field">
					<label class="kfr-field__label" for="kfr-t-start"><?php esc_html_e( 'Başlangıç', 'kuafor-randevu' ); ?> *</label>
					<input type="date" class="kfr-input" id="kfr-t-start" name="start_date">
				</div>
				<div class="kfr-field">
					<label class="kfr-field__label" for="kfr-t-end"><?php esc_html_e( 'Bitiş', 'kuafor-randevu' ); ?></label>
					<input type="date" class="kfr-input" id="kfr-t-end" name="end_date">
				</div>
				<div class="kfr-field">
					<label class="kfr-field__label" for="kfr-t-tstart"><?php esc_html_e( 'Saat (kısmi izin)', 'kuafor-randevu' ); ?></label>
					<input type="time" class="kfr-input" id="kfr-t-tstart" name="start_time">
				</div>
				<div class="kfr-field">
					<label class="kfr-field__label" for="kfr-t-tend"><?php esc_html_e( 'Bitiş saati', 'kuafor-randevu' ); ?></label>
					<input type="time" class="kfr-input" id="kfr-t-tend" name="end_time">
				</div>
			</div>
			<div class="kfr-field">
				<label class="kfr-field__label" for="kfr-t-reason"><?php esc_html_e( 'Açıklama', 'kuafor-randevu' ); ?></label>
				<input type="text" class="kfr-input" id="kfr-t-reason" name="reason"
					placeholder="<?php esc_attr_e( 'Örn: Yıllık izin', 'kuafor-randevu' ); ?>">
			</div>
			<p class="kfr-field__help">
				<?php esc_html_e( 'Saat alanları boş bırakılırsa izin tüm günü kapsar. Doldurulursa yalnızca o saat aralığı randevuya kapatılır.', 'kuafor-randevu' ); ?>
			</p>
			<button type="button" class="kfr-btn kfr-btn--primary" data-kfr-timeoff-add>
				<?php esc_html_e( 'İzin Ekle', 'kuafor-randevu' ); ?>
			</button>
		</div>

		<h3 class="kfr-card__title kfr-mt"><?php esc_html_e( 'Mevcut İzinler', 'kuafor-randevu' ); ?></h3>
		<div data-kfr-timeoff-list></div>
	</template>
</div>
