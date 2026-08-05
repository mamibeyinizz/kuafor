<?php
/**
 * Hizmet ve kategori yönetimi ekranı.
 *
 * @package KuaforRandevu
 *
 * @var array<int, array<string, mixed>> $categories      Kategoriler.
 * @var array<int, array<string, mixed>> $services        Hizmetler.
 * @var \KuaforRandevu\Models\Staff[]    $staff           Personel.
 * @var array<int, int[]>                $staff_map       Hizmet => personel kimlikleri.
 * @var int                              $active_category Seçili kategori.
 */

use KuaforRandevu\Support\Formatter;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$kfr_base = admin_url( 'admin.php?page=kfr-services' );

// Görüntülenecek hizmetleri filtrele.
$kfr_visible = $services;

if ( $active_category > 0 ) {
	$kfr_visible = array_values(
		array_filter(
			$services,
			static function ( $service ) use ( $active_category ) {
				return (int) $service['category_id'] === $active_category;
			}
		)
	);
}
?>
<div class="wrap kfr-app">

	<div class="kfr-page-head">
		<div>
			<h1 class="kfr-page-head__title"><?php esc_html_e( 'Hizmetler', 'kuafor-randevu' ); ?></h1>
			<p class="kfr-page-head__subtitle">
				<?php esc_html_e( 'Kategoriler ve her kategorideki hizmetleri yönetin.', 'kuafor-randevu' ); ?>
			</p>
		</div>
	</div>

	<div class="kfr-split">

		<!-- Kategoriler -->
		<div class="kfr-card">
			<div class="kfr-card__head">
				<h2 class="kfr-card__title"><?php esc_html_e( 'Kategoriler', 'kuafor-randevu' ); ?></h2>
			</div>

			<div class="kfr-card__body kfr-card__body--flush">
				<a class="kfr-list-item<?php echo 0 === $active_category ? ' is-active' : ''; ?>"
					href="<?php echo esc_url( $kfr_base ); ?>" style="text-decoration:none;color:inherit">
					<span class="kfr-dot" style="background:#9ca3af"></span>
					<span class="kfr-list-item__title"><?php esc_html_e( 'Tüm Hizmetler', 'kuafor-randevu' ); ?></span>
					<span class="kfr-badge kfr-badge--neutral"><?php echo esc_html( (string) count( $services ) ); ?></span>
				</a>

				<?php foreach ( $categories as $kfr_category ) : ?>
					<?php $kfr_cat_id = (int) $kfr_category['id']; ?>
					<div class="kfr-list-item<?php echo $active_category === $kfr_cat_id ? ' is-active' : ''; ?>">
						<span class="kfr-dot" style="background:<?php echo esc_attr( (string) $kfr_category['color'] ); ?>"></span>
						<a class="kfr-list-item__title" style="text-decoration:none;color:inherit"
							href="<?php echo esc_url( add_query_arg( 'category', $kfr_cat_id, $kfr_base ) ); ?>">
							<?php echo esc_html( (string) $kfr_category['name'] ); ?>
							<?php if ( empty( $kfr_category['is_active'] ) ) : ?>
								<span class="kfr-badge kfr-badge--neutral"><?php esc_html_e( 'Pasif', 'kuafor-randevu' ); ?></span>
							<?php endif; ?>
						</a>
						<span class="kfr-badge kfr-badge--neutral"><?php echo esc_html( (string) $kfr_category['service_count'] ); ?></span>
						<button type="button" class="kfr-btn kfr-btn--sm kfr-btn--icon"
							data-kfr-edit-category="<?php echo esc_attr( (string) $kfr_cat_id ); ?>"
							data-category="<?php echo esc_attr( (string) wp_json_encode( $kfr_category ) ); ?>"
							title="<?php esc_attr_e( 'Düzenle', 'kuafor-randevu' ); ?>">✎</button>
					</div>
				<?php endforeach; ?>
			</div>

			<!-- Kategori formu -->
			<div class="kfr-card__body" data-kfr-category-form>
				<h3 class="kfr-field__label"><?php esc_html_e( 'Kategori Ekle / Düzenle', 'kuafor-randevu' ); ?></h3>

				<input type="hidden" name="id" value="0">

				<div class="kfr-field">
					<label class="kfr-field__label" for="kfr-cat-name"><?php esc_html_e( 'Kategori adı', 'kuafor-randevu' ); ?> *</label>
					<input type="text" class="kfr-input" id="kfr-cat-name" name="name"
						placeholder="<?php esc_attr_e( 'Örn: Saç', 'kuafor-randevu' ); ?>">
				</div>

				<div class="kfr-field">
					<label class="kfr-field__label" for="kfr-cat-desc"><?php esc_html_e( 'Açıklama', 'kuafor-randevu' ); ?></label>
					<textarea class="kfr-textarea" id="kfr-cat-desc" name="description" rows="2"></textarea>
				</div>

				<div class="kfr-media kfr-mb">
					<div class="kfr-media__preview">+</div>
					<input type="hidden" name="image_id" value="0">
					<div class="kfr-flex kfr-gap">
						<button type="button" class="kfr-btn kfr-btn--sm" data-kfr-media>
							<?php esc_html_e( 'Görsel', 'kuafor-randevu' ); ?>
						</button>
						<button type="button" class="kfr-btn kfr-btn--sm" data-kfr-media-clear>
							<?php esc_html_e( 'Kaldır', 'kuafor-randevu' ); ?>
						</button>
					</div>
				</div>

				<div class="kfr-grid-2">
					<div class="kfr-field">
						<label class="kfr-field__label" for="kfr-cat-color"><?php esc_html_e( 'Renk', 'kuafor-randevu' ); ?></label>
						<input type="color" class="kfr-input" id="kfr-cat-color" name="color" value="#c2185b">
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

				<div class="kfr-flex kfr-gap kfr-mt">
					<button type="button" class="kfr-btn kfr-btn--primary" data-kfr-category-save>
						<?php esc_html_e( 'Kaydet', 'kuafor-randevu' ); ?>
					</button>
					<button type="button" class="kfr-btn" data-kfr-category-reset>
						<?php esc_html_e( 'Temizle', 'kuafor-randevu' ); ?>
					</button>
				</div>
			</div>
		</div>

		<!-- Hizmetler -->
		<div>
			<div class="kfr-card kfr-mb">
				<div class="kfr-card__head">
					<h2 class="kfr-card__title"><?php esc_html_e( 'Hizmet Listesi', 'kuafor-randevu' ); ?></h2>
					<button type="button" class="kfr-btn kfr-btn--primary kfr-btn--sm" data-kfr-service-new>
						+ <?php esc_html_e( 'Hizmet Ekle', 'kuafor-randevu' ); ?>
					</button>
				</div>

				<div class="kfr-table-wrap">
					<table class="kfr-table">
						<thead>
							<tr>
								<th><?php esc_html_e( 'Hizmet', 'kuafor-randevu' ); ?></th>
								<th><?php esc_html_e( 'Kategori', 'kuafor-randevu' ); ?></th>
								<th><?php esc_html_e( 'Süre', 'kuafor-randevu' ); ?></th>
								<th><?php esc_html_e( 'Fiyat', 'kuafor-randevu' ); ?></th>
								<th><?php esc_html_e( 'Personel', 'kuafor-randevu' ); ?></th>
								<th class="kfr-text-right"><?php esc_html_e( 'İşlem', 'kuafor-randevu' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php if ( empty( $kfr_visible ) ) : ?>
								<tr>
									<td colspan="6" class="kfr-table__empty">
										<div class="kfr-empty-state__icon">✂️</div>
										<?php esc_html_e( 'Bu kategoride hizmet bulunmuyor.', 'kuafor-randevu' ); ?>
									</td>
								</tr>
							<?php endif; ?>

							<?php foreach ( $kfr_visible as $kfr_service ) : ?>
								<?php
								$kfr_sid   = (int) $kfr_service['id'];
								$kfr_count = isset( $staff_map[ $kfr_sid ] ) ? count( $staff_map[ $kfr_sid ] ) : 0;
								$kfr_sale  = ( null !== $kfr_service['sale_price'] && (float) $kfr_service['sale_price'] > 0 );
								?>
								<tr>
									<td>
										<span class="kfr-strong"><?php echo esc_html( (string) $kfr_service['name'] ); ?></span>
										<?php if ( empty( $kfr_service['is_active'] ) ) : ?>
											<span class="kfr-badge kfr-badge--neutral"><?php esc_html_e( 'Pasif', 'kuafor-randevu' ); ?></span>
										<?php endif; ?>
										<?php if ( ! empty( $kfr_service['description'] ) ) : ?>
											<br><span class="kfr-muted"><?php echo esc_html( wp_trim_words( (string) $kfr_service['description'], 10 ) ); ?></span>
										<?php endif; ?>
									</td>

									<td>
										<span class="kfr-badge" style="background:<?php echo esc_attr( (string) ( $kfr_service['category_color'] ?? '#e5e7eb' ) ); ?>22">
											<?php echo esc_html( (string) ( $kfr_service['category_name'] ?? __( 'Kategorisiz', 'kuafor-randevu' ) ) ); ?>
										</span>
									</td>

									<td class="kfr-nowrap">
										<?php echo esc_html( Formatter::duration( (int) $kfr_service['duration'] ) ); ?>
										<?php if ( (int) $kfr_service['buffer_before'] > 0 || (int) $kfr_service['buffer_after'] > 0 ) : ?>
											<br><span class="kfr-muted">
												<?php
												printf(
													/* translators: %d: tampon süre */
													esc_html__( '+%d dk tampon', 'kuafor-randevu' ),
													(int) $kfr_service['buffer_before'] + (int) $kfr_service['buffer_after']
												);
												?>
											</span>
										<?php endif; ?>
									</td>

									<td class="kfr-nowrap">
										<?php if ( $kfr_sale ) : ?>
											<s class="kfr-muted"><?php echo esc_html( Formatter::price( (float) $kfr_service['price'] ) ); ?></s><br>
											<span class="kfr-strong"><?php echo esc_html( Formatter::price( (float) $kfr_service['sale_price'] ) ); ?></span>
										<?php else : ?>
											<span class="kfr-strong"><?php echo esc_html( Formatter::price( (float) $kfr_service['price'] ) ); ?></span>
										<?php endif; ?>
									</td>

									<td>
										<?php if ( $kfr_count > 0 ) : ?>
											<span class="kfr-badge kfr-badge--soft"><?php echo esc_html( (string) $kfr_count ); ?></span>
										<?php else : ?>
											<span class="kfr-badge kfr-badge--cancelled" title="<?php esc_attr_e( 'Personel atanmadığı için randevu alınamaz', 'kuafor-randevu' ); ?>">
												<?php esc_html_e( 'Yok', 'kuafor-randevu' ); ?>
											</span>
										<?php endif; ?>
									</td>

									<td class="kfr-text-right">
										<div class="kfr-actions">
											<button type="button" class="kfr-btn kfr-btn--sm"
												data-kfr-edit-service="<?php echo esc_attr( (string) $kfr_sid ); ?>"
												data-service="<?php echo esc_attr( (string) wp_json_encode( $kfr_service ) ); ?>"
												data-staff="<?php echo esc_attr( (string) wp_json_encode( $staff_map[ $kfr_sid ] ?? array() ) ); ?>">
												<?php esc_html_e( 'Düzenle', 'kuafor-randevu' ); ?>
											</button>
											<button type="button" class="kfr-btn kfr-btn--sm kfr-btn--danger"
												data-kfr-service-delete="<?php echo esc_attr( (string) $kfr_sid ); ?>">
												<?php esc_html_e( 'Sil', 'kuafor-randevu' ); ?>
											</button>
										</div>
									</td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			</div>
		</div>
	</div>

	<!-- Hizmet formu şablonu -->
	<template data-kfr-service-template>
		<div data-kfr-service-form>
			<input type="hidden" name="id" value="0">

			<div class="kfr-media kfr-mb">
				<div class="kfr-media__preview">+</div>
				<input type="hidden" name="image_id" value="0">
				<div class="kfr-flex kfr-gap">
					<button type="button" class="kfr-btn kfr-btn--sm" data-kfr-media>
						<?php esc_html_e( 'Görsel Seç', 'kuafor-randevu' ); ?>
					</button>
					<button type="button" class="kfr-btn kfr-btn--sm" data-kfr-media-clear>
						<?php esc_html_e( 'Kaldır', 'kuafor-randevu' ); ?>
					</button>
				</div>
			</div>

			<div class="kfr-field">
				<label class="kfr-field__label" for="kfr-sv-name"><?php esc_html_e( 'Hizmet adı', 'kuafor-randevu' ); ?> *</label>
				<input type="text" class="kfr-input" id="kfr-sv-name" name="name">
			</div>

			<div class="kfr-field">
				<label class="kfr-field__label" for="kfr-sv-cat"><?php esc_html_e( 'Kategori', 'kuafor-randevu' ); ?></label>
				<select class="kfr-select" id="kfr-sv-cat" name="category_id">
					<option value="0"><?php esc_html_e( 'Kategorisiz', 'kuafor-randevu' ); ?></option>
					<?php foreach ( $categories as $kfr_category ) : ?>
						<option value="<?php echo esc_attr( (string) $kfr_category['id'] ); ?>">
							<?php echo esc_html( (string) $kfr_category['name'] ); ?>
						</option>
					<?php endforeach; ?>
				</select>
			</div>

			<div class="kfr-field">
				<label class="kfr-field__label" for="kfr-sv-desc"><?php esc_html_e( 'Açıklama', 'kuafor-randevu' ); ?></label>
				<textarea class="kfr-textarea" id="kfr-sv-desc" name="description" rows="2"></textarea>
			</div>

			<div class="kfr-grid-2">
				<div class="kfr-field">
					<label class="kfr-field__label" for="kfr-sv-duration"><?php esc_html_e( 'Süre (dakika)', 'kuafor-randevu' ); ?> *</label>
					<input type="number" class="kfr-input" id="kfr-sv-duration" name="duration" min="5" max="720" step="5" value="30">
				</div>
				<div class="kfr-field">
					<label class="kfr-field__label" for="kfr-sv-price"><?php esc_html_e( 'Fiyat', 'kuafor-randevu' ); ?></label>
					<input type="number" class="kfr-input" id="kfr-sv-price" name="price" min="0" step="0.01" value="0">
				</div>
				<div class="kfr-field">
					<label class="kfr-field__label" for="kfr-sv-sale"><?php esc_html_e( 'İndirimli fiyat', 'kuafor-randevu' ); ?></label>
					<input type="number" class="kfr-input" id="kfr-sv-sale" name="sale_price" min="0" step="0.01">
					<span class="kfr-field__help"><?php esc_html_e( 'Boş bırakılırsa indirim uygulanmaz.', 'kuafor-randevu' ); ?></span>
				</div>
				<div class="kfr-field">
					<label class="kfr-field__label" for="kfr-sv-color"><?php esc_html_e( 'Renk', 'kuafor-randevu' ); ?></label>
					<input type="color" class="kfr-input" id="kfr-sv-color" name="color" value="#c2185b">
				</div>
				<div class="kfr-field">
					<label class="kfr-field__label" for="kfr-sv-bb"><?php esc_html_e( 'Hazırlık payı (dk)', 'kuafor-randevu' ); ?></label>
					<input type="number" class="kfr-input" id="kfr-sv-bb" name="buffer_before" min="0" max="120" step="5" value="0">
				</div>
				<div class="kfr-field">
					<label class="kfr-field__label" for="kfr-sv-ba"><?php esc_html_e( 'Temizlik payı (dk)', 'kuafor-randevu' ); ?></label>
					<input type="number" class="kfr-input" id="kfr-sv-ba" name="buffer_after" min="0" max="120" step="5" value="0">
					<span class="kfr-field__help"><?php esc_html_e( 'Randevudan sonra bu süre boyunca yeni randevu alınamaz.', 'kuafor-randevu' ); ?></span>
				</div>
			</div>

			<div class="kfr-field">
				<label class="kfr-switch">
					<input type="checkbox" name="is_active" value="1" checked>
					<span class="kfr-switch__track"></span>
					<span><?php esc_html_e( 'Aktif (randevu formunda görünür)', 'kuafor-randevu' ); ?></span>
				</label>
			</div>

			<fieldset class="kfr-fieldset">
				<legend class="kfr-fieldset__legend"><?php esc_html_e( 'Bu Hizmeti Veren Personel', 'kuafor-randevu' ); ?></legend>

				<?php if ( empty( $staff ) ) : ?>
					<p class="kfr-muted"><?php esc_html_e( 'Henüz personel eklenmemiş.', 'kuafor-randevu' ); ?></p>
				<?php else : ?>
					<div class="kfr-checks">
						<?php foreach ( $staff as $kfr_member ) : ?>
							<label class="kfr-check">
								<input type="checkbox" name="staff_ids[]" value="<?php echo esc_attr( (string) $kfr_member->id() ); ?>">
								<span><?php echo esc_html( $kfr_member->full_name() ); ?></span>
							</label>
						<?php endforeach; ?>
					</div>
				<?php endif; ?>
			</fieldset>
		</div>
	</template>
</div>
