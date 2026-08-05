<?php
/**
 * Raporlar ekranı.
 *
 * @package KuaforRandevu
 *
 * @var string                            $from      Başlangıç tarihi.
 * @var string                            $to        Bitiş tarihi.
 * @var array<string, mixed>              $report    Rapor verisi.
 * @var array<int, array<string, mixed>>  $trend     Günlük eğilim.
 * @var array<int, string>                $day_names Gün adları.
 */

use KuaforRandevu\Support\Formatter;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$kfr_totals = $report['totals'];
$kfr_max_trend = 1;

foreach ( $trend as $kfr_day ) {
	$kfr_max_trend = max( $kfr_max_trend, (int) $kfr_day['total'] );
}

$kfr_peak_max = 1;

foreach ( $report['peak']['hours'] as $kfr_value ) {
	$kfr_peak_max = max( $kfr_peak_max, (int) $kfr_value );
}
?>
<div class="wrap kfr-app">

	<div class="kfr-page-head">
		<div>
			<h1 class="kfr-page-head__title"><?php esc_html_e( 'Raporlar', 'kuafor-randevu' ); ?></h1>
			<p class="kfr-page-head__subtitle">
				<?php echo esc_html( Formatter::date( $from, false ) . ' – ' . Formatter::date( $to, false ) ); ?>
			</p>
		</div>
		<div class="kfr-page-head__actions">
			<a class="kfr-btn" href="<?php echo esc_url( \KuaforRandevu\Admin\Exporter::url( $from, $to ) ); ?>">
				⭳ <?php esc_html_e( 'CSV İndir', 'kuafor-randevu' ); ?>
			</a>
		</div>
	</div>

	<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="kfr-filters">
		<input type="hidden" name="page" value="kfr-reports">

		<div class="kfr-filter">
			<label class="kfr-filter__label" for="kfr-r-from"><?php esc_html_e( 'Başlangıç', 'kuafor-randevu' ); ?></label>
			<input type="date" class="kfr-input" id="kfr-r-from" name="from" value="<?php echo esc_attr( $from ); ?>">
		</div>

		<div class="kfr-filter">
			<label class="kfr-filter__label" for="kfr-r-to"><?php esc_html_e( 'Bitiş', 'kuafor-randevu' ); ?></label>
			<input type="date" class="kfr-input" id="kfr-r-to" name="to" value="<?php echo esc_attr( $to ); ?>">
		</div>

		<button type="submit" class="kfr-btn kfr-btn--primary"><?php esc_html_e( 'Raporla', 'kuafor-randevu' ); ?></button>
	</form>

	<!-- Özet metrikler -->
	<div class="kfr-stats">
		<div class="kfr-stat kfr-stat--today">
			<span class="kfr-stat__label"><?php esc_html_e( 'Toplam Randevu', 'kuafor-randevu' ); ?></span>
			<div class="kfr-stat__value"><?php echo esc_html( (string) $kfr_totals['appointments'] ); ?></div>
		</div>

		<div class="kfr-stat kfr-stat--revenue">
			<span class="kfr-stat__label"><?php esc_html_e( 'Toplam Ciro', 'kuafor-randevu' ); ?></span>
			<div class="kfr-stat__value" style="font-size:24px">
				<?php echo esc_html( Formatter::price( (float) $kfr_totals['revenue'] ) ); ?>
			</div>
			<div class="kfr-stat__meta"><?php esc_html_e( 'Tamamlanan randevular', 'kuafor-randevu' ); ?></div>
		</div>

		<div class="kfr-stat kfr-stat--occupancy">
			<span class="kfr-stat__label"><?php esc_html_e( 'Tamamlanma Oranı', 'kuafor-randevu' ); ?></span>
			<div class="kfr-stat__value"><?php echo esc_html( (string) $kfr_totals['completion_rate'] ); ?><span style="font-size:18px">%</span></div>
			<div class="kfr-meter">
				<div class="kfr-meter__fill" style="width:<?php echo esc_attr( (string) min( 100, (float) $kfr_totals['completion_rate'] ) ); ?>%"></div>
			</div>
		</div>

		<div class="kfr-stat kfr-stat--pending">
			<span class="kfr-stat__label"><?php esc_html_e( 'Gelmeme Oranı', 'kuafor-randevu' ); ?></span>
			<div class="kfr-stat__value"><?php echo esc_html( (string) $kfr_totals['no_show_rate'] ); ?><span style="font-size:18px">%</span></div>
			<div class="kfr-stat__meta">
				<?php
				printf(
					/* translators: %d: gelmeme sayısı */
					esc_html__( '%d randevu', 'kuafor-randevu' ),
					(int) $kfr_totals['no_show']
				);
				?>
			</div>
		</div>

		<div class="kfr-stat kfr-stat--upcoming">
			<span class="kfr-stat__label"><?php esc_html_e( 'İptal Oranı', 'kuafor-randevu' ); ?></span>
			<div class="kfr-stat__value"><?php echo esc_html( (string) $kfr_totals['cancel_rate'] ); ?><span style="font-size:18px">%</span></div>
			<div class="kfr-stat__meta">
				<?php
				printf(
					/* translators: %d: iptal sayısı */
					esc_html__( '%d randevu', 'kuafor-randevu' ),
					(int) $kfr_totals['cancelled']
				);
				?>
			</div>
		</div>

		<div class="kfr-stat kfr-stat--customers">
			<span class="kfr-stat__label"><?php esc_html_e( 'Yeni Müşteri', 'kuafor-randevu' ); ?></span>
			<div class="kfr-stat__value"><?php echo esc_html( (string) $report['customers']['new'] ); ?></div>
			<div class="kfr-stat__meta">
				<?php
				printf(
					/* translators: %d: tekrar eden müşteri sayısı */
					esc_html__( '%d tekrar eden', 'kuafor-randevu' ),
					(int) $report['customers']['returning']
				);
				?>
			</div>
		</div>
	</div>

	<div class="kfr-columns kfr-columns--2">
		<div>
			<!-- Günlük eğilim -->
			<div class="kfr-card kfr-mb">
				<div class="kfr-card__head">
					<h2 class="kfr-card__title"><?php esc_html_e( 'Randevu Eğilimi (Son 30 Gün)', 'kuafor-randevu' ); ?></h2>
				</div>
				<div class="kfr-card__body">
					<div class="kfr-chart" style="height:170px">
						<?php foreach ( $trend as $kfr_index => $kfr_day ) : ?>
							<?php $kfr_height = max( 3, (int) round( ( (int) $kfr_day['total'] / $kfr_max_trend ) * 140 ) ); ?>
							<div class="kfr-chart__col" title="<?php echo esc_attr( $kfr_day['date'] . ': ' . $kfr_day['total'] ); ?>">
								<div class="kfr-chart__bar" style="height:<?php echo esc_attr( (string) $kfr_height ); ?>px"></div>
								<?php if ( 0 === $kfr_index % 5 ) : ?>
									<span class="kfr-chart__label"><?php echo esc_html( (string) $kfr_day['day'] ); ?></span>
								<?php endif; ?>
							</div>
						<?php endforeach; ?>
					</div>
				</div>
			</div>

			<!-- Personel performansı -->
			<div class="kfr-card kfr-mb">
				<div class="kfr-card__head">
					<h2 class="kfr-card__title"><?php esc_html_e( 'Personel Performansı', 'kuafor-randevu' ); ?></h2>
				</div>
				<div class="kfr-table-wrap">
					<table class="kfr-table">
						<thead>
							<tr>
								<th><?php esc_html_e( 'Personel', 'kuafor-randevu' ); ?></th>
								<th><?php esc_html_e( 'Randevu', 'kuafor-randevu' ); ?></th>
								<th><?php esc_html_e( 'Tamamlanan', 'kuafor-randevu' ); ?></th>
								<th><?php esc_html_e( 'Gelmedi', 'kuafor-randevu' ); ?></th>
								<th><?php esc_html_e( 'Çalışma', 'kuafor-randevu' ); ?></th>
								<th><?php esc_html_e( 'Ciro', 'kuafor-randevu' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php if ( empty( $report['staff'] ) ) : ?>
								<tr><td colspan="6" class="kfr-table__empty"><?php esc_html_e( 'Veri bulunmuyor.', 'kuafor-randevu' ); ?></td></tr>
							<?php endif; ?>

							<?php foreach ( $report['staff'] as $kfr_member ) : ?>
								<tr>
									<td>
										<div class="kfr-person">
											<span class="kfr-dot" style="background:<?php echo esc_attr( (string) ( $kfr_member['color'] ?? '#7c3aed' ) ); ?>"></span>
											<span class="kfr-strong"><?php echo esc_html( (string) $kfr_member['staff_name'] ); ?></span>
										</div>
									</td>
									<td><?php echo esc_html( (string) $kfr_member['total'] ); ?></td>
									<td><?php echo esc_html( (string) $kfr_member['completed'] ); ?></td>
									<td><?php echo esc_html( (string) $kfr_member['no_show'] ); ?></td>
									<td class="kfr-nowrap"><?php echo esc_html( Formatter::duration( (int) $kfr_member['minutes'] ) ); ?></td>
									<td class="kfr-strong kfr-nowrap"><?php echo esc_html( Formatter::price( (float) $kfr_member['revenue'] ) ); ?></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			</div>

			<!-- Yoğun saatler -->
			<div class="kfr-card">
				<div class="kfr-card__head">
					<h2 class="kfr-card__title"><?php esc_html_e( 'Yoğun Saatler', 'kuafor-randevu' ); ?></h2>
				</div>
				<div class="kfr-card__body">
					<div class="kfr-chart" style="height:130px">
						<?php for ( $kfr_hour = 8; $kfr_hour <= 21; $kfr_hour++ ) : ?>
							<?php
							$kfr_value  = (int) ( $report['peak']['hours'][ $kfr_hour ] ?? 0 );
							$kfr_height = max( 3, (int) round( ( $kfr_value / $kfr_peak_max ) * 100 ) );
							?>
							<div class="kfr-chart__col" title="<?php echo esc_attr( $kfr_hour . ':00 — ' . $kfr_value ); ?>">
								<div class="kfr-chart__bar" style="height:<?php echo esc_attr( (string) $kfr_height ); ?>px"></div>
								<span class="kfr-chart__label"><?php echo esc_html( (string) $kfr_hour ); ?></span>
							</div>
						<?php endfor; ?>
					</div>
				</div>
			</div>
		</div>

		<div>
			<!-- Durum dağılımı -->
			<div class="kfr-card kfr-mb">
				<div class="kfr-card__head">
					<h2 class="kfr-card__title"><?php esc_html_e( 'Durum Dağılımı', 'kuafor-randevu' ); ?></h2>
				</div>
				<div class="kfr-card__body">
					<div class="kfr-bars">
						<?php $kfr_status_total = max( 1, (int) $kfr_totals['appointments'] ); ?>
						<?php foreach ( Formatter::status_labels() as $kfr_key => $kfr_label ) : ?>
							<?php $kfr_count = (int) ( $report['statuses'][ $kfr_key ] ?? 0 ); ?>
							<div>
								<div class="kfr-bar__head">
									<span><?php echo esc_html( $kfr_label ); ?></span>
									<span class="kfr-muted">
										<?php echo esc_html( (string) $kfr_count ); ?>
										(<?php echo esc_html( (string) round( ( $kfr_count / $kfr_status_total ) * 100 ) ); ?>%)
									</span>
								</div>
								<div class="kfr-bar__track">
									<div class="kfr-bar__fill" style="width:<?php echo esc_attr( (string) round( ( $kfr_count / $kfr_status_total ) * 100 ) ); ?>%"></div>
								</div>
							</div>
						<?php endforeach; ?>
					</div>
				</div>
			</div>

			<!-- En çok tercih edilen hizmetler -->
			<div class="kfr-card kfr-mb">
				<div class="kfr-card__head">
					<h2 class="kfr-card__title"><?php esc_html_e( 'En Çok Tercih Edilenler', 'kuafor-randevu' ); ?></h2>
				</div>
				<div class="kfr-card__body">
					<?php if ( empty( $report['services'] ) ) : ?>
						<div class="kfr-empty-state"><?php esc_html_e( 'Veri bulunmuyor.', 'kuafor-randevu' ); ?></div>
					<?php else : ?>
						<?php $kfr_top = max( 1, (int) $report['services'][0]['total'] ); ?>
						<div class="kfr-bars">
							<?php foreach ( $report['services'] as $kfr_service ) : ?>
								<div>
									<div class="kfr-bar__head">
										<span class="kfr-strong"><?php echo esc_html( (string) $kfr_service['service_name'] ); ?></span>
										<span class="kfr-muted">
											<?php echo esc_html( (string) $kfr_service['total'] ); ?> ·
											<?php echo esc_html( Formatter::price( (float) $kfr_service['revenue'] ) ); ?>
										</span>
									</div>
									<div class="kfr-bar__track">
										<div class="kfr-bar__fill" style="width:<?php echo esc_attr( (string) round( ( (int) $kfr_service['total'] / $kfr_top ) * 100 ) ); ?>%"></div>
									</div>
								</div>
							<?php endforeach; ?>
						</div>
					<?php endif; ?>
				</div>
			</div>

			<!-- Haftanın günleri -->
			<div class="kfr-card">
				<div class="kfr-card__head">
					<h2 class="kfr-card__title"><?php esc_html_e( 'Haftanın Günleri', 'kuafor-randevu' ); ?></h2>
				</div>
				<div class="kfr-card__body">
					<?php
					$kfr_day_max = 1;

					foreach ( $report['peak']['days'] as $kfr_value ) {
						$kfr_day_max = max( $kfr_day_max, (int) $kfr_value );
					}
					?>
					<div class="kfr-bars">
						<?php foreach ( $day_names as $kfr_day_index => $kfr_day_label ) : ?>
							<?php $kfr_count = (int) ( $report['peak']['days'][ $kfr_day_index ] ?? 0 ); ?>
							<div>
								<div class="kfr-bar__head">
									<span><?php echo esc_html( $kfr_day_label ); ?></span>
									<span class="kfr-muted"><?php echo esc_html( (string) $kfr_count ); ?></span>
								</div>
								<div class="kfr-bar__track">
									<div class="kfr-bar__fill" style="width:<?php echo esc_attr( (string) round( ( $kfr_count / $kfr_day_max ) * 100 ) ); ?>%"></div>
								</div>
							</div>
						<?php endforeach; ?>
					</div>
				</div>
			</div>
		</div>
	</div>
</div>
