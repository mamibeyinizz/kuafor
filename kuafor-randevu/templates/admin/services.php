<?php
/**
 * Hizmet ve kategori yönetimi ekranı.
 *
 * Hizmet listesi AJAX ile yüklenir (canlı arama, filtre ve toplu işlem
 * için). Sunucudan gelen $services yalnızca ilk sayım için kullanılır.
 *
 * @package KuaforRandevu
 *
 * @var array<int, array<string, mixed>> $categories      Kategoriler.
 * @var array<int, array<string, mixed>> $services        Hizmetler.
 * @var \KuaforRandevu\Models\Staff[]    $staff           Personel.
 * @var array<int, int[]>                $staff_map       Hizmet => personel kimlikleri.
 * @var int                              $active_category Seçili kategori.
 */

use KuaforRandevu\Admin\Exporter;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$kfr_base = admin_url( 'admin.php?page=kfr-services' );
?>
<div class="wrap kfr-app">

	<div class="kfr-page-head">
		<div>
			<h1 class="kfr-page-head__title"><?php esc_html_e( 'Hizmetler', 'kuafor-randevu' ); ?></h1>
			<p class="kfr-page-head__subtitle">
				<?php esc_html_e( 'Kategorileri ve hizmetleri yönetin, toplu güncelleme yapın.', 'kuafor-randevu' ); ?>
			</p>
		</div>
		<div class="kfr-page-head__actions">
			<a class="kfr-btn" href="<?php echo esc_url( Exporter::services_url() ); ?>">
				⭳ <?php esc_html_e( 'CSV Dışa Aktar', 'kuafor-randevu' ); ?>
			</a>
			<button type="button" class="kfr-btn" data-kfr-import-open>
				⭱ <?php esc_html_e( 'CSV İçe Aktar', 'kuafor-randevu' ); ?>
			</button>
			<button type="button" class="kfr-btn kfr-btn--primary" data-kfr-service-new>
				+ <?php esc_html_e( 'Hizmet Ekle', 'kuafor-randevu' ); ?>
			</button>
		</div>
	</div>

	<div class="kfr-split">

		<!-- ================= KATEGORİLER ================= -->
		<div class="kfr-card">
			<div class="kfr-card__head">
				<h2 class="kfr-card__title"><?php esc_html_e( 'Kategoriler', 'kuafor-randevu' ); ?></h2>
			</div>

			<div class="kfr-card__body kfr-card__body--flush">
				<a class="kfr-list-item<?php echo 0 === $active_category ? ' kfr-list-item--active' : ''; ?>"
					href="<?php echo esc_url( $kfr_base ); ?>">
					<span class="kfr-dot"></span>
					<span class="kfr-list-item__title"><?php esc_html_e( 'Tüm Hizmetler', 'kuafor-randevu' ); ?></span>
					<span class="kfr-badge kfr-badge--neutral"><?php echo esc_html( (string) count( $services ) ); ?></span>
				</a>

				<?php foreach ( $categories as $kfr_category ) : ?>
					<?php $kfr_cat_id = (int) $kfr_category['id']; ?>
					<div class="kfr-list-item<?php echo $active_category === $kfr_cat_id ? ' kfr-list-item--active' : ''; ?>">
						<span class="kfr-dot" data-kfr-color="<?php echo esc_attr( (string) $kfr_category['color'] ); ?>"></span>
						<a class="kfr-list-item__title"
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
				<h3 class="kfr-field__label kfr-mb"><?php esc_html_e( 'Kategori Ekle / Düzenle', 'kuafor-randevu' ); ?></h3>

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

		<!-- ================= HİZMETLER ================= -->
		<div>
			<!-- Filtre çubuğu -->
			<div class="kfr-filters">
				<div class="kfr-filter kfr-filter--grow">
					<label class="kfr-filter__label" for="kfr-sv-search"><?php esc_html_e( 'Canlı arama', 'kuafor-randevu' ); ?></label>
					<input type="search" class="kfr-input" id="kfr-sv-search" data-kfr-service-search
						placeholder="<?php esc_attr_e( 'Hizmet adı, kategori veya açıklamada ara…', 'kuafor-randevu' ); ?>"
						autocomplete="off">
				</div>

				<div class="kfr-filter">
					<label class="kfr-filter__label" for="kfr-sv-category"><?php esc_html_e( 'Kategori', 'kuafor-randevu' ); ?></label>
					<select class="kfr-select" id="kfr-sv-category" data-kfr-service-category>
						<option value="0"><?php esc_html_e( 'Tüm kategoriler', 'kuafor-randevu' ); ?></option>
						<?php foreach ( $categories as $kfr_category ) : ?>
							<option value="<?php echo esc_attr( (string) $kfr_category['id'] ); ?>"
								<?php selected( $active_category, (int) $kfr_category['id'] ); ?>>
								<?php echo esc_html( (string) $kfr_category['name'] ); ?>
							</option>
						<?php endforeach; ?>
					</select>
				</div>

				<div class="kfr-filter">
					<label class="kfr-filter__label" for="kfr-sv-status"><?php esc_html_e( 'Durum', 'kuafor-randevu' ); ?></label>
					<select class="kfr-select" id="kfr-sv-status" data-kfr-service-status>
						<option value="all"><?php esc_html_e( 'Tümü', 'kuafor-randevu' ); ?></option>
						<option value="active"><?php esc_html_e( 'Aktif', 'kuafor-randevu' ); ?></option>
						<option value="inactive"><?php esc_html_e( 'Pasif', 'kuafor-randevu' ); ?></option>
					</select>
				</div>
			</div>

			<!-- Toplu işlem çubuğu -->
			<div class="kfr-bulk kfr-hidden" data-kfr-bulk-bar>
				<span class="kfr-bulk__count" data-kfr-bulk-count>0</span>
				<span><?php esc_html_e( 'hizmet seçildi', 'kuafor-randevu' ); ?></span>

				<span class="kfr-bulk__spacer"></span>

				<button type="button" class="kfr-btn kfr-btn--sm" data-kfr-bulk="activate">
					<?php esc_html_e( 'Aktifleştir', 'kuafor-randevu' ); ?>
				</button>
				<button type="button" class="kfr-btn kfr-btn--sm" data-kfr-bulk="deactivate">
					<?php esc_html_e( 'Pasife Al', 'kuafor-randevu' ); ?>
				</button>
				<button type="button" class="kfr-btn kfr-btn--sm" data-kfr-bulk-open="price">
					<?php esc_html_e( 'Fiyat Güncelle', 'kuafor-randevu' ); ?>
				</button>
				<button type="button" class="kfr-btn kfr-btn--sm" data-kfr-bulk-open="duration">
					<?php esc_html_e( 'Süre Güncelle', 'kuafor-randevu' ); ?>
				</button>
				<button type="button" class="kfr-btn kfr-btn--sm kfr-btn--danger" data-kfr-bulk="delete">
					<?php esc_html_e( 'Sil', 'kuafor-randevu' ); ?>
				</button>
			</div>

			<!-- Liste -->
			<div class="kfr-card">
				<div class="kfr-table-wrap">
					<table class="kfr-table">
						<thead>
							<tr>
								<th class="kfr-table__check">
									<input type="checkbox" data-kfr-select-all
										aria-label="<?php esc_attr_e( 'Tümünü seç', 'kuafor-randevu' ); ?>">
								</th>
								<th><?php esc_html_e( 'Hizmet', 'kuafor-randevu' ); ?></th>
								<th><?php esc_html_e( 'Kategori', 'kuafor-randevu' ); ?></th>
								<th><?php esc_html_e( 'Süre', 'kuafor-randevu' ); ?></th>
								<th><?php esc_html_e( 'Fiyat', 'kuafor-randevu' ); ?></th>
								<th><?php esc_html_e( 'Personel', 'kuafor-randevu' ); ?></th>
								<th class="kfr-text-right"><?php esc_html_e( 'İşlem', 'kuafor-randevu' ); ?></th>
							</tr>
						</thead>
						<tbody data-kfr-service-rows>
							<tr>
								<td colspan="7" class="kfr-table__empty">
									<?php esc_html_e( 'Yükleniyor…', 'kuafor-randevu' ); ?>
								</td>
							</tr>
						</tbody>
					</table>
				</div>
			</div>
		</div>
	</div>

	<!-- ================= HİZMET FORMU (modal içeriği) ================= -->
	<template data-kfr-service-template>
		<div data-kfr-service-form>
			<input type="hidden" name="id" value="0">

			<div class="kfr-modal__grid">

				<!-- Sol kolon -->
				<div>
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
						<input type="text" class="kfr-input" id="kfr-sv-name" name="name" required>
						<span class="kfr-field__error" data-kfr-error="name"></span>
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
						<textarea class="kfr-textarea" id="kfr-sv-desc" name="description" rows="4"></textarea>
					</div>

					<div class="kfr-field">
						<label class="kfr-switch">
							<input type="checkbox" name="is_active" value="1" checked>
							<span class="kfr-switch__track"></span>
							<span><?php esc_html_e( 'Aktif (randevu formunda görünür)', 'kuafor-randevu' ); ?></span>
						</label>
					</div>
				</div>

				<!-- Sağ kolon -->
				<div>
					<div class="kfr-grid-2">
						<div class="kfr-field">
							<label class="kfr-field__label" for="kfr-sv-duration"><?php esc_html_e( 'Süre (dakika)', 'kuafor-randevu' ); ?> *</label>
							<input type="number" class="kfr-input" id="kfr-sv-duration" name="duration"
								min="5" max="720" step="5" value="30">
						</div>

						<div class="kfr-field">
							<label class="kfr-field__label" for="kfr-sv-color"><?php esc_html_e( 'Renk', 'kuafor-randevu' ); ?></label>
							<input type="color" class="kfr-input" id="kfr-sv-color" name="color" value="#c2185b">
						</div>

						<div class="kfr-field">
							<label class="kfr-field__label" for="kfr-sv-price"><?php esc_html_e( 'Fiyat', 'kuafor-randevu' ); ?></label>
							<input type="number" class="kfr-input" id="kfr-sv-price" name="price" min="0" step="0.01" value="0">
						</div>

						<div class="kfr-field">
							<label class="kfr-field__label" for="kfr-sv-sale"><?php esc_html_e( 'İndirimli fiyat', 'kuafor-randevu' ); ?></label>
							<input type="number" class="kfr-input" id="kfr-sv-sale" name="sale_price" min="0" step="0.01">
							<span class="kfr-field__help"><?php esc_html_e( 'Boş = indirim yok.', 'kuafor-randevu' ); ?></span>
						</div>

						<div class="kfr-field">
							<label class="kfr-field__label" for="kfr-sv-bb"><?php esc_html_e( 'Hazırlık payı (dk)', 'kuafor-randevu' ); ?></label>
							<input type="number" class="kfr-input" id="kfr-sv-bb" name="buffer_before" min="0" max="120" step="5" value="0">
						</div>

						<div class="kfr-field">
							<label class="kfr-field__label" for="kfr-sv-ba"><?php esc_html_e( 'Temizlik payı (dk)', 'kuafor-randevu' ); ?></label>
							<input type="number" class="kfr-input" id="kfr-sv-ba" name="buffer_after" min="0" max="120" step="5" value="0">
						</div>
					</div>

					<p class="kfr-field__help kfr-mb">
						<?php esc_html_e( 'Tampon süreler randevu arasında boşluk bırakır; müşteriye gösterilmez ancak takvimi bloke eder.', 'kuafor-randevu' ); ?>
					</p>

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
			</div>
		</div>
	</template>

	<!-- ================= TOPLU GÜNCELLEME FORMU ================= -->
	<template data-kfr-bulk-template>
		<div data-kfr-bulk-form>
			<p class="kfr-field__help kfr-mb" data-kfr-bulk-intro></p>

			<div class="kfr-field">
				<label class="kfr-field__label" for="kfr-bulk-mode"><?php esc_html_e( 'İşlem', 'kuafor-randevu' ); ?></label>
				<select class="kfr-select" id="kfr-bulk-mode" name="mode">
					<option value="set"><?php esc_html_e( 'Değeri şuna eşitle', 'kuafor-randevu' ); ?></option>
					<option value="increase"><?php esc_html_e( 'Artır', 'kuafor-randevu' ); ?></option>
					<option value="decrease"><?php esc_html_e( 'Azalt', 'kuafor-randevu' ); ?></option>
				</select>
			</div>

			<div class="kfr-field">
				<label class="kfr-field__label" for="kfr-bulk-amount"><?php esc_html_e( 'Miktar', 'kuafor-randevu' ); ?></label>
				<input type="number" class="kfr-input" id="kfr-bulk-amount" name="amount" min="0" step="0.01" value="0">
			</div>

			<div class="kfr-field">
				<label class="kfr-switch">
					<input type="checkbox" name="percent" value="1">
					<span class="kfr-switch__track"></span>
					<span><?php esc_html_e( 'Miktarı yüzde olarak uygula', 'kuafor-randevu' ); ?></span>
				</label>
				<span class="kfr-field__help">
					<?php esc_html_e( 'Örnek: %10 artır seçilirse 400 ₺ olan hizmet 440 ₺ olur.', 'kuafor-randevu' ); ?>
				</span>
			</div>

			<div class="kfr-inline-alert kfr-inline-alert--warning">
				<?php esc_html_e( 'Bu işlem seçili tüm hizmetleri etkiler ve geri alınamaz.', 'kuafor-randevu' ); ?>
			</div>
		</div>
	</template>

	<!-- ================= CSV İÇE AKTARMA ================= -->
	<template data-kfr-import-template>
		<div data-kfr-import-form>
			<div class="kfr-inline-alert kfr-inline-alert--info">
				<?php esc_html_e( 'CSV dosyanız şu sütunları bu sırayla içermelidir:', 'kuafor-randevu' ); ?>
				<br>
				<span class="kfr-code">Kategori;Hizmet;Süre;Fiyat;İndirimli Fiyat;Açıklama;Aktif</span>
				<br>
				<?php esc_html_e( 'İlk satır başlık kabul edilir. Var olmayan kategoriler otomatik oluşturulur; aynı adlı hizmetler güncellenir.', 'kuafor-randevu' ); ?>
			</div>

			<div class="kfr-field">
				<label class="kfr-field__label" for="kfr-import-file"><?php esc_html_e( 'CSV dosyası', 'kuafor-randevu' ); ?></label>
				<input type="file" class="kfr-input" id="kfr-import-file" accept=".csv,text/csv" data-kfr-import-file>
			</div>

			<div class="kfr-field">
				<label class="kfr-field__label" for="kfr-import-text"><?php esc_html_e( 'veya içeriği buraya yapıştırın', 'kuafor-randevu' ); ?></label>
				<textarea class="kfr-textarea" id="kfr-import-text" rows="8" data-kfr-import-text
					placeholder="Kategori;Hizmet;Süre;Fiyat;İndirimli Fiyat;Açıklama;Aktif"></textarea>
			</div>

			<p class="kfr-field__help">
				<?php esc_html_e( 'Mevcut hizmetlerinizi CSV olarak dışa aktarıp düzenleyerek geri yükleyebilirsiniz.', 'kuafor-randevu' ); ?>
			</p>
		</div>
	</template>
</div>
