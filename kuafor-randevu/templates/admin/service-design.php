<?php
/**
 * Hizmet tasarımı ekranı.
 *
 * @package KuaforRandevu
 *
 * @var array<string, mixed>                                  $module     Modül ayarları.
 * @var array<int, array{name: string, description: string}>  $templates  Şablon kataloğu.
 * @var array<int, array<string, mixed>>                      $categories Kategoriler.
 * @var \WP_Post[]                                            $pages      Sayfalar.
 */

use KuaforRandevu\Frontend\ServicesShortcode;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$kfr_active_template = (int) ( $module['template'] ?? 1 );

/**
 * Ayardaki mantıksal değeri döndürür.
 *
 * @param array<string, mixed> $module  Ayarlar.
 * @param string               $key     Anahtar.
 * @param bool                 $default Varsayılan.
 * @return bool
 */
$kfr_flag = static function ( array $module, string $key, bool $default ): bool {
	return isset( $module[ $key ] ) ? (bool) $module[ $key ] : $default;
};
?>
<div class="wrap kfr-app">

	<div class="kfr-page-head">
		<div>
			<h1 class="kfr-page-head__title"><?php esc_html_e( 'Hizmet Tasarımı', 'kuafor-randevu' ); ?></h1>
			<p class="kfr-page-head__subtitle">
				<?php esc_html_e( 'Hizmet vitrininin görünümünü seçin. Değişiklikler tüm [krs_services] kısa kodlarına anında uygulanır.', 'kuafor-randevu' ); ?>
			</p>
		</div>
	</div>

	<div class="kfr-inline-alert kfr-inline-alert--info">
		<?php esc_html_e( 'Hizmetlerinizi herhangi bir sayfada göstermek için:', 'kuafor-randevu' ); ?>
		<span class="kfr-code">[krs_services]</span>
		<?php esc_html_e( 'Elementor kullanıyorsanız "Hizmet Listesi" widget\'ını sürükleyebilirsiniz.', 'kuafor-randevu' ); ?>
	</div>

	<form data-kfr-design-form>

		<!-- ŞABLON SEÇİMİ -->
		<div class="kfr-card kfr-mb">
			<div class="kfr-card__head">
				<h2 class="kfr-card__title"><?php esc_html_e( 'Tasarım Şablonu', 'kuafor-randevu' ); ?></h2>
			</div>
			<div class="kfr-card__body">
				<input type="hidden" name="template" value="<?php echo esc_attr( (string) $kfr_active_template ); ?>">

				<div class="kfr-templates">
					<?php foreach ( $templates as $kfr_id => $kfr_template ) : ?>
						<?php $kfr_slug = ServicesShortcode::template_slug( (int) $kfr_id ); ?>
						<button
							type="button"
							class="kfr-template<?php echo $kfr_active_template === (int) $kfr_id ? ' kfr-template--active' : ''; ?>"
							data-kfr-template="<?php echo esc_attr( (string) $kfr_id ); ?>"
						>
							<span class="kfr-template__check" aria-hidden="true">&#10003;</span>

							<span class="kfr-template__preview">
								<?php if ( 'premium-card' === $kfr_slug ) : ?>
									<span class="kfr-preview-card">
										<span class="kfr-preview-card__media"></span>
										<span class="kfr-preview-card__lines">
											<span class="kfr-preview-line kfr-preview-line--title"></span>
											<span class="kfr-preview-line"></span>
											<span class="kfr-preview-line kfr-preview-line--price"></span>
										</span>
									</span>

								<?php elseif ( 'minimal-grid' === $kfr_slug ) : ?>
									<span class="kfr-preview-row">
										<span class="kfr-preview-line kfr-preview-line--title"></span>
										<span class="kfr-preview-line kfr-preview-line--price"></span>
									</span>
									<span class="kfr-preview-row">
										<span class="kfr-preview-line kfr-preview-line--title"></span>
										<span class="kfr-preview-line kfr-preview-line--price"></span>
									</span>
									<span class="kfr-preview-row">
										<span class="kfr-preview-line kfr-preview-line--title"></span>
										<span class="kfr-preview-line kfr-preview-line--price"></span>
									</span>

								<?php else : ?>
									<span class="kfr-preview-luxe">
										<span class="kfr-preview-card__media kfr-full"></span>
										<span class="kfr-preview-line kfr-preview-line--title"></span>
										<span class="kfr-preview-luxe__rule"></span>
										<span class="kfr-preview-line kfr-preview-line--gold"></span>
									</span>
								<?php endif; ?>
							</span>

							<span class="kfr-template__body">
								<span class="kfr-template__name">
									<?php
									printf(
										/* translators: 1: şablon numarası, 2: şablon adı */
										esc_html__( 'Şablon %1$d — %2$s', 'kuafor-randevu' ),
										(int) $kfr_id,
										esc_html( $kfr_template['name'] )
									);
									?>
								</span>
								<span class="kfr-template__desc"><?php echo esc_html( $kfr_template['description'] ); ?></span>
							</span>
						</button>
					<?php endforeach; ?>
				</div>
			</div>
		</div>

		<div class="kfr-columns kfr-columns--even">

			<!-- İÇERİK -->
			<div class="kfr-card kfr-mb">
				<div class="kfr-card__head">
					<h2 class="kfr-card__title"><?php esc_html_e( 'Başlık ve İçerik', 'kuafor-randevu' ); ?></h2>
				</div>
				<div class="kfr-card__body">
					<div class="kfr-field">
						<label class="kfr-switch">
							<input type="checkbox" name="show_header" value="1" <?php checked( $kfr_flag( $module, 'show_header', true ) ); ?>>
							<span class="kfr-switch__track"></span>
							<span><?php esc_html_e( 'Başlık bölümünü göster', 'kuafor-randevu' ); ?></span>
						</label>
					</div>

					<div class="kfr-field">
						<label class="kfr-field__label" for="kfr-d-subtitle"><?php esc_html_e( 'Alt Başlık', 'kuafor-randevu' ); ?></label>
						<input type="text" class="kfr-input" id="kfr-d-subtitle" name="subtitle"
							value="<?php echo esc_attr( (string) ( $module['subtitle'] ?? '' ) ); ?>"
							placeholder="<?php esc_attr_e( 'Örn: HİZMETLERİMİZ', 'kuafor-randevu' ); ?>">
						<span class="kfr-field__help"><?php esc_html_e( 'Başlığın üstünde küçük ve vurgulu görünür.', 'kuafor-randevu' ); ?></span>
					</div>

					<div class="kfr-field">
						<label class="kfr-field__label" for="kfr-d-title"><?php esc_html_e( 'Başlık', 'kuafor-randevu' ); ?></label>
						<input type="text" class="kfr-input" id="kfr-d-title" name="title"
							value="<?php echo esc_attr( (string) ( $module['title'] ?? '' ) ); ?>"
							placeholder="<?php esc_attr_e( 'Örn: Size Özel Bakım', 'kuafor-randevu' ); ?>">
					</div>

					<div class="kfr-field">
						<label class="kfr-field__label" for="kfr-d-desc"><?php esc_html_e( 'Açıklama', 'kuafor-randevu' ); ?></label>
						<textarea class="kfr-textarea" id="kfr-d-desc" name="description" rows="3"
							placeholder="<?php esc_attr_e( 'Bölümün altında görünen kısa tanıtım metni.', 'kuafor-randevu' ); ?>"><?php echo esc_textarea( (string) ( $module['description'] ?? '' ) ); ?></textarea>
					</div>
				</div>
			</div>

			<!-- GÖRÜNÜRLÜK -->
			<div class="kfr-card kfr-mb">
				<div class="kfr-card__head">
					<h2 class="kfr-card__title"><?php esc_html_e( 'Gösterilecek Alanlar', 'kuafor-randevu' ); ?></h2>
				</div>
				<div class="kfr-card__body">
					<?php
					$kfr_toggles = array(
						'show_image'       => array( __( 'Fotoğraf', 'kuafor-randevu' ), true ),
						'show_category'    => array( __( 'Kategori', 'kuafor-randevu' ), true ),
						'show_price'       => array( __( 'Fiyat', 'kuafor-randevu' ), true ),
						'show_duration'    => array( __( 'Süre', 'kuafor-randevu' ), true ),
						'show_description' => array( __( 'Açıklama', 'kuafor-randevu' ), true ),
						'show_staff'       => array( __( 'Personel', 'kuafor-randevu' ), false ),
					);
					?>

					<?php foreach ( $kfr_toggles as $kfr_key => $kfr_toggle ) : ?>
						<div class="kfr-field">
							<label class="kfr-switch">
								<input type="checkbox" name="<?php echo esc_attr( $kfr_key ); ?>" value="1"
									<?php checked( $kfr_flag( $module, $kfr_key, $kfr_toggle[1] ) ); ?>>
								<span class="kfr-switch__track"></span>
								<span><?php echo esc_html( $kfr_toggle[0] ); ?></span>
							</label>
						</div>
					<?php endforeach; ?>

					<p class="kfr-field__help kfr-mt">
						<?php esc_html_e( 'Tümünü kapatarak yalnızca hizmet adının göründüğü sade bir liste elde edebilirsiniz.', 'kuafor-randevu' ); ?>
					</p>
				</div>
			</div>
		</div>

		<div class="kfr-columns kfr-columns--even">

			<!-- BUTON -->
			<div class="kfr-card kfr-mb">
				<div class="kfr-card__head">
					<h2 class="kfr-card__title"><?php esc_html_e( 'Buton', 'kuafor-randevu' ); ?></h2>
				</div>
				<div class="kfr-card__body">
					<div class="kfr-field">
						<label class="kfr-switch">
							<input type="checkbox" name="show_button" value="1" <?php checked( $kfr_flag( $module, 'show_button', true ) ); ?>>
							<span class="kfr-switch__track"></span>
							<span><?php esc_html_e( 'Butonu göster', 'kuafor-randevu' ); ?></span>
						</label>
						<span class="kfr-field__help"><?php esc_html_e( 'Kapatıldığında kartlarda hiç buton görünmez.', 'kuafor-randevu' ); ?></span>
					</div>

					<div class="kfr-field">
						<label class="kfr-field__label" for="kfr-d-btn-text"><?php esc_html_e( 'Buton Yazısı', 'kuafor-randevu' ); ?></label>
						<input type="text" class="kfr-input" id="kfr-d-btn-text" name="button_text"
							value="<?php echo esc_attr( (string) ( $module['button_text'] ?? '' ) ); ?>"
							placeholder="<?php esc_attr_e( 'Randevu Al', 'kuafor-randevu' ); ?>">
					</div>

					<div class="kfr-field">
						<label class="kfr-field__label" for="kfr-d-btn-link"><?php esc_html_e( 'Buton Linki', 'kuafor-randevu' ); ?></label>
						<input type="url" class="kfr-input" id="kfr-d-btn-link" name="button_link"
							value="<?php echo esc_attr( (string) ( $module['button_link'] ?? '' ) ); ?>"
							placeholder="https://siteniz.com/randevu">
						<span class="kfr-field__help">
							<?php esc_html_e( 'Boş bırakılırsa buton, aynı sayfadaki randevu formuna hizmeti ekler.', 'kuafor-randevu' ); ?>
						</span>
					</div>

					<?php if ( ! empty( $pages ) ) : ?>
						<div class="kfr-field">
							<label class="kfr-field__label" for="kfr-d-page"><?php esc_html_e( 'Hazır sayfa seç', 'kuafor-randevu' ); ?></label>
							<select class="kfr-select" id="kfr-d-page" data-kfr-page-picker>
								<option value=""><?php esc_html_e( '— Sayfa seçerek linki doldur —', 'kuafor-randevu' ); ?></option>
								<?php foreach ( $pages as $kfr_page ) : ?>
									<option value="<?php echo esc_url( (string) get_permalink( $kfr_page->ID ) ); ?>">
										<?php echo esc_html( $kfr_page->post_title ); ?>
									</option>
								<?php endforeach; ?>
							</select>
						</div>
					<?php endif; ?>
				</div>
			</div>

			<!-- DÜZEN -->
			<div class="kfr-card kfr-mb">
				<div class="kfr-card__head">
					<h2 class="kfr-card__title"><?php esc_html_e( 'Düzen ve Boşluk', 'kuafor-randevu' ); ?></h2>
				</div>
				<div class="kfr-card__body">
					<div class="kfr-grid-2">
						<div class="kfr-field">
							<label class="kfr-field__label" for="kfr-d-cols"><?php esc_html_e( 'Sütun Sayısı (masaüstü)', 'kuafor-randevu' ); ?></label>
							<select class="kfr-select" id="kfr-d-cols" name="columns">
								<?php for ( $kfr_i = 1; $kfr_i <= 6; $kfr_i++ ) : ?>
									<option value="<?php echo esc_attr( (string) $kfr_i ); ?>"
										<?php selected( (int) ( $module['columns'] ?? 3 ), $kfr_i ); ?>>
										<?php echo esc_html( (string) $kfr_i ); ?>
									</option>
								<?php endfor; ?>
							</select>
						</div>

						<div class="kfr-field">
							<label class="kfr-field__label" for="kfr-d-mcols"><?php esc_html_e( 'Sütun Sayısı (mobil)', 'kuafor-randevu' ); ?></label>
							<select class="kfr-select" id="kfr-d-mcols" name="columns_mobile">
								<?php for ( $kfr_i = 1; $kfr_i <= 3; $kfr_i++ ) : ?>
									<option value="<?php echo esc_attr( (string) $kfr_i ); ?>"
										<?php selected( (int) ( $module['columns_mobile'] ?? 1 ), $kfr_i ); ?>>
										<?php echo esc_html( (string) $kfr_i ); ?>
									</option>
								<?php endfor; ?>
							</select>
						</div>

						<div class="kfr-field">
							<label class="kfr-field__label" for="kfr-d-radius"><?php esc_html_e( 'Kart Yuvarlaklığı (px)', 'kuafor-randevu' ); ?></label>
							<input type="number" class="kfr-input" id="kfr-d-radius" name="card_radius" min="0" max="40" step="2"
								value="<?php echo esc_attr( (string) ( $module['card_radius'] ?? 18 ) ); ?>">
						</div>

						<div class="kfr-field">
							<label class="kfr-field__label" for="kfr-d-shadow"><?php esc_html_e( 'Kart Gölgesi', 'kuafor-randevu' ); ?></label>
							<select class="kfr-select" id="kfr-d-shadow" name="card_shadow">
								<?php
								$kfr_shadows = array(
									'none'   => __( 'Yok', 'kuafor-randevu' ),
									'soft'   => __( 'Yumuşak', 'kuafor-randevu' ),
									'medium' => __( 'Orta', 'kuafor-randevu' ),
									'strong' => __( 'Belirgin', 'kuafor-randevu' ),
								);
								?>
								<?php foreach ( $kfr_shadows as $kfr_key => $kfr_label ) : ?>
									<option value="<?php echo esc_attr( $kfr_key ); ?>"
										<?php selected( (string) ( $module['card_shadow'] ?? 'soft' ), $kfr_key ); ?>>
										<?php echo esc_html( $kfr_label ); ?>
									</option>
								<?php endforeach; ?>
							</select>
						</div>

						<div class="kfr-field">
							<label class="kfr-field__label" for="kfr-d-padding"><?php esc_html_e( 'İç Boşluk / Padding (px)', 'kuafor-randevu' ); ?></label>
							<input type="number" class="kfr-input" id="kfr-d-padding" name="padding" min="0" max="80" step="8"
								value="<?php echo esc_attr( (string) ( $module['padding'] ?? 24 ) ); ?>">
						</div>

						<div class="kfr-field">
							<label class="kfr-field__label" for="kfr-d-margin"><?php esc_html_e( 'Kartlar Arası Boşluk / Margin (px)', 'kuafor-randevu' ); ?></label>
							<input type="number" class="kfr-input" id="kfr-d-margin" name="margin" min="0" max="120" step="8"
								value="<?php echo esc_attr( (string) ( $module['margin'] ?? 24 ) ); ?>">
						</div>
					</div>
				</div>
			</div>
		</div>

		<div class="kfr-columns kfr-columns--even">

			<!-- EFEKTLER -->
			<div class="kfr-card kfr-mb">
				<div class="kfr-card__head">
					<h2 class="kfr-card__title"><?php esc_html_e( 'Efektler', 'kuafor-randevu' ); ?></h2>
				</div>
				<div class="kfr-card__body">
					<div class="kfr-grid-2">
						<div class="kfr-field">
							<label class="kfr-field__label" for="kfr-d-hover"><?php esc_html_e( 'Hover Efekti', 'kuafor-randevu' ); ?></label>
							<select class="kfr-select" id="kfr-d-hover" name="hover_effect">
								<?php
								$kfr_hovers = array(
									'none' => __( 'Yok', 'kuafor-randevu' ),
									'lift' => __( 'Yükselme', 'kuafor-randevu' ),
									'zoom' => __( 'Görsel Yakınlaşma', 'kuafor-randevu' ),
									'glow' => __( 'Renkli Çerçeve', 'kuafor-randevu' ),
								);
								?>
								<?php foreach ( $kfr_hovers as $kfr_key => $kfr_label ) : ?>
									<option value="<?php echo esc_attr( $kfr_key ); ?>"
										<?php selected( (string) ( $module['hover_effect'] ?? 'lift' ), $kfr_key ); ?>>
										<?php echo esc_html( $kfr_label ); ?>
									</option>
								<?php endforeach; ?>
							</select>
						</div>

						<div class="kfr-field">
							<label class="kfr-field__label" for="kfr-d-anim"><?php esc_html_e( 'Giriş Animasyonu', 'kuafor-randevu' ); ?></label>
							<select class="kfr-select" id="kfr-d-anim" name="animation">
								<?php
								$kfr_anims = array(
									'none'    => __( 'Yok', 'kuafor-randevu' ),
									'fade'    => __( 'Belirme', 'kuafor-randevu' ),
									'fade-up' => __( 'Aşağıdan Belirme', 'kuafor-randevu' ),
									'scale'   => __( 'Büyüyerek Belirme', 'kuafor-randevu' ),
								);
								?>
								<?php foreach ( $kfr_anims as $kfr_key => $kfr_label ) : ?>
									<option value="<?php echo esc_attr( $kfr_key ); ?>"
										<?php selected( (string) ( $module['animation'] ?? 'fade-up' ), $kfr_key ); ?>>
										<?php echo esc_html( $kfr_label ); ?>
									</option>
								<?php endforeach; ?>
							</select>
						</div>
					</div>

					<p class="kfr-field__help">
						<?php esc_html_e( 'Ziyaretçinin işletim sisteminde "hareketi azalt" tercihi açıksa animasyonlar otomatik devre dışı kalır.', 'kuafor-randevu' ); ?>
					</p>
				</div>
			</div>

			<!-- SIRALAMA -->
			<div class="kfr-card kfr-mb">
				<div class="kfr-card__head">
					<h2 class="kfr-card__title"><?php esc_html_e( 'Sıralama ve Limit', 'kuafor-randevu' ); ?></h2>
				</div>
				<div class="kfr-card__body">
					<div class="kfr-grid-2">
						<div class="kfr-field">
							<label class="kfr-field__label" for="kfr-d-orderby"><?php esc_html_e( 'Sıralama Ölçütü', 'kuafor-randevu' ); ?></label>
							<select class="kfr-select" id="kfr-d-orderby" name="orderby">
								<?php
								$kfr_orders = array(
									'sort_order' => __( 'Panel sırası', 'kuafor-randevu' ),
									'name'       => __( 'Hizmet adı', 'kuafor-randevu' ),
									'price'      => __( 'Fiyat', 'kuafor-randevu' ),
									'duration'   => __( 'Süre', 'kuafor-randevu' ),
									'id'         => __( 'Eklenme sırası', 'kuafor-randevu' ),
								);
								?>
								<?php foreach ( $kfr_orders as $kfr_key => $kfr_label ) : ?>
									<option value="<?php echo esc_attr( $kfr_key ); ?>"
										<?php selected( (string) ( $module['orderby'] ?? 'sort_order' ), $kfr_key ); ?>>
										<?php echo esc_html( $kfr_label ); ?>
									</option>
								<?php endforeach; ?>
							</select>
						</div>

						<div class="kfr-field">
							<label class="kfr-field__label" for="kfr-d-order"><?php esc_html_e( 'Yön', 'kuafor-randevu' ); ?></label>
							<select class="kfr-select" id="kfr-d-order" name="order">
								<option value="ASC" <?php selected( (string) ( $module['order'] ?? 'ASC' ), 'ASC' ); ?>>
									<?php esc_html_e( 'Artan (A → Z)', 'kuafor-randevu' ); ?>
								</option>
								<option value="DESC" <?php selected( (string) ( $module['order'] ?? 'ASC' ), 'DESC' ); ?>>
									<?php esc_html_e( 'Azalan (Z → A)', 'kuafor-randevu' ); ?>
								</option>
							</select>
						</div>

						<div class="kfr-field">
							<label class="kfr-field__label" for="kfr-d-limit"><?php esc_html_e( 'Gösterilecek Hizmet Sayısı', 'kuafor-randevu' ); ?></label>
							<input type="number" class="kfr-input" id="kfr-d-limit" name="limit" min="0" max="200"
								value="<?php echo esc_attr( (string) ( $module['limit'] ?? 0 ) ); ?>">
							<span class="kfr-field__help"><?php esc_html_e( '0 = sınırsız.', 'kuafor-randevu' ); ?></span>
						</div>
					</div>
				</div>
			</div>
		</div>

		<div class="kfr-card kfr-mb">
			<div class="kfr-card__head kfr-card__head--footer">
				<button type="button" class="kfr-btn kfr-btn--primary" data-kfr-design-save>
					<?php esc_html_e( 'Tasarımı Kaydet', 'kuafor-randevu' ); ?>
				</button>
			</div>
		</div>
	</form>

	<!-- KISA KOD REFERANSI -->
	<div class="kfr-card">
		<div class="kfr-card__head">
			<h2 class="kfr-card__title"><?php esc_html_e( 'Kısa Kod Parametreleri', 'kuafor-randevu' ); ?></h2>
			<span class="kfr-muted"><?php esc_html_e( 'Parametreler bu sayfadaki ayarları geçersiz kılar.', 'kuafor-randevu' ); ?></span>
		</div>
		<div class="kfr-table-wrap">
			<table class="kfr-table">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Kısa Kod', 'kuafor-randevu' ); ?></th>
						<th><?php esc_html_e( 'Açıklama', 'kuafor-randevu' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php
					$kfr_examples = array(
						'[krs_services]' => __( 'Tüm hizmetleri panel ayarlarıyla listeler.', 'kuafor-randevu' ),
						'[krs_services category="sac"]' => __( 'Yalnızca belirtilen kategoriyi gösterir (slug, ad veya kimlik).', 'kuafor-randevu' ),
						'[krs_services category="sac,tirnak"]' => __( 'Birden fazla kategori (virgülle ayrılır).', 'kuafor-randevu' ),
						'[krs_services ids="3,7,8"]' => __( 'Yalnızca belirtilen hizmetleri, verilen sırayla gösterir.', 'kuafor-randevu' ),
						'[krs_services limit="6"]' => __( 'En fazla 6 hizmet gösterir.', 'kuafor-randevu' ),
						'[krs_services columns="4"]' => __( 'Masaüstünde 4 sütun kullanır.', 'kuafor-randevu' ),
						'[krs_services template="2"]' => __( 'Şablonu geçici olarak değiştirir (1, 2 veya 3).', 'kuafor-randevu' ),
						'[krs_services show_price="no"]' => __( 'Fiyatları gizler.', 'kuafor-randevu' ),
						'[krs_services show_image="no"]' => __( 'Fotoğrafsız liste görünümü.', 'kuafor-randevu' ),
						'[krs_services show_button="no"]' => __( 'Butonu tamamen kaldırır.', 'kuafor-randevu' ),
						'[krs_services button_text="Randevu Al"]' => __( 'Buton yazısını değiştirir.', 'kuafor-randevu' ),
						'[krs_services orderby="title" order="ASC"]' => __( 'Hizmet adına göre A→Z sıralar.', 'kuafor-randevu' ),
						'[krs_services show_price="yes" show_image="no" show_button="no"]' => __( 'Yalnızca ad ve fiyattan oluşan fiyat listesi.', 'kuafor-randevu' ),
					);
					?>
					<?php foreach ( $kfr_examples as $kfr_code => $kfr_desc ) : ?>
						<tr>
							<td><span class="kfr-code"><?php echo esc_html( $kfr_code ); ?></span></td>
							<td><?php echo esc_html( $kfr_desc ); ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>

		<?php if ( ! empty( $categories ) ) : ?>
			<div class="kfr-card__body">
				<h3 class="kfr-field__label"><?php esc_html_e( 'Kategori slug listesi', 'kuafor-randevu' ); ?></h3>
				<div class="kfr-flex kfr-gap kfr-wrap kfr-mt">
					<?php foreach ( $categories as $kfr_category ) : ?>
						<span class="kfr-badge kfr-badge--neutral">
							<?php echo esc_html( (string) $kfr_category['name'] ); ?>
							&rarr;
							<code><?php echo esc_html( (string) $kfr_category['slug'] ); ?></code>
						</span>
					<?php endforeach; ?>
				</div>
			</div>
		<?php endif; ?>
	</div>
</div>
