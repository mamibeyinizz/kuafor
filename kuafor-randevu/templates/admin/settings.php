<?php
/**
 * Ayarlar ekranı.
 *
 * @package KuaforRandevu
 *
 * @var array<string, mixed>                                    $settings   Ayarlar.
 * @var \KuaforRandevu\Models\Branch                            $branch     Şube.
 * @var \KuaforRandevu\Models\Holiday[]                         $holidays   Tatiller.
 * @var array<string, \KuaforRandevu\Notifications\ChannelInterface> $channels Bildirim kanalları.
 * @var \KuaforRandevu\Notifications\NotificationManager        $manager    Bildirim yöneticisi.
 * @var array<int, string>                                      $day_names  Gün adları.
 * @var string[]                                                $tabs       Sekmeler.
 * @var string                                                  $active_tab Aktif sekme.
 * @var \WP_Post[]                                              $pages      Sayfalar.
 */

use KuaforRandevu\Support\Formatter;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$kfr_base   = admin_url( 'admin.php?page=kfr-settings' );
$kfr_hours  = $branch->business_hours();
$kfr_book   = $settings['booking'];
$kfr_wizard = $settings['wizard'];
$kfr_notify = $settings['notify'];

$kfr_tab_labels = array(
	'business' => __( 'İşletme', 'kuafor-randevu' ),
	'booking'  => __( 'Randevu Kuralları', 'kuafor-randevu' ),
	'wizard'   => __( 'Randevu Formu', 'kuafor-randevu' ),
	'notify'   => __( 'Bildirimler', 'kuafor-randevu' ),
	'advanced' => __( 'Gelişmiş', 'kuafor-randevu' ),
);
?>
<div class="wrap kfr-app">

	<div class="kfr-page-head">
		<div>
			<h1 class="kfr-page-head__title"><?php esc_html_e( 'Ayarlar', 'kuafor-randevu' ); ?></h1>
			<p class="kfr-page-head__subtitle">
				<?php esc_html_e( 'Salon bilgileri, randevu kuralları ve form görünümü.', 'kuafor-randevu' ); ?>
			</p>
		</div>
		<div class="kfr-page-head__actions">
			<a class="kfr-btn" href="<?php echo esc_url( admin_url( 'admin.php?page=kfr-setup' ) ); ?>">
				<?php esc_html_e( 'Kurulum Sihirbazı', 'kuafor-randevu' ); ?>
			</a>
		</div>
	</div>

	<div class="kfr-tabs">
		<?php foreach ( $tabs as $kfr_tab ) : ?>
			<a class="kfr-tab<?php echo $active_tab === $kfr_tab ? ' is-active' : ''; ?>"
				href="<?php echo esc_url( add_query_arg( 'tab', $kfr_tab, $kfr_base ) ); ?>">
				<?php echo esc_html( $kfr_tab_labels[ $kfr_tab ] ?? $kfr_tab ); ?>
			</a>
		<?php endforeach; ?>
	</div>

	<?php if ( 'business' === $active_tab ) : ?>
		<!-- ============================ İŞLETME ============================ -->
		<form class="kfr-card" onsubmit="return false">
			<div class="kfr-card__body">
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
						<label class="kfr-field__label" for="kfr-b-name"><?php esc_html_e( 'Salon Adı', 'kuafor-randevu' ); ?> *</label>
						<input type="text" class="kfr-input" id="kfr-b-name" name="name"
							value="<?php echo esc_attr( (string) $branch->get( 'name' ) ); ?>">
					</div>

					<div class="kfr-field">
						<label class="kfr-field__label" for="kfr-b-email"><?php esc_html_e( 'E-Posta', 'kuafor-randevu' ); ?></label>
						<input type="email" class="kfr-input" id="kfr-b-email" name="email"
							value="<?php echo esc_attr( (string) $branch->get( 'email' ) ); ?>">
					</div>

					<div class="kfr-field">
						<label class="kfr-field__label" for="kfr-b-phone"><?php esc_html_e( 'Telefon', 'kuafor-randevu' ); ?></label>
						<input type="tel" class="kfr-input" id="kfr-b-phone" name="phone"
							value="<?php echo esc_attr( Formatter::phone( (string) $branch->get( 'phone' ) ) ); ?>">
					</div>

					<div class="kfr-field">
						<label class="kfr-field__label" for="kfr-b-wa"><?php esc_html_e( 'WhatsApp', 'kuafor-randevu' ); ?></label>
						<input type="tel" class="kfr-input" id="kfr-b-wa" name="whatsapp"
							value="<?php echo esc_attr( Formatter::phone( (string) $branch->get( 'whatsapp' ) ) ); ?>">
					</div>
				</div>

				<div class="kfr-field">
					<label class="kfr-field__label" for="kfr-b-address"><?php esc_html_e( 'Adres', 'kuafor-randevu' ); ?></label>
					<textarea class="kfr-textarea" id="kfr-b-address" name="address" rows="2"><?php echo esc_textarea( (string) $branch->get( 'address' ) ); ?></textarea>
				</div>

				<div class="kfr-field">
					<label class="kfr-field__label" for="kfr-b-map"><?php esc_html_e( 'Google Maps Bağlantısı', 'kuafor-randevu' ); ?></label>
					<input type="url" class="kfr-input" id="kfr-b-map" name="map_url"
						value="<?php echo esc_attr( (string) $branch->get( 'map_url' ) ); ?>"
						placeholder="https://maps.google.com/...">
				</div>

				<!-- Çalışma saatleri -->
				<fieldset class="kfr-fieldset">
					<legend class="kfr-fieldset__legend"><?php esc_html_e( 'Çalışma Saatleri', 'kuafor-randevu' ); ?></legend>

					<div class="kfr-schedule">
						<?php foreach ( $day_names as $kfr_day => $kfr_day_name ) : ?>
							<?php
							$kfr_config = $kfr_hours[ $kfr_day ] ?? array();
							$kfr_closed = ! empty( $kfr_config['closed'] );
							?>
							<div class="kfr-schedule__row<?php echo $kfr_closed ? ' is-off' : ''; ?>" data-day="<?php echo esc_attr( (string) $kfr_day ); ?>">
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
									<input type="time" name="hours[<?php echo esc_attr( (string) $kfr_day ); ?>][break_start]"
										value="<?php echo esc_attr( (string) ( $kfr_config['break_start'] ?? '' ) ); ?>">
									<span>–</span>
									<input type="time" name="hours[<?php echo esc_attr( (string) $kfr_day ); ?>][break_end]"
										value="<?php echo esc_attr( (string) ( $kfr_config['break_end'] ?? '' ) ); ?>">
								</div>
							</div>
						<?php endforeach; ?>
					</div>
				</fieldset>

				<!-- Tatil günleri -->
				<fieldset class="kfr-fieldset" data-kfr-holiday-form>
					<legend class="kfr-fieldset__legend"><?php esc_html_e( 'Tatil Günleri', 'kuafor-randevu' ); ?></legend>

					<div class="kfr-flex kfr-gap kfr-wrap kfr-mb">
						<button type="button" class="kfr-btn kfr-btn--sm" data-kfr-import-holidays>
							<?php esc_html_e( 'Resmi Tatilleri İçe Aktar', 'kuafor-randevu' ); ?>
						</button>
						<span class="kfr-field__help">
							<?php esc_html_e( 'Türkiye resmi tatilleri ve dini bayramlar 3 yıllık olarak eklenir.', 'kuafor-randevu' ); ?>
						</span>
					</div>

					<input type="hidden" name="id" value="0">

					<div class="kfr-grid-2">
						<div class="kfr-field">
							<label class="kfr-field__label" for="kfr-h-title"><?php esc_html_e( 'Tatil adı', 'kuafor-randevu' ); ?></label>
							<input type="text" class="kfr-input" id="kfr-h-title" name="title"
								placeholder="<?php esc_attr_e( 'Örn: Yıllık izin', 'kuafor-randevu' ); ?>">
						</div>
						<div class="kfr-field">
							<label class="kfr-field__label"><?php esc_html_e( 'Tekrar', 'kuafor-randevu' ); ?></label>
							<label class="kfr-switch">
								<input type="checkbox" name="is_recurring" value="1">
								<span class="kfr-switch__track"></span>
								<span><?php esc_html_e( 'Her yıl tekrarla', 'kuafor-randevu' ); ?></span>
							</label>
						</div>
						<div class="kfr-field">
							<label class="kfr-field__label" for="kfr-h-date"><?php esc_html_e( 'Başlangıç', 'kuafor-randevu' ); ?></label>
							<input type="date" class="kfr-input" id="kfr-h-date" name="date">
						</div>
						<div class="kfr-field">
							<label class="kfr-field__label" for="kfr-h-end"><?php esc_html_e( 'Bitiş', 'kuafor-randevu' ); ?></label>
							<input type="date" class="kfr-input" id="kfr-h-end" name="end_date">
						</div>
					</div>

					<button type="button" class="kfr-btn kfr-btn--primary kfr-btn--sm" data-kfr-holiday-save>
						<?php esc_html_e( 'Tatil Ekle', 'kuafor-randevu' ); ?>
					</button>

					<?php if ( ! empty( $holidays ) ) : ?>
						<div class="kfr-table-wrap kfr-mt">
							<table class="kfr-table">
								<tbody>
									<?php foreach ( $holidays as $kfr_holiday ) : ?>
										<tr>
											<td>
												<span class="kfr-strong"><?php echo esc_html( (string) $kfr_holiday->get( 'title' ) ); ?></span>
												<?php if ( 'official' === (string) $kfr_holiday->get( 'type' ) ) : ?>
													<span class="kfr-badge kfr-badge--neutral"><?php esc_html_e( 'Resmi', 'kuafor-randevu' ); ?></span>
												<?php endif; ?>
											</td>
											<td class="kfr-nowrap">
												<?php echo esc_html( Formatter::date( (string) $kfr_holiday->get( 'date' ), false ) ); ?>
												<?php if ( $kfr_holiday->get( 'end_date' ) ) : ?>
													– <?php echo esc_html( Formatter::date( (string) $kfr_holiday->get( 'end_date' ), false ) ); ?>
												<?php endif; ?>
												<?php if ( $kfr_holiday->get( 'is_recurring' ) ) : ?>
													<span class="kfr-muted"><?php esc_html_e( '(her yıl)', 'kuafor-randevu' ); ?></span>
												<?php endif; ?>
											</td>
											<td class="kfr-text-right">
												<button type="button" class="kfr-btn kfr-btn--sm kfr-btn--danger"
													data-kfr-holiday-delete="<?php echo esc_attr( (string) $kfr_holiday->id() ); ?>">
													<?php esc_html_e( 'Sil', 'kuafor-randevu' ); ?>
												</button>
											</td>
										</tr>
									<?php endforeach; ?>
								</tbody>
							</table>
						</div>
					<?php endif; ?>
				</fieldset>
			</div>

			<div class="kfr-card__head" style="border-top:1px solid var(--kfr-border);border-bottom:none;justify-content:flex-end">
				<button type="button" class="kfr-btn kfr-btn--primary" data-kfr-settings-save="business">
					<?php esc_html_e( 'İşletme Bilgilerini Kaydet', 'kuafor-randevu' ); ?>
				</button>
			</div>
		</form>

	<?php elseif ( 'booking' === $active_tab ) : ?>
		<!-- ======================= RANDEVU KURALLARI ======================= -->
		<form class="kfr-card" onsubmit="return false">
			<div class="kfr-card__body">
				<div class="kfr-grid-2">
					<div class="kfr-field">
						<label class="kfr-field__label" for="kfr-r-min">
							<?php esc_html_e( 'Minimum randevu alma süresi (gün)', 'kuafor-randevu' ); ?>
						</label>
						<input type="number" class="kfr-input" id="kfr-r-min" name="min_lead_days" min="0" max="90"
							value="<?php echo esc_attr( (string) $kfr_book['min_lead_days'] ); ?>">
						<span class="kfr-field__help">
							<?php esc_html_e( 'Müşteri en erken kaç gün sonrası için randevu alabilir? 1 = yarından itibaren.', 'kuafor-randevu' ); ?>
						</span>
					</div>

					<div class="kfr-field">
						<label class="kfr-field__label" for="kfr-r-max">
							<?php esc_html_e( 'Maksimum randevu alma süresi (gün)', 'kuafor-randevu' ); ?>
						</label>
						<input type="number" class="kfr-input" id="kfr-r-max" name="max_advance_days" min="1" max="365"
							value="<?php echo esc_attr( (string) $kfr_book['max_advance_days'] ); ?>">
						<span class="kfr-field__help">
							<?php esc_html_e( 'Takvimde en fazla kaç gün ileriye randevu açılsın?', 'kuafor-randevu' ); ?>
						</span>
					</div>

					<div class="kfr-field">
						<label class="kfr-field__label" for="kfr-r-slot"><?php esc_html_e( 'Saat aralığı (dakika)', 'kuafor-randevu' ); ?></label>
						<select class="kfr-select" id="kfr-r-slot" name="slot_interval">
							<?php foreach ( array( 5, 10, 15, 20, 30, 60 ) as $kfr_interval ) : ?>
								<option value="<?php echo esc_attr( (string) $kfr_interval ); ?>"
									<?php selected( (int) $kfr_book['slot_interval'], $kfr_interval ); ?>>
									<?php echo esc_html( (string) $kfr_interval ); ?> <?php esc_html_e( 'dakika', 'kuafor-randevu' ); ?>
								</option>
							<?php endforeach; ?>
						</select>
						<span class="kfr-field__help">
							<?php esc_html_e( 'Saat ızgarasındaki adım aralığı. 15 dakika çoğu salon için uygundur.', 'kuafor-randevu' ); ?>
						</span>
					</div>

					<div class="kfr-field">
						<label class="kfr-field__label" for="kfr-r-pending">
							<?php esc_html_e( 'Müşteri başına bekleyen randevu limiti', 'kuafor-randevu' ); ?>
						</label>
						<input type="number" class="kfr-input" id="kfr-r-pending" name="max_pending_per_customer" min="0" max="20"
							value="<?php echo esc_attr( (string) $kfr_book['max_pending_per_customer'] ); ?>">
						<span class="kfr-field__help">
							<?php esc_html_e( 'Sahte toplu randevu taleplerine karşı koruma. 0 = sınırsız.', 'kuafor-randevu' ); ?>
						</span>
					</div>

					<div class="kfr-field">
						<label class="kfr-field__label" for="kfr-r-noshow">
							<?php esc_html_e( 'Kaç kez gelmezse engellensin?', 'kuafor-randevu' ); ?>
						</label>
						<input type="number" class="kfr-input" id="kfr-r-noshow" name="block_after_no_show" min="0" max="20"
							value="<?php echo esc_attr( (string) $kfr_book['block_after_no_show'] ); ?>">
						<span class="kfr-field__help">
							<?php esc_html_e( 'Bu sayıya ulaşan müşteri otomatik olarak randevu alamaz. 0 = kapalı.', 'kuafor-randevu' ); ?>
						</span>
					</div>
				</div>

				<fieldset class="kfr-fieldset">
					<legend class="kfr-fieldset__legend"><?php esc_html_e( 'Onay ve İzinler', 'kuafor-randevu' ); ?></legend>

					<div class="kfr-field">
						<label class="kfr-switch">
							<input type="checkbox" name="require_admin_approval" value="1"
								<?php checked( ! empty( $kfr_book['require_admin_approval'] ) ); ?>>
							<span class="kfr-switch__track"></span>
							<span><?php esc_html_e( 'Admin onayı zorunlu olsun', 'kuafor-randevu' ); ?></span>
						</label>
						<span class="kfr-field__help">
							<?php esc_html_e( 'Açıkken randevular "Beklemede" olarak kaydedilir ve saat hemen rezerve edilir. Reddedilirse saat tekrar açılır.', 'kuafor-randevu' ); ?>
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

					<div class="kfr-field">
						<label class="kfr-switch">
							<input type="checkbox" name="auto_assign_staff" value="1"
								<?php checked( ! empty( $kfr_book['auto_assign_staff'] ) ); ?>>
							<span class="kfr-switch__track"></span>
							<span><?php esc_html_e( '"Fark etmez" seçeneği gösterilsin', 'kuafor-randevu' ); ?></span>
						</label>
						<span class="kfr-field__help">
							<?php esc_html_e( 'Müşteri personel seçmek zorunda kalmaz; ilk müsait personel atanır.', 'kuafor-randevu' ); ?>
						</span>
					</div>
				</fieldset>

				<div class="kfr-inline-alert kfr-inline-alert--info">
					<strong><?php esc_html_e( 'Çakışma koruması her zaman aktiftir.', 'kuafor-randevu' ); ?></strong>
					<?php esc_html_e( 'Beklemede olan saatler diğer müşteriler tarafından seçilemez; aynı personele aynı saatte ikinci randevu veritabanı seviyesinde engellenir.', 'kuafor-randevu' ); ?>
				</div>
			</div>

			<div class="kfr-card__head" style="border-top:1px solid var(--kfr-border);border-bottom:none;justify-content:flex-end">
				<button type="button" class="kfr-btn kfr-btn--primary" data-kfr-settings-save="booking">
					<?php esc_html_e( 'Kuralları Kaydet', 'kuafor-randevu' ); ?>
				</button>
			</div>
		</form>

	<?php elseif ( 'wizard' === $active_tab ) : ?>
		<!-- ========================= RANDEVU FORMU ========================= -->
		<form class="kfr-card" onsubmit="return false">
			<div class="kfr-card__body">
				<div class="kfr-inline-alert kfr-inline-alert--info">
					<?php esc_html_e( 'Randevu formunu herhangi bir sayfaya eklemek için şu kısa kodu kullanın:', 'kuafor-randevu' ); ?>
					<span class="kfr-code">[kuafor_randevu]</span>
					<?php esc_html_e( 'Elementor kullanıyorsanız "Randevu Formu" widget\'ını sürükleyebilirsiniz.', 'kuafor-randevu' ); ?>
				</div>

				<div class="kfr-grid-2">
					<div class="kfr-field">
						<label class="kfr-field__label" for="kfr-w-primary"><?php esc_html_e( 'Ana renk', 'kuafor-randevu' ); ?></label>
						<input type="color" class="kfr-input" id="kfr-w-primary" name="primary_color"
							value="<?php echo esc_attr( (string) $kfr_wizard['primary_color'] ); ?>">
					</div>

					<div class="kfr-field">
						<label class="kfr-field__label" for="kfr-w-accent"><?php esc_html_e( 'İkincil renk', 'kuafor-randevu' ); ?></label>
						<input type="color" class="kfr-input" id="kfr-w-accent" name="accent_color"
							value="<?php echo esc_attr( (string) $kfr_wizard['accent_color'] ); ?>">
					</div>

					<div class="kfr-field">
						<label class="kfr-field__label" for="kfr-w-radius"><?php esc_html_e( 'Köşe yuvarlaklığı (px)', 'kuafor-randevu' ); ?></label>
						<input type="number" class="kfr-input" id="kfr-w-radius" name="radius" min="0" max="40"
							value="<?php echo esc_attr( (string) $kfr_wizard['radius'] ); ?>">
					</div>

					<div class="kfr-field">
						<label class="kfr-field__label" for="kfr-w-theme"><?php esc_html_e( 'Tema', 'kuafor-randevu' ); ?></label>
						<select class="kfr-select" id="kfr-w-theme" name="theme">
							<option value="light" <?php selected( $kfr_wizard['theme'], 'light' ); ?>>
								<?php esc_html_e( 'Açık', 'kuafor-randevu' ); ?>
							</option>
							<option value="dark" <?php selected( $kfr_wizard['theme'], 'dark' ); ?>>
								<?php esc_html_e( 'Koyu', 'kuafor-randevu' ); ?>
							</option>
						</select>
					</div>
				</div>

				<fieldset class="kfr-fieldset">
					<legend class="kfr-fieldset__legend"><?php esc_html_e( 'Form Davranışı', 'kuafor-randevu' ); ?></legend>

					<div class="kfr-field">
						<label class="kfr-switch">
							<input type="checkbox" name="show_prices" value="1" <?php checked( ! empty( $kfr_wizard['show_prices'] ) ); ?>>
							<span class="kfr-switch__track"></span>
							<span><?php esc_html_e( 'Fiyatları göster', 'kuafor-randevu' ); ?></span>
						</label>
					</div>

					<div class="kfr-field">
						<label class="kfr-switch">
							<input type="checkbox" name="show_staff_step" value="1" <?php checked( ! empty( $kfr_wizard['show_staff_step'] ) ); ?>>
							<span class="kfr-switch__track"></span>
							<span><?php esc_html_e( 'Personel seçim adımını göster', 'kuafor-randevu' ); ?></span>
						</label>
					</div>

					<div class="kfr-field">
						<label class="kfr-switch">
							<input type="checkbox" name="require_email" value="1" <?php checked( ! empty( $kfr_wizard['require_email'] ) ); ?>>
							<span class="kfr-switch__track"></span>
							<span><?php esc_html_e( 'E-posta adresi zorunlu olsun', 'kuafor-randevu' ); ?></span>
						</label>
					</div>

					<div class="kfr-field">
						<label class="kfr-switch">
							<input type="checkbox" name="terms_required" value="1" <?php checked( ! empty( $kfr_wizard['terms_required'] ) ); ?>>
							<span class="kfr-switch__track"></span>
							<span><?php esc_html_e( 'KVKK onayı zorunlu olsun', 'kuafor-randevu' ); ?></span>
						</label>
						<span class="kfr-field__help">
							<?php esc_html_e( 'Türkiye\'de kişisel veri işlenmesi için açık rıza yasal zorunluluktur. Onay, IP ve zaman damgasıyla birlikte kaydedilir.', 'kuafor-randevu' ); ?>
						</span>
					</div>
				</fieldset>

				<div class="kfr-field">
					<label class="kfr-field__label" for="kfr-w-kvkk-page"><?php esc_html_e( 'KVKK sayfası', 'kuafor-randevu' ); ?></label>
					<select class="kfr-select" id="kfr-w-kvkk-page" name="kvkk_page_id">
						<option value="0"><?php esc_html_e( '— Seçilmedi —', 'kuafor-randevu' ); ?></option>
						<?php foreach ( $pages as $kfr_page ) : ?>
							<option value="<?php echo esc_attr( (string) $kfr_page->ID ); ?>"
								<?php selected( (int) $kfr_wizard['kvkk_page_id'], $kfr_page->ID ); ?>>
								<?php echo esc_html( $kfr_page->post_title ); ?>
							</option>
						<?php endforeach; ?>
					</select>
				</div>

				<div class="kfr-field">
					<label class="kfr-field__label" for="kfr-w-kvkk"><?php esc_html_e( 'KVKK onay metni', 'kuafor-randevu' ); ?></label>
					<textarea class="kfr-textarea" id="kfr-w-kvkk" name="kvkk_text" rows="3"
						placeholder="<?php esc_attr_e( 'Boş bırakılırsa varsayılan metin kullanılır.', 'kuafor-randevu' ); ?>"><?php echo esc_textarea( (string) $kfr_wizard['kvkk_text'] ); ?></textarea>
				</div>

				<div class="kfr-field">
					<label class="kfr-field__label" for="kfr-w-success"><?php esc_html_e( 'Başarı mesajı', 'kuafor-randevu' ); ?></label>
					<textarea class="kfr-textarea" id="kfr-w-success" name="success_message" rows="2"
						placeholder="<?php esc_attr_e( 'Randevu talebiniz alınmıştır…', 'kuafor-randevu' ); ?>"><?php echo esc_textarea( (string) $kfr_wizard['success_message'] ); ?></textarea>
				</div>
			</div>

			<div class="kfr-card__head" style="border-top:1px solid var(--kfr-border);border-bottom:none;justify-content:flex-end">
				<button type="button" class="kfr-btn kfr-btn--primary" data-kfr-settings-save="wizard">
					<?php esc_html_e( 'Form Ayarlarını Kaydet', 'kuafor-randevu' ); ?>
				</button>
			</div>
		</form>

	<?php elseif ( 'notify' === $active_tab ) : ?>
		<!-- =========================== BİLDİRİMLER =========================== -->
		<form class="kfr-card" onsubmit="return false">
			<div class="kfr-card__body">
				<div class="kfr-inline-alert kfr-inline-alert--info">
					<?php esc_html_e( 'Şu anda yalnızca panel bildirimi aktiftir. SMS, WhatsApp ve e-posta altyapısı hazır durumdadır; API bilgileri girildiğinde ek kurulum gerekmeden devreye girer.', 'kuafor-randevu' ); ?>
				</div>

				<div class="kfr-field">
					<label class="kfr-field__label" for="kfr-n-email"><?php esc_html_e( 'Bildirim e-posta adresi', 'kuafor-randevu' ); ?></label>
					<input type="email" class="kfr-input" id="kfr-n-email" name="admin_email"
						value="<?php echo esc_attr( (string) $kfr_notify['admin_email'] ); ?>"
						placeholder="<?php echo esc_attr( (string) get_option( 'admin_email' ) ); ?>">
				</div>

				<?php foreach ( $channels as $kfr_id => $kfr_channel ) : ?>
					<?php
					$kfr_available = $kfr_channel->is_available();
					$kfr_enabled   = $manager->is_enabled( $kfr_id );
					$kfr_locked    = ( 'admin_panel' === $kfr_id );
					?>
					<fieldset class="kfr-fieldset">
						<legend class="kfr-fieldset__legend">
							<?php echo esc_html( $kfr_channel->get_label() ); ?>
							<?php if ( ! $kfr_available ) : ?>
								<span class="kfr-badge kfr-badge--neutral"><?php esc_html_e( 'Yapılandırma gerekli', 'kuafor-randevu' ); ?></span>
							<?php endif; ?>
						</legend>

						<p class="kfr-field__help kfr-mb"><?php echo esc_html( $kfr_channel->get_description() ); ?></p>

						<div class="kfr-field">
							<label class="kfr-switch">
								<input type="checkbox" name="<?php echo esc_attr( $kfr_id ); ?>" value="1"
									<?php checked( $kfr_enabled ); ?>
									<?php disabled( $kfr_locked ); ?>>
								<span class="kfr-switch__track"></span>
								<span>
									<?php
									echo $kfr_locked
										? esc_html__( 'Her zaman aktif', 'kuafor-randevu' )
										: esc_html__( 'Etkinleştir', 'kuafor-randevu' );
									?>
								</span>
							</label>
						</div>

						<?php if ( 'sms' === $kfr_id ) : ?>
							<div class="kfr-grid-2">
								<div class="kfr-field">
									<label class="kfr-field__label" for="kfr-sms-driver"><?php esc_html_e( 'Sağlayıcı', 'kuafor-randevu' ); ?></label>
									<input type="text" class="kfr-input" id="kfr-sms-driver" name="sms_driver"
										value="<?php echo esc_attr( (string) $kfr_notify['providers']['sms']['driver'] ); ?>"
										placeholder="<?php esc_attr_e( 'Örn: netgsm, iletimerkezi', 'kuafor-randevu' ); ?>">
								</div>
								<div class="kfr-field">
									<label class="kfr-field__label" for="kfr-sms-key"><?php esc_html_e( 'API anahtarı', 'kuafor-randevu' ); ?></label>
									<input type="password" class="kfr-input" id="kfr-sms-key" name="sms_api_key"
										value="<?php echo esc_attr( (string) $kfr_notify['providers']['sms']['api_key'] ); ?>"
										autocomplete="off">
								</div>
								<div class="kfr-field">
									<label class="kfr-field__label" for="kfr-sms-sender"><?php esc_html_e( 'Gönderici başlığı', 'kuafor-randevu' ); ?></label>
									<input type="text" class="kfr-input" id="kfr-sms-sender" name="sms_sender"
										value="<?php echo esc_attr( (string) $kfr_notify['providers']['sms']['sender'] ); ?>">
								</div>
							</div>
						<?php elseif ( 'whatsapp' === $kfr_id ) : ?>
							<div class="kfr-grid-2">
								<div class="kfr-field">
									<label class="kfr-field__label" for="kfr-wa-driver"><?php esc_html_e( 'Sağlayıcı', 'kuafor-randevu' ); ?></label>
									<input type="text" class="kfr-input" id="kfr-wa-driver" name="whatsapp_driver"
										value="<?php echo esc_attr( (string) $kfr_notify['providers']['whatsapp']['driver'] ); ?>"
										placeholder="<?php esc_attr_e( 'Örn: meta-cloud-api', 'kuafor-randevu' ); ?>">
								</div>
								<div class="kfr-field">
									<label class="kfr-field__label" for="kfr-wa-key"><?php esc_html_e( 'API anahtarı', 'kuafor-randevu' ); ?></label>
									<input type="password" class="kfr-input" id="kfr-wa-key" name="whatsapp_api_key"
										value="<?php echo esc_attr( (string) $kfr_notify['providers']['whatsapp']['api_key'] ); ?>"
										autocomplete="off">
								</div>
								<div class="kfr-field">
									<label class="kfr-field__label" for="kfr-wa-phone"><?php esc_html_e( 'Telefon numarası kimliği', 'kuafor-randevu' ); ?></label>
									<input type="text" class="kfr-input" id="kfr-wa-phone" name="whatsapp_phone_id"
										value="<?php echo esc_attr( (string) $kfr_notify['providers']['whatsapp']['phone_id'] ); ?>">
								</div>
							</div>
						<?php endif; ?>
					</fieldset>
				<?php endforeach; ?>

				<div class="kfr-inline-alert kfr-inline-alert--warning">
					<strong><?php esc_html_e( 'Ödeme sistemi bulunmamaktadır.', 'kuafor-randevu' ); ?></strong>
					<?php esc_html_e( 'Bu eklenti kapora almaz, kart bilgisi istemez ve WooCommerce gerektirmez.', 'kuafor-randevu' ); ?>
				</div>
			</div>

			<div class="kfr-card__head" style="border-top:1px solid var(--kfr-border);border-bottom:none;justify-content:flex-end">
				<button type="button" class="kfr-btn kfr-btn--primary" data-kfr-settings-save="notify">
					<?php esc_html_e( 'Bildirim Ayarlarını Kaydet', 'kuafor-randevu' ); ?>
				</button>
			</div>
		</form>

	<?php else : ?>
		<!-- ============================ GELİŞMİŞ ============================ -->
		<div class="kfr-card">
			<div class="kfr-card__body">
				<h2 class="kfr-card__title kfr-mb"><?php esc_html_e( 'Sistem Durumu', 'kuafor-randevu' ); ?></h2>

				<div class="kfr-table-wrap">
					<table class="kfr-table">
						<tbody>
							<tr>
								<td class="kfr-muted"><?php esc_html_e( 'Eklenti sürümü', 'kuafor-randevu' ); ?></td>
								<td class="kfr-strong"><?php echo esc_html( KFR_VERSION ); ?></td>
							</tr>
							<tr>
								<td class="kfr-muted"><?php esc_html_e( 'Veritabanı sürümü', 'kuafor-randevu' ); ?></td>
								<td class="kfr-strong"><?php echo esc_html( (string) get_option( 'kfr_db_version', '—' ) ); ?></td>
							</tr>
							<tr>
								<td class="kfr-muted"><?php esc_html_e( 'PHP sürümü', 'kuafor-randevu' ); ?></td>
								<td class="kfr-strong"><?php echo esc_html( PHP_VERSION ); ?></td>
							</tr>
							<tr>
								<td class="kfr-muted"><?php esc_html_e( 'Saat dilimi', 'kuafor-randevu' ); ?></td>
								<td class="kfr-strong"><?php echo esc_html( wp_timezone_string() ); ?></td>
							</tr>
							<tr>
								<td class="kfr-muted"><?php esc_html_e( 'Elementor', 'kuafor-randevu' ); ?></td>
								<td class="kfr-strong">
									<?php
									echo did_action( 'elementor/loaded' )
										? esc_html__( 'Aktif', 'kuafor-randevu' )
										: esc_html__( 'Kurulu değil (eklenti bağımsız çalışır)', 'kuafor-randevu' );
									?>
								</td>
							</tr>
							<tr>
								<td class="kfr-muted"><?php esc_html_e( 'Günlük bakım görevi', 'kuafor-randevu' ); ?></td>
								<td class="kfr-strong">
									<?php
									$kfr_next = wp_next_scheduled( \KuaforRandevu\Core\Cron::DAILY_HOOK );

									echo $kfr_next
										? esc_html( wp_date( 'd.m.Y H:i', $kfr_next ) )
										: esc_html__( 'Planlanmamış', 'kuafor-randevu' );
									?>
								</td>
							</tr>
						</tbody>
					</table>
				</div>

				<h2 class="kfr-card__title kfr-mt kfr-mb"><?php esc_html_e( 'Kısa Kod Kullanımı', 'kuafor-randevu' ); ?></h2>

				<div class="kfr-table-wrap">
					<table class="kfr-table">
						<thead>
							<tr>
								<th><?php esc_html_e( 'Kısa kod', 'kuafor-randevu' ); ?></th>
								<th><?php esc_html_e( 'Açıklama', 'kuafor-randevu' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<tr>
								<td><span class="kfr-code">[kuafor_randevu]</span></td>
								<td><?php esc_html_e( 'Tam randevu sihirbazı (7 adım).', 'kuafor-randevu' ); ?></td>
							</tr>
							<tr>
								<td><span class="kfr-code">[kuafor_randevu category="3"]</span></td>
								<td><?php esc_html_e( 'Belirli kategoriyle başlar, kategori adımı atlanır.', 'kuafor-randevu' ); ?></td>
							</tr>
							<tr>
								<td><span class="kfr-code">[kuafor_randevu service="12"]</span></td>
								<td><?php esc_html_e( 'Tek hizmete özel form; kategori ve hizmet adımları atlanır.', 'kuafor-randevu' ); ?></td>
							</tr>
							<tr>
								<td><span class="kfr-code">[kuafor_randevu hide_prices="yes"]</span></td>
								<td><?php esc_html_e( 'Fiyatları gizler.', 'kuafor-randevu' ); ?></td>
							</tr>
							<tr>
								<td><span class="kfr-code">[kuafor_randevu theme="dark" accent="#7c3aed"]</span></td>
								<td><?php esc_html_e( 'Koyu tema ve özel vurgu rengi.', 'kuafor-randevu' ); ?></td>
							</tr>
						</tbody>
					</table>
				</div>

				<h2 class="kfr-card__title kfr-mt kfr-mb"><?php esc_html_e( 'Şablon Özelleştirme', 'kuafor-randevu' ); ?></h2>
				<p class="kfr-field__help">
					<?php esc_html_e( 'Randevu formunun görünümünü değiştirmek için şablonu temanıza kopyalayabilirsiniz:', 'kuafor-randevu' ); ?>
					<br>
					<span class="kfr-code">temaniz/kuafor-randevu/frontend/wizard.php</span>
					<br>
					<?php esc_html_e( 'Eklenti güncellemelerinde bu dosya korunur.', 'kuafor-randevu' ); ?>
				</p>
			</div>
		</div>
	<?php endif; ?>
</div>
