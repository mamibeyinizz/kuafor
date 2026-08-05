<?php
/**
 * Gösterge paneli ekranı.
 *
 * @package KuaforRandevu
 *
 * @var array<string, mixed>            $stats      Metrikler.
 * @var array<int, array<string, mixed>> $trend     7 günlük eğilim.
 * @var array<int, array<string, mixed>> $recent    Son randevular.
 * @var array<int, array<string, mixed>> $today     Bugünün programı.
 * @var array<int, array<string, mixed>> $upcoming  Yaklaşan randevular.
 * @var array<int, array<string, mixed>> $popular   Popüler hizmetler.
 * @var bool                            $setup_done Kurulum tamamlandı mı?
 * @var string                          $today_date Bugünün tarihi.
 */

use KuaforRandevu\Support\Formatter;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$kfr_max_trend = 1;

foreach ( $trend as $kfr_day ) {
	$kfr_max_trend = max( $kfr_max_trend, (int) $kfr_day['total'] );
}
?>
<div class="wrap kfr-app">

	<div class="kfr-page-head">
		<div>
			<h1 class="kfr-page-head__title"><?php esc_html_e( 'Gösterge Paneli', 'kuafor-randevu' ); ?></h1>
			<p class="kfr-page-head__subtitle">
				<?php echo esc_html( Formatter::date( $today_date ) ); ?>
			</p>
		</div>
		<div class="kfr-page-head__actions">
			<div class="kfr-bell">
				<button type="button" class="kfr-btn" data-kfr-bell>
					🔔 <?php esc_html_e( 'Bildirimler', 'kuafor-randevu' ); ?>
					<?php if ( ! empty( $stats['unread_notifications'] ) ) : ?>
						<span class="kfr-bell__count" data-kfr-bell-count>
							<?php echo esc_html( (string) $stats['unread_notifications'] ); ?>
						</span>
					<?php endif; ?>
				</button>
				<div class="kfr-dropdown" data-kfr-notifications></div>
			</div>
			<a class="kfr-btn kfr-btn--primary" href="<?php echo esc_url( admin_url( 'admin.php?page=kfr-calendar' ) ); ?>">
				<?php esc_html_e( 'Takvimi Aç', 'kuafor-randevu' ); ?>
			</a>
		</div>
	</div>

	<?php if ( ! $setup_done ) : ?>
		<div class="kfr-inline-alert kfr-inline-alert--info">
			<?php esc_html_e( 'Kurulum sihirbazını henüz tamamlamadınız.', 'kuafor-randevu' ); ?>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=kfr-setup' ) ); ?>">
				<?php esc_html_e( 'Kurulumu tamamla →', 'kuafor-randevu' ); ?>
			</a>
		</div>
	<?php endif; ?>

	<!-- KPI kartları -->
	<div class="kfr-stats">
		<div class="kfr-stat kfr-stat--today">
			<span class="kfr-stat__label"><?php esc_html_e( 'Bugünkü Randevular', 'kuafor-randevu' ); ?></span>
			<div class="kfr-stat__value"><?php echo esc_html( (string) $stats['today_total'] ); ?></div>
			<div class="kfr-stat__meta">
				<?php
				printf(
					/* translators: %d: onaylı randevu sayısı */
					esc_html__( '%d onaylı', 'kuafor-randevu' ),
					(int) $stats['today_confirmed']
				);
				?>
			</div>
		</div>

		<div class="kfr-stat kfr-stat--pending">
			<span class="kfr-stat__label"><?php esc_html_e( 'Bekleyen Onaylar', 'kuafor-randevu' ); ?></span>
			<div class="kfr-stat__value"><?php echo esc_html( (string) $stats['pending'] ); ?></div>
			<div class="kfr-stat__meta">
				<?php if ( $stats['pending'] > 0 ) : ?>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=kfr-appointments&status=pending' ) ); ?>">
						<?php esc_html_e( 'Onay bekliyor →', 'kuafor-randevu' ); ?>
					</a>
				<?php else : ?>
					<?php esc_html_e( 'Bekleyen yok', 'kuafor-randevu' ); ?>
				<?php endif; ?>
			</div>
		</div>

		<div class="kfr-stat kfr-stat--upcoming">
			<span class="kfr-stat__label"><?php esc_html_e( 'Yaklaşan Randevular', 'kuafor-randevu' ); ?></span>
			<div class="kfr-stat__value"><?php echo esc_html( (string) $stats['upcoming'] ); ?></div>
			<div class="kfr-stat__meta"><?php esc_html_e( 'Önümüzdeki 7 gün', 'kuafor-randevu' ); ?></div>
		</div>

		<div class="kfr-stat kfr-stat--occupancy">
			<span class="kfr-stat__label"><?php esc_html_e( 'Günlük Doluluk', 'kuafor-randevu' ); ?></span>
			<div class="kfr-stat__value"><?php echo esc_html( (string) $stats['occupancy_rate'] ); ?><span class="kfr-stat__unit">%</span></div>
			<div class="kfr-meter">
				<div class="kfr-meter__fill" data-kfr-fill="<?php echo esc_attr( (string) min( 100, (float) $stats['occupancy_rate'] ) ); ?>"></div>
			</div>
		</div>

		<div class="kfr-stat kfr-stat--revenue">
			<span class="kfr-stat__label"><?php esc_html_e( 'Bugünkü Ciro', 'kuafor-randevu' ); ?></span>
			<div class="kfr-stat__value kfr-stat__value--compact">
				<?php echo esc_html( Formatter::price( (float) $stats['today_revenue'] ) ); ?>
			</div>
			<div class="kfr-stat__meta">
				<?php
				printf(
					/* translators: %s: aylık ciro */
					esc_html__( 'Bu ay: %s', 'kuafor-randevu' ),
					esc_html( Formatter::price( (float) $stats['month_revenue'] ) )
				);
				?>
			</div>
		</div>

		<div class="kfr-stat kfr-stat--customers">
			<span class="kfr-stat__label"><?php esc_html_e( 'Toplam Müşteri', 'kuafor-randevu' ); ?></span>
			<div class="kfr-stat__value"><?php echo esc_html( (string) $stats['total_customers'] ); ?></div>
			<div class="kfr-stat__meta">
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=kfr-customers' ) ); ?>">
					<?php esc_html_e( 'Müşterileri gör →', 'kuafor-randevu' ); ?>
				</a>
			</div>
		</div>
	</div>

	<div class="kfr-columns kfr-columns--2">
		<div>
			<!-- Son randevular -->
			<div class="kfr-card kfr-mb">
				<div class="kfr-card__head">
					<h2 class="kfr-card__title"><?php esc_html_e( 'Son Randevular', 'kuafor-randevu' ); ?></h2>
					<a class="kfr-btn kfr-btn--sm" href="<?php echo esc_url( admin_url( 'admin.php?page=kfr-appointments' ) ); ?>">
						<?php esc_html_e( 'Tümü', 'kuafor-randevu' ); ?>
					</a>
				</div>
				<div class="kfr-card__body kfr-card__body--flush">
					<div class="kfr-table-wrap">
						<table class="kfr-table">
							<thead>
								<tr>
									<th><?php esc_html_e( 'Müşteri', 'kuafor-randevu' ); ?></th>
									<th><?php esc_html_e( 'Hizmet', 'kuafor-randevu' ); ?></th>
									<th><?php esc_html_e( 'Tarih', 'kuafor-randevu' ); ?></th>
									<th><?php esc_html_e( 'Durum', 'kuafor-randevu' ); ?></th>
									<th class="kfr-text-right"><?php esc_html_e( 'İşlem', 'kuafor-randevu' ); ?></th>
								</tr>
							</thead>
							<tbody>
								<?php if ( empty( $recent ) ) : ?>
									<tr>
										<td colspan="5" class="kfr-table__empty">
											<?php esc_html_e( 'Henüz randevu bulunmuyor.', 'kuafor-randevu' ); ?>
										</td>
									</tr>
								<?php endif; ?>

								<?php foreach ( $recent as $kfr_row ) : ?>
									<?php
									$kfr_name = trim(
										(string) ( $kfr_row['customer_first_name'] ?? '' ) . ' ' .
										(string) ( $kfr_row['customer_last_name'] ?? '' )
									);
									$kfr_id     = (int) $kfr_row['id'];
									$kfr_status = (string) $kfr_row['status'];
									?>
									<tr data-kfr-row="<?php echo esc_attr( (string) $kfr_id ); ?>">
										<td>
											<div class="kfr-person">
												<span class="kfr-avatar">
													<?php
													echo esc_html(
														Formatter::initials(
															(string) ( $kfr_row['customer_first_name'] ?? '' ),
															(string) ( $kfr_row['customer_last_name'] ?? '' )
														)
													);
													?>
												</span>
												<span>
													<span class="kfr-person__name"><?php echo esc_html( $kfr_name ); ?></span><br>
													<span class="kfr-muted">
														<?php echo esc_html( Formatter::phone( (string) ( $kfr_row['customer_phone'] ?? '' ) ) ); ?>
													</span>
												</span>
											</div>
										</td>
										<td>
											<?php echo esc_html( (string) $kfr_row['service_name'] ); ?><br>
											<span class="kfr-muted"><?php echo esc_html( (string) $kfr_row['staff_name'] ); ?></span>
										</td>
										<td class="kfr-nowrap">
											<span class="kfr-strong">
												<?php echo esc_html( Formatter::date( (string) $kfr_row['appointment_date'], false ) ); ?>
											</span><br>
											<span class="kfr-muted">
												<?php echo esc_html( Formatter::time( (string) $kfr_row['start_time'] ) ); ?>
											</span>
										</td>
										<td>
											<span class="kfr-badge kfr-badge--<?php echo esc_attr( $kfr_status ); ?>" data-kfr-status>
												<?php echo esc_html( Formatter::status_label( $kfr_status ) ); ?>
											</span>
										</td>
										<td class="kfr-text-right">
											<div class="kfr-actions" data-kfr-actions>
												<?php if ( 'pending' === $kfr_status ) : ?>
													<button type="button" class="kfr-btn kfr-btn--sm kfr-btn--success"
														data-kfr-status-action="confirmed" data-id="<?php echo esc_attr( (string) $kfr_id ); ?>"
														title="<?php esc_attr_e( 'Onayla', 'kuafor-randevu' ); ?>">✓</button>
													<button type="button" class="kfr-btn kfr-btn--sm kfr-btn--danger"
														data-kfr-status-action="rejected" data-id="<?php echo esc_attr( (string) $kfr_id ); ?>"
														title="<?php esc_attr_e( 'Reddet', 'kuafor-randevu' ); ?>">✕</button>
												<?php endif; ?>
												<button type="button" class="kfr-btn kfr-btn--sm kfr-btn--icon"
													data-kfr-view="<?php echo esc_attr( (string) $kfr_id ); ?>"
													title="<?php esc_attr_e( 'Detay', 'kuafor-randevu' ); ?>">⋯</button>
											</div>
										</td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					</div>
				</div>
			</div>

			<!-- 7 günlük eğilim -->
			<div class="kfr-card">
				<div class="kfr-card__head">
					<h2 class="kfr-card__title"><?php esc_html_e( 'Son 7 Gün', 'kuafor-randevu' ); ?></h2>
				</div>
				<div class="kfr-card__body">
					<div class="kfr-chart">
						<?php foreach ( $trend as $kfr_day ) : ?>
							<?php $kfr_height = max( 4, (int) round( ( (int) $kfr_day['total'] / $kfr_max_trend ) * 130 ) ); ?>
							<div class="kfr-chart__col">
								<div class="kfr-chart__bar" data-kfr-height="<?php echo esc_attr( (string) $kfr_height ); ?>">
									<span class="kfr-chart__value"><?php echo esc_html( (string) $kfr_day['total'] ); ?></span>
								</div>
								<span class="kfr-chart__label">
									<?php echo esc_html( $kfr_day['label'] . ' ' . $kfr_day['day'] ); ?>
								</span>
							</div>
						<?php endforeach; ?>
					</div>
				</div>
			</div>
		</div>

		<div>
			<!-- Bugünün programı -->
			<div class="kfr-card kfr-mb">
				<div class="kfr-card__head">
					<h2 class="kfr-card__title"><?php esc_html_e( 'Bugünün Programı', 'kuafor-randevu' ); ?></h2>
					<span class="kfr-badge kfr-badge--soft"><?php echo esc_html( (string) count( $today ) ); ?></span>
				</div>
				<div class="kfr-card__body">
					<?php if ( empty( $today ) ) : ?>
						<div class="kfr-empty-state">
							<div class="kfr-empty-state__icon">📅</div>
							<div class="kfr-empty-state__title"><?php esc_html_e( 'Bugün randevu yok', 'kuafor-randevu' ); ?></div>
						</div>
					<?php else : ?>
						<div class="kfr-timeline">
							<?php foreach ( $today as $kfr_item ) : ?>
								<div class="kfr-timeline__item">
									<div class="kfr-timeline__time">
										<?php echo esc_html( Formatter::time( (string) $kfr_item['start_time'] ) ); ?>
									</div>
									<div class="kfr-timeline__body">
										<div class="kfr-timeline__title">
											<?php echo esc_html( (string) ( $kfr_item['customer_name'] ?? '' ) ); ?>
										</div>
										<div class="kfr-timeline__meta">
											<?php echo esc_html( (string) $kfr_item['service_name'] ); ?>
											· <?php echo esc_html( (string) ( $kfr_item['staff_full_name'] ?? '' ) ); ?>
										</div>
									</div>
									<span class="kfr-badge kfr-badge--<?php echo esc_attr( (string) $kfr_item['status'] ); ?>">
										<?php echo esc_html( Formatter::status_label( (string) $kfr_item['status'] ) ); ?>
									</span>
								</div>
							<?php endforeach; ?>
						</div>
					<?php endif; ?>
				</div>
			</div>

			<!-- Popüler hizmetler -->
			<div class="kfr-card">
				<div class="kfr-card__head">
					<h2 class="kfr-card__title"><?php esc_html_e( 'Popüler Hizmetler', 'kuafor-randevu' ); ?></h2>
					<span class="kfr-muted"><?php esc_html_e( 'Son 30 gün', 'kuafor-randevu' ); ?></span>
				</div>
				<div class="kfr-card__body">
					<?php if ( empty( $popular ) ) : ?>
						<div class="kfr-empty-state">
							<div class="kfr-empty-state__title"><?php esc_html_e( 'Veri yok', 'kuafor-randevu' ); ?></div>
						</div>
					<?php else : ?>
						<?php $kfr_top = max( 1, (int) $popular[0]['total'] ); ?>
						<div class="kfr-bars">
							<?php foreach ( $popular as $kfr_service ) : ?>
								<div>
									<div class="kfr-bar__head">
										<span class="kfr-strong"><?php echo esc_html( (string) $kfr_service['service_name'] ); ?></span>
										<span class="kfr-muted"><?php echo esc_html( (string) $kfr_service['total'] ); ?></span>
									</div>
									<div class="kfr-bar__track">
										<div class="kfr-bar__fill"
											data-kfr-fill="<?php echo esc_attr( (string) round( ( (int) $kfr_service['total'] / $kfr_top ) * 100 ) ); ?>"></div>
									</div>
								</div>
							<?php endforeach; ?>
						</div>
					<?php endif; ?>
				</div>
			</div>
		</div>
	</div>
</div>
