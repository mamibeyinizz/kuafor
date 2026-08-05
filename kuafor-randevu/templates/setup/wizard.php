<?php
/**
 * Kurulum sihirbazı.
 *
 * @package KuaforRandevu
 *
 * @var array<int, array{key: string, title: string, description: string}> $steps      Adımlar.
 * @var \KuaforRandevu\Models\Branch                                      $branch     Şube.
 * @var array<string, mixed>                                              $settings   Ayarlar.
 * @var array<int, array<string, mixed>>                                  $categories Kategoriler.
 * @var array<int, array<string, mixed>>                                  $services   Hizmetler.
 * @var \KuaforRandevu\Models\Staff[]                                     $staff      Personel.
 * @var \KuaforRandevu\Repositories\StaffRepository                       $staff_repo Personel deposu.
 * @var array<int, string>                                                $day_names  Gün adları.
 * @var string                                                            $nonce      Nonce.
 * @var bool                                                              $completed  Tamamlandı mı?
 * @var string                                                            $dashboard_url Panel bağlantısı.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$kfr_hours = $branch->business_hours();
$kfr_book  = $settings['booking'];
?>
<div class="kfr-setup" data-kfr-setup data-nonce="<?php echo esc_attr( $nonce ); ?>"
	data-dashboard="<?php echo esc_url( $dashboard_url ); ?>">

	<div class="kfr-setup__shell">

		<!-- Başlık -->
		<header class="kfr-setup__header">
			<div class="kfr-setup__logo">✂</div>
			<h1 class="kfr-setup__title"><?php esc_html_e( 'Kuaför Randevu Kurulumu', 'kuafor-randevu' ); ?></h1>
			<p class="kfr-setup__subtitle">
				<?php esc_html_e( 'Salonunuzu birkaç adımda randevu almaya hazır hâle getirelim.', 'kuafor-randevu' ); ?>
			</p>
		</header>

		<!-- Adım göstergesi -->
		<div class="kfr-setup__progress">
			<div class="kfr-setup__progress-bar" data-kfr-setup-progress></div>
		</div>

		<ol class="kfr-setup__steps">
			<?php foreach ( $steps as $kfr_index => $kfr_step ) : ?>
				<li class="kfr-setup__step" data-kfr-setup-indicator="<?php echo esc_attr( $kfr_step['key'] ); ?>">
					<span class="kfr-setup__step-badge"><?php echo esc_html( (string) ( $kfr_index + 1 ) ); ?></span>
					<span class="kfr-setup__step-label"><?php echo esc_html( $kfr_step['title'] ); ?></span>
				</li>
			<?php endforeach; ?>
		</ol>

		<div class="kfr-setup__alert" data-kfr-setup-alert hidden></div>

		<div class="kfr-setup__body">

			<!-- ADIM 1 — İŞLETME BİLGİLERİ -->
			<section class="kfr-setup__panel" data-kfr-setup-panel="business" hidden>
				<h2 class="kfr-setup__panel-title"><?php esc_html_e( 'İşletme Bilgileri', 'kuafor-randevu' ); ?></h2>
				<p class="kfr-setup__panel-desc">
					<?php esc_html_e( 'Bu bilgiler randevu formunda ve onay ekranında müşterilerinize gösterilir.', 'kuafor-randevu' ); ?>
				</p>

				<div class="kfr-media kfr-mb">
					<div class="kfr-media__preview">
						<?php if ( $branch->logo_url( 'thumbnail' ) ) : ?>
							<img src="<?php echo esc_url( $branch->logo_url( 'thumbnail' ) ); ?>" alt="">
						<?php else : ?>
							+
						<?php endif; ?>
					</div>
					<input type="hidden" name="logo_id" value="<?php echo esc_attr( (string) $branch->get( 'logo_id', 0 ) ); ?>">
					<div>
						<div class="kfr-field__label"><?php esc_html_e( 'Salon Logosu', 'kuafor-randevu' ); ?></div>
						<div class="kfr-flex kfr-gap">
							<button type="button" class="kfr-btn kfr-btn--sm" data-kfr-media>
								<?php esc_html_e( 'Logo Seç', 'kuafor-randevu' ); ?>
							</button>
							<button type="button" class="kfr-btn kfr-btn--sm" data-kfr-media-clear>
								<?php esc_html_e( 'Kaldır', 'kuafor-randevu' ); ?>
							</button>
						</div>
					</div>
				</div>

				<div class="kfr-grid-2">
					<div class="kfr-field">
						<label class="kfr-field__label" for="kfr-su-name"><?php esc_html_e( 'Salon Adı', 'kuafor-randevu' ); ?> *</label>
						<input type="text" class="kfr-input" id="kfr-su-name" name="name"
							value="<?php echo esc_attr( (string) $branch->get( 'name' ) ); ?>"
							placeholder="<?php esc_attr_e( 'Örn: Güzellik Merkezi', 'kuafor-randevu' ); ?>">
					</div>

					<div class="kfr-field">
						<label class="kfr-field__label" for="kfr-su-phone"><?php esc_html_e( 'Telefon', 'kuafor-randevu' ); ?></label>
						<input type="tel" class="kfr-input" id="kfr-su-phone" name="phone" placeholder="0212 123 45 67">
					</div>

					<div class="kfr-field">
						<label class="kfr-field__label" for="kfr-su-wa"><?php esc_html_e( 'WhatsApp', 'kuafor-randevu' ); ?></label>
						<input type="tel" class="kfr-input" id="kfr-su-wa" name="whatsapp" placeholder="0532 123 45 67">
					</div>

					<div class="kfr-field">
						<label class="kfr-field__label" for="kfr-su-email"><?php esc_html_e( 'E-Posta', 'kuafor-randevu' ); ?></label>
						<input type="email" class="kfr-input" id="kfr-su-email" name="email"
							value="<?php echo esc_attr( (string) $branch->get( 'email' ) ); ?>">
					</div>
				</div>

				<div class="kfr-field">
					<label class="kfr-field__label" for="kfr-su-address"><?php esc_html_e( 'Adres', 'kuafor-randevu' ); ?></label>
					<textarea class="kfr-textarea" id="kfr-su-address" name="address" rows="2"><?php echo esc_textarea( (string) $branch->get( 'address' ) ); ?></textarea>
				</div>

				<div class="kfr-field">
					<label class="kfr-field__label" for="kfr-su-map"><?php esc_html_e( 'Google Maps Konumu', 'kuafor-randevu' ); ?></label>
					<input type="url" class="kfr-input" id="kfr-su-map" name="map_url" placeholder="https://maps.google.com/...">
				</div>

				<fieldset class="kfr-fieldset">
					<legend class="kfr-fieldset__legend"><?php esc_html_e( 'Çalışma Saatleri ve Tatil Günleri', 'kuafor-randevu' ); ?></legend>

					<div class="kfr-schedule">
						<?php foreach ( $day_names as $kfr_day => $kfr_day_name ) : ?>
							<?php
							$kfr_config = $kfr_hours[ $kfr_day ] ?? array();
							$kfr_closed = ! empty( $kfr_config['closed'] );
							?>
							<div class="kfr-schedule__row<?php echo $kfr_closed ? ' kfr-schedule__row--off' : ''; ?>">
								<label class="kfr-switch">
									<input type="checkbox" name="hours[<?php echo esc_attr( (string) $kfr_day ); ?>][open_day]"
										value="1" data-kfr-day-toggle <?php checked( ! $kfr_closed ); ?>>
									<span class="kfr-switch__track"></span>
									<span><?php echo esc_html( $kfr_day_name ); ?></span>
								</label>

								<div class="kfr-schedule__times">
									<input type="time" name="hours[<?php echo esc_attr( (string) $kfr_day ); ?>][open]"
										value="<?php echo esc_attr( (string) ( $kfr_config['open'] ?? '09:00' ) ); ?>">
									<span>–</span>
									<input type="time" name="hours[<?php echo esc_attr( (string) $kfr_day ); ?>][close]"
										value="<?php echo esc_attr( (string) ( $kfr_config['close'] ?? '19:00' ) ); ?>">
									<span class="kfr-muted"><?php esc_html_e( 'Mola:', 'kuafor-randevu' ); ?></span>
									<input type="time" name="hours[<?php echo esc_attr( (string) $kfr_day ); ?>][break_start]">
									<span>–</span>
									<input type="time" name="hours[<?php echo esc_attr( (string) $kfr_day ); ?>][break_end]">
								</div>
							</div>
						<?php endforeach; ?>
					</div>

					<div class="kfr-field kfr-mt">
						<label class="kfr-switch">
							<input type="checkbox" name="import_holidays" value="1" checked>
							<span class="kfr-switch__track"></span>
							<span><?php esc_html_e( 'Türkiye resmi tatillerini otomatik ekle', 'kuafor-randevu' ); ?></span>
						</label>
						<span class="kfr-field__help">
							<?php esc_html_e( 'Resmi tatiller ve dini bayramlar 3 yıllık olarak randevuya kapatılır. Daha sonra ayarlardan değiştirebilirsiniz.', 'kuafor-randevu' ); ?>
						</span>
					</div>
				</fieldset>
			</section>

			<!-- ADIM 2 — HİZMETLER -->
			<section class="kfr-setup__panel" data-kfr-setup-panel="services" hidden>
				<h2 class="kfr-setup__panel-title"><?php esc_html_e( 'Hizmet Kategorileri ve Hizmetler', 'kuafor-randevu' ); ?></h2>
				<p class="kfr-setup__panel-desc">
					<?php esc_html_e( 'Kategori ekleyin, her kategorinin içine sunduğunuz hizmetleri tanımlayın.', 'kuafor-randevu' ); ?>
				</p>

				<div data-kfr-categories-list></div>

				<button type="button" class="kfr-btn kfr-btn--outline kfr-mt" data-kfr-add-category>
					+ <?php esc_html_e( 'Kategori Ekle', 'kuafor-randevu' ); ?>
				</button>

				<div class="kfr-setup__hint kfr-mt">
					<strong><?php esc_html_e( 'Örnek kategoriler:', 'kuafor-randevu' ); ?></strong>
					<?php esc_html_e( 'Saç · Tırnak · Cilt Bakımı · Makyaj', 'kuafor-randevu' ); ?>
					<div class="kfr-flex kfr-gap kfr-wrap kfr-mt">
						<button type="button" class="kfr-btn kfr-btn--sm" data-kfr-preset="salon">
							<?php esc_html_e( 'Hazır kategorileri ekle', 'kuafor-randevu' ); ?>
						</button>
					</div>
				</div>
			</section>

			<!-- ADIM 3 — PERSONELLER -->
			<section class="kfr-setup__panel" data-kfr-setup-panel="staff" hidden>
				<h2 class="kfr-setup__panel-title"><?php esc_html_e( 'Personeller', 'kuafor-randevu' ); ?></h2>
				<p class="kfr-setup__panel-desc">
					<?php esc_html_e( 'Her personel yalnızca işaretlediğiniz hizmetler için randevu alabilir.', 'kuafor-randevu' ); ?>
				</p>

				<div class="kfr-inline-alert kfr-inline-alert--info" data-kfr-staff-warning hidden>
					<?php esc_html_e( 'Personel eklemeden önce en az bir hizmet tanımlamalısınız.', 'kuafor-randevu' ); ?>
				</div>

				<div data-kfr-staff-list></div>

				<button type="button" class="kfr-btn kfr-btn--outline kfr-mt" data-kfr-add-staff>
					+ <?php esc_html_e( 'Personel Ekle', 'kuafor-randevu' ); ?>
				</button>
			</section>

			<!-- ADIM 4 — RANDEVU KURALLARI -->
			<section class="kfr-setup__panel" data-kfr-setup-panel="rules" hidden>
				<h2 class="kfr-setup__panel-title"><?php esc_html_e( 'Randevu Kuralları', 'kuafor-randevu' ); ?></h2>
				<p class="kfr-setup__panel-desc">
					<?php esc_html_e( 'Müşterilerin ne zaman ve nasıl randevu alabileceğini belirleyin.', 'kuafor-randevu' ); ?>
				</p>

				<div class="kfr-grid-2">
					<div class="kfr-field">
						<label class="kfr-field__label" for="kfr-su-min">
							<?php esc_html_e( 'Minimum randevu alma süresi', 'kuafor-randevu' ); ?>
						</label>
						<select class="kfr-select" id="kfr-su-min" name="min_lead_days">
							<?php foreach ( array( 0, 1, 2, 3, 7 ) as $kfr_lead ) : ?>
								<option value="<?php echo esc_attr( (string) $kfr_lead ); ?>"
									<?php selected( (int) $kfr_book['min_lead_days'], $kfr_lead ); ?>>
									<?php
									echo 0 === $kfr_lead
										? esc_html__( 'Sınır yok', 'kuafor-randevu' )
										: esc_html(
											sprintf(
												/* translators: %d: gün sayısı */
												_n( '%d gün öncesi', '%d gün öncesi', $kfr_lead, 'kuafor-randevu' ),
												$kfr_lead
											)
										);
									?>
								</option>
							<?php endforeach; ?>
						</select>
					</div>

					<div class="kfr-field">
						<label class="kfr-field__label" for="kfr-su-max">
							<?php esc_html_e( 'Maksimum randevu alma süresi', 'kuafor-randevu' ); ?>
						</label>
						<select class="kfr-select" id="kfr-su-max" name="max_advance_days">
							<?php foreach ( array( 7, 14, 30, 60, 90 ) as $kfr_advance ) : ?>
								<option value="<?php echo esc_attr( (string) $kfr_advance ); ?>"
									<?php selected( (int) $kfr_book['max_advance_days'], $kfr_advance ); ?>>
									<?php
									echo esc_html(
										sprintf(
											/* translators: %d: gün sayısı */
											__( '%d gün sonrası', 'kuafor-randevu' ),
											$kfr_advance
										)
									);
									?>
								</option>
							<?php endforeach; ?>
						</select>
					</div>

					<div class="kfr-field">
						<label class="kfr-field__label" for="kfr-su-slot"><?php esc_html_e( 'Saat aralığı', 'kuafor-randevu' ); ?></label>
						<select class="kfr-select" id="kfr-su-slot" name="slot_interval">
							<?php foreach ( array( 10, 15, 20, 30, 60 ) as $kfr_interval ) : ?>
								<option value="<?php echo esc_attr( (string) $kfr_interval ); ?>"
									<?php selected( (int) $kfr_book['slot_interval'], $kfr_interval ); ?>>
									<?php echo esc_html( (string) $kfr_interval ); ?> <?php esc_html_e( 'dakika', 'kuafor-randevu' ); ?>
								</option>
							<?php endforeach; ?>
						</select>
					</div>

					<div class="kfr-field">
						<label class="kfr-field__label" for="kfr-su-noshow">
							<?php esc_html_e( 'Kaç kez gelmezse engellensin?', 'kuafor-randevu' ); ?>
						</label>
						<input type="number" class="kfr-input" id="kfr-su-noshow" name="block_after_no_show" min="0" max="20"
							value="<?php echo esc_attr( (string) $kfr_book['block_after_no_show'] ); ?>">
					</div>
				</div>

				<fieldset class="kfr-fieldset">
					<div class="kfr-field">
						<label class="kfr-switch">
							<input type="checkbox" name="require_admin_approval" value="1"
								<?php checked( ! empty( $kfr_book['require_admin_approval'] ) ); ?>>
							<span class="kfr-switch__track"></span>
							<span><?php esc_html_e( 'Admin onayı zorunlu olsun', 'kuafor-randevu' ); ?></span>
						</label>
						<span class="kfr-field__help">
							<?php esc_html_e( 'Randevu oluşturulduğu anda "Beklemede" olarak kaydedilir ve saat hemen rezerve edilir. Onaylanana kadar başka kimse o saati seçemez.', 'kuafor-randevu' ); ?>
						</span>
					</div>

					<div class="kfr-field">
						<label class="kfr-switch">
							<input type="checkbox" name="allow_same_day" value="1"
								<?php checked( ! empty( $kfr_book['allow_same_day'] ) ); ?>>
							<span class="kfr-switch__track"></span>
							<span><?php esc_html_e( 'Aynı gün randevu alınabilsin', 'kuafor-randevu' ); ?></span>
						</label>
					</div>

					<div class="kfr-field">
						<label class="kfr-switch">
							<input type="checkbox" name="customer_can_cancel" value="1"
								<?php checked( ! empty( $kfr_book['customer_can_cancel'] ) ); ?>>
							<span class="kfr-switch__track"></span>
							<span><?php esc_html_e( 'Müşteri randevusunu iptal edebilsin', 'kuafor-randevu' ); ?></span>
						</label>
					</div>

					<div class="kfr-field">
						<label class="kfr-switch">
							<input type="checkbox" name="customer_can_reschedule" value="1"
								<?php checked( ! empty( $kfr_book['customer_can_reschedule'] ) ); ?>>
							<span class="kfr-switch__track"></span>
							<span><?php esc_html_e( 'Müşteri randevusunu değiştirebilsin', 'kuafor-randevu' ); ?></span>
						</label>
					</div>
				</fieldset>
			</section>

			<!-- ADIM 5 — BİLDİRİMLER -->
			<section class="kfr-setup__panel" data-kfr-setup-panel="notifications" hidden>
				<h2 class="kfr-setup__panel-title"><?php esc_html_e( 'Bildirim Ayarları', 'kuafor-randevu' ); ?></h2>
				<p class="kfr-setup__panel-desc">
					<?php esc_html_e( 'Yeni randevulardan nasıl haberdar olmak istersiniz?', 'kuafor-randevu' ); ?>
				</p>

				<div class="kfr-setup__channel kfr-setup__channel--active">
					<div class="kfr-setup__channel-head">
						<span class="kfr-setup__channel-icon">🔔</span>
						<div>
							<div class="kfr-setup__channel-name"><?php esc_html_e( 'Panel Bildirimi', 'kuafor-randevu' ); ?></div>
							<div class="kfr-setup__channel-desc">
								<?php esc_html_e( 'Yeni randevular yönetim panelinde bildirim olarak gösterilir.', 'kuafor-randevu' ); ?>
							</div>
						</div>
						<span class="kfr-badge kfr-badge--completed"><?php esc_html_e( 'Aktif', 'kuafor-randevu' ); ?></span>
					</div>
				</div>

				<div class="kfr-setup__channel">
					<div class="kfr-setup__channel-head">
						<span class="kfr-setup__channel-icon">✉️</span>
						<div>
							<div class="kfr-setup__channel-name"><?php esc_html_e( 'E-Posta Bildirimi', 'kuafor-randevu' ); ?></div>
							<div class="kfr-setup__channel-desc">
								<?php esc_html_e( 'Yeni randevu geldiğinde e-posta gönderilir. Ek yapılandırma gerektirmez.', 'kuafor-randevu' ); ?>
							</div>
						</div>
						<label class="kfr-switch">
							<input type="checkbox" name="email" value="1">
							<span class="kfr-switch__track"></span>
						</label>
					</div>

					<div class="kfr-field kfr-mt">
						<label class="kfr-field__label" for="kfr-su-notify-email">
							<?php esc_html_e( 'Bildirim e-posta adresi', 'kuafor-randevu' ); ?>
						</label>
						<input type="email" class="kfr-input" id="kfr-su-notify-email" name="admin_email"
							value="<?php echo esc_attr( (string) get_option( 'admin_email' ) ); ?>">
					</div>
				</div>

				<div class="kfr-setup__channel kfr-setup__channel--disabled">
					<div class="kfr-setup__channel-head">
						<span class="kfr-setup__channel-icon">💬</span>
						<div>
							<div class="kfr-setup__channel-name"><?php esc_html_e( 'SMS ve WhatsApp', 'kuafor-randevu' ); ?></div>
							<div class="kfr-setup__channel-desc">
								<?php esc_html_e( 'Altyapı hazır. API anahtarınızı Ayarlar > Bildirimler ekranından girdiğinizde ek kurulum gerekmeden devreye girer.', 'kuafor-randevu' ); ?>
							</div>
						</div>
						<span class="kfr-badge kfr-badge--neutral"><?php esc_html_e( 'Yakında', 'kuafor-randevu' ); ?></span>
					</div>
				</div>

				<div class="kfr-inline-alert kfr-inline-alert--info kfr-mt">
					<strong><?php esc_html_e( 'Ödeme sistemi yoktur.', 'kuafor-randevu' ); ?></strong>
					<?php esc_html_e( 'Bu eklenti kapora almaz, kart bilgisi istemez ve WooCommerce gerektirmez.', 'kuafor-randevu' ); ?>
				</div>
			</section>

			<!-- TAMAMLANDI -->
			<section class="kfr-setup__panel kfr-setup__done" data-kfr-setup-panel="done" hidden>
				<div class="kfr-setup__done-icon">🎉</div>
				<h2 class="kfr-setup__panel-title"><?php esc_html_e( 'Kurulum Tamamlandı!', 'kuafor-randevu' ); ?></h2>
				<p class="kfr-setup__panel-desc">
					<?php esc_html_e( 'Salonunuz artık online randevu almaya hazır. Randevu formunu istediğiniz sayfaya eklemek için aşağıdaki kısa kodu kullanın.', 'kuafor-randevu' ); ?>
				</p>

				<div class="kfr-setup__shortcode">
					<span class="kfr-code" data-kfr-shortcode>[kuafor_randevu]</span>
					<button type="button" class="kfr-btn kfr-btn--sm" data-kfr-copy>
						<?php esc_html_e( 'Kopyala', 'kuafor-randevu' ); ?>
					</button>
				</div>

				<p class="kfr-field__help kfr-mt">
					<?php esc_html_e( 'Elementor kullanıyorsanız "Kuaför Randevu" kategorisindeki "Randevu Formu" widget\'ını sürükleyip bırakabilirsiniz.', 'kuafor-randevu' ); ?>
				</p>

				<div class="kfr-flex kfr-gap kfr-wrap kfr-mt kfr-center">
					<a class="kfr-btn kfr-btn--primary" href="<?php echo esc_url( $dashboard_url ); ?>">
						<?php esc_html_e( 'Panele Git', 'kuafor-randevu' ); ?>
					</a>
					<a class="kfr-btn" href="<?php echo esc_url( admin_url( 'admin.php?page=kfr-settings' ) ); ?>">
						<?php esc_html_e( 'Ayarları İncele', 'kuafor-randevu' ); ?>
					</a>
				</div>
			</section>
		</div>

		<!-- Alt gezinme -->
		<footer class="kfr-setup__footer" data-kfr-setup-footer>
			<button type="button" class="kfr-btn" data-kfr-setup-prev>
				&#8592; <?php esc_html_e( 'Geri', 'kuafor-randevu' ); ?>
			</button>

			<button type="button" class="kfr-btn kfr-btn--ghost" data-kfr-setup-skip>
				<?php esc_html_e( 'Kurulumu atla', 'kuafor-randevu' ); ?>
			</button>

			<button type="button" class="kfr-btn kfr-btn--primary" data-kfr-setup-next>
				<span data-kfr-setup-next-label><?php esc_html_e( 'Devam Et', 'kuafor-randevu' ); ?></span> &#8594;
			</button>
		</footer>
	</div>

	<!-- Kategori satırı şablonu -->
	<template data-kfr-category-template>
		<div class="kfr-setup__group" data-kfr-category-row>
			<div class="kfr-setup__group-head">
				<input type="text" class="kfr-input kfr-setup__group-name" data-field="name"
					placeholder="<?php esc_attr_e( 'Kategori adı (örn: Saç)', 'kuafor-randevu' ); ?>">
				<input type="color" class="kfr-input kfr-setup__color" data-field="color" value="#c2185b">
				<button type="button" class="kfr-btn kfr-btn--sm kfr-btn--danger" data-kfr-remove-category>&times;</button>
			</div>

			<div class="kfr-setup__services" data-kfr-services-list></div>

			<button type="button" class="kfr-btn kfr-btn--sm" data-kfr-add-service>
				+ <?php esc_html_e( 'Hizmet Ekle', 'kuafor-randevu' ); ?>
			</button>
		</div>
	</template>

	<!-- Hizmet satırı şablonu -->
	<template data-kfr-service-template>
		<div class="kfr-setup__service" data-kfr-service-row>
			<input type="text" class="kfr-input" data-field="name"
				placeholder="<?php esc_attr_e( 'Hizmet adı', 'kuafor-randevu' ); ?>">
			<input type="number" class="kfr-input kfr-setup__narrow" data-field="duration" min="5" step="5" value="30"
				placeholder="<?php esc_attr_e( 'Süre', 'kuafor-randevu' ); ?>">
			<span class="kfr-muted"><?php esc_html_e( 'dk', 'kuafor-randevu' ); ?></span>
			<input type="number" class="kfr-input kfr-setup__narrow" data-field="price" min="0" step="0.01" value="0"
				placeholder="<?php esc_attr_e( 'Fiyat', 'kuafor-randevu' ); ?>">
			<button type="button" class="kfr-btn kfr-btn--sm kfr-btn--danger" data-kfr-remove-service>&times;</button>
		</div>
	</template>

	<!-- Personel satırı şablonu -->
	<template data-kfr-staff-template>
		<div class="kfr-setup__group" data-kfr-staff-row>
			<div class="kfr-setup__group-head">
				<input type="text" class="kfr-input" data-field="first_name"
					placeholder="<?php esc_attr_e( 'Ad', 'kuafor-randevu' ); ?>">
				<input type="text" class="kfr-input" data-field="last_name"
					placeholder="<?php esc_attr_e( 'Soyad', 'kuafor-randevu' ); ?>">
				<button type="button" class="kfr-btn kfr-btn--sm kfr-btn--danger" data-kfr-remove-staff>&times;</button>
			</div>

			<div class="kfr-grid-2 kfr-mt">
				<input type="text" class="kfr-input" data-field="title"
					placeholder="<?php esc_attr_e( 'Ünvan (örn: Kıdemli Kuaför)', 'kuafor-randevu' ); ?>">
				<input type="text" class="kfr-input" data-field="specialty"
					placeholder="<?php esc_attr_e( 'Uzmanlık (örn: Balyaj)', 'kuafor-randevu' ); ?>">
				<input type="tel" class="kfr-input" data-field="phone"
					placeholder="<?php esc_attr_e( 'Telefon', 'kuafor-randevu' ); ?>">
				<input type="email" class="kfr-input" data-field="email"
					placeholder="<?php esc_attr_e( 'E-posta', 'kuafor-randevu' ); ?>">
			</div>

			<div class="kfr-setup__subtitle"><?php esc_html_e( 'Verebileceği hizmetler', 'kuafor-randevu' ); ?></div>
			<div class="kfr-checks" data-kfr-staff-services></div>

			<div class="kfr-setup__subtitle"><?php esc_html_e( 'Çalışma günleri ve saatleri', 'kuafor-randevu' ); ?></div>
			<div class="kfr-schedule" data-kfr-staff-schedule>
				<?php foreach ( $day_names as $kfr_day => $kfr_day_name ) : ?>
					<div class="kfr-schedule__row<?php echo 0 === $kfr_day ? ' kfr-schedule__row--off' : ''; ?>" data-day="<?php echo esc_attr( (string) $kfr_day ); ?>">
						<label class="kfr-switch">
							<input type="checkbox" data-schedule="is_working" data-kfr-day-toggle
								<?php checked( 0 !== $kfr_day ); ?>>
							<span class="kfr-switch__track"></span>
							<span><?php echo esc_html( $kfr_day_name ); ?></span>
						</label>
						<div class="kfr-schedule__times">
							<input type="time" data-schedule="start_time" value="09:00">
							<span>–</span>
							<input type="time" data-schedule="end_time" value="19:00">
							<span class="kfr-muted"><?php esc_html_e( 'Mola:', 'kuafor-randevu' ); ?></span>
							<input type="time" data-schedule="break_start">
							<span>–</span>
							<input type="time" data-schedule="break_end">
						</div>
					</div>
				<?php endforeach; ?>
			</div>
		</div>
	</template>
</div>
