<?php
/**
 * Randevu listesi ekranı.
 *
 * @package KuaforRandevu
 *
 * @var array<string, mixed>              $filters  Aktif filtreler.
 * @var array<string, mixed>              $result   Sayfalanmış sonuç.
 * @var array<string, int>                $counts   Durum bazlı sayımlar.
 * @var \KuaforRandevu\Models\Staff[]     $staff    Personel listesi.
 * @var \KuaforRandevu\Models\Service[]   $services Hizmet listesi.
 * @var array<string, string>             $statuses Durum etiketleri.
 */

use KuaforRandevu\Support\Formatter;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$kfr_base = admin_url( 'admin.php?page=kfr-appointments' );
$kfr_total_all = array_sum( $counts );
?>
<div class="wrap kfr-app">

	<div class="kfr-page-head">
		<div>
			<h1 class="kfr-page-head__title"><?php esc_html_e( 'Randevular', 'kuafor-randevu' ); ?></h1>
			<p class="kfr-page-head__subtitle">
				<?php
				printf(
					/* translators: %d: toplam randevu sayısı */
					esc_html__( 'Toplam %d randevu kaydı', 'kuafor-randevu' ),
					(int) $result['total']
				);
				?>
			</p>
		</div>
		<div class="kfr-page-head__actions">
			<a class="kfr-btn"
				href="<?php echo esc_url( \KuaforRandevu\Admin\Exporter::url( $filters['date_from'], $filters['date_to'] ) ); ?>">
				⭳ <?php esc_html_e( 'CSV İndir', 'kuafor-randevu' ); ?>
			</a>
			<a class="kfr-btn kfr-btn--primary" href="<?php echo esc_url( admin_url( 'admin.php?page=kfr-calendar' ) ); ?>">
				<?php esc_html_e( 'Takvimde Aç', 'kuafor-randevu' ); ?>
			</a>
		</div>
	</div>

	<!-- Durum sekmeleri -->
	<div class="kfr-tabs">
		<a class="kfr-tab<?php echo '' === $filters['status'] ? ' kfr-tab--active' : ''; ?>"
			href="<?php echo esc_url( $kfr_base ); ?>">
			<?php esc_html_e( 'Tümü', 'kuafor-randevu' ); ?>
			<span class="kfr-tab__count"><?php echo esc_html( (string) $kfr_total_all ); ?></span>
		</a>
		<?php foreach ( $statuses as $kfr_key => $kfr_label ) : ?>
			<a class="kfr-tab<?php echo $filters['status'] === $kfr_key ? ' kfr-tab--active' : ''; ?>"
				href="<?php echo esc_url( add_query_arg( 'status', $kfr_key, $kfr_base ) ); ?>">
				<?php echo esc_html( $kfr_label ); ?>
				<span class="kfr-tab__count"><?php echo esc_html( (string) ( $counts[ $kfr_key ] ?? 0 ) ); ?></span>
			</a>
		<?php endforeach; ?>
	</div>

	<!-- Filtreler -->
	<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="kfr-filters">
		<input type="hidden" name="page" value="kfr-appointments">
		<?php if ( '' !== $filters['status'] ) : ?>
			<input type="hidden" name="status" value="<?php echo esc_attr( $filters['status'] ); ?>">
		<?php endif; ?>

		<div class="kfr-filter">
			<label class="kfr-filter__label" for="kfr-f-search"><?php esc_html_e( 'Arama', 'kuafor-randevu' ); ?></label>
			<input type="search" class="kfr-input" id="kfr-f-search" name="s"
				value="<?php echo esc_attr( $filters['search'] ); ?>"
				placeholder="<?php esc_attr_e( 'Ad, telefon veya takip kodu', 'kuafor-randevu' ); ?>">
		</div>

		<div class="kfr-filter">
			<label class="kfr-filter__label" for="kfr-f-staff"><?php esc_html_e( 'Personel', 'kuafor-randevu' ); ?></label>
			<select class="kfr-select" id="kfr-f-staff" name="staff_id">
				<option value="0"><?php esc_html_e( 'Tümü', 'kuafor-randevu' ); ?></option>
				<?php foreach ( $staff as $kfr_member ) : ?>
					<option value="<?php echo esc_attr( (string) $kfr_member->id() ); ?>"
						<?php selected( $filters['staff_id'], $kfr_member->id() ); ?>>
						<?php echo esc_html( $kfr_member->full_name() ); ?>
					</option>
				<?php endforeach; ?>
			</select>
		</div>

		<div class="kfr-filter">
			<label class="kfr-filter__label" for="kfr-f-service"><?php esc_html_e( 'Hizmet', 'kuafor-randevu' ); ?></label>
			<select class="kfr-select" id="kfr-f-service" name="service_id">
				<option value="0"><?php esc_html_e( 'Tümü', 'kuafor-randevu' ); ?></option>
				<?php foreach ( $services as $kfr_service ) : ?>
					<option value="<?php echo esc_attr( (string) $kfr_service->id() ); ?>"
						<?php selected( $filters['service_id'], $kfr_service->id() ); ?>>
						<?php echo esc_html( (string) $kfr_service->get( 'name' ) ); ?>
					</option>
				<?php endforeach; ?>
			</select>
		</div>

		<div class="kfr-filter">
			<label class="kfr-filter__label" for="kfr-f-from"><?php esc_html_e( 'Başlangıç', 'kuafor-randevu' ); ?></label>
			<input type="date" class="kfr-input" id="kfr-f-from" name="date_from"
				value="<?php echo esc_attr( $filters['date_from'] ); ?>">
		</div>

		<div class="kfr-filter">
			<label class="kfr-filter__label" for="kfr-f-to"><?php esc_html_e( 'Bitiş', 'kuafor-randevu' ); ?></label>
			<input type="date" class="kfr-input" id="kfr-f-to" name="date_to"
				value="<?php echo esc_attr( $filters['date_to'] ); ?>">
		</div>

		<button type="submit" class="kfr-btn kfr-btn--primary"><?php esc_html_e( 'Filtrele', 'kuafor-randevu' ); ?></button>
		<a class="kfr-btn" href="<?php echo esc_url( $kfr_base ); ?>"><?php esc_html_e( 'Temizle', 'kuafor-randevu' ); ?></a>
	</form>

	<!-- Liste -->
	<div class="kfr-card">
		<div class="kfr-table-wrap">
			<table class="kfr-table">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Kod', 'kuafor-randevu' ); ?></th>
						<th><?php esc_html_e( 'Müşteri', 'kuafor-randevu' ); ?></th>
						<th><?php esc_html_e( 'Hizmet / Personel', 'kuafor-randevu' ); ?></th>
						<th><?php esc_html_e( 'Tarih & Saat', 'kuafor-randevu' ); ?></th>
						<th><?php esc_html_e( 'Ücret', 'kuafor-randevu' ); ?></th>
						<th><?php esc_html_e( 'Durum', 'kuafor-randevu' ); ?></th>
						<th class="kfr-text-right"><?php esc_html_e( 'İşlemler', 'kuafor-randevu' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php if ( empty( $result['items'] ) ) : ?>
						<tr>
							<td colspan="7" class="kfr-table__empty">
								<div class="kfr-empty-state__icon">🔍</div>
								<?php esc_html_e( 'Bu kriterlere uygun randevu bulunamadı.', 'kuafor-randevu' ); ?>
							</td>
						</tr>
					<?php endif; ?>

					<?php foreach ( $result['items'] as $kfr_row ) : ?>
						<?php
						$kfr_id     = (int) $kfr_row['id'];
						$kfr_status = (string) $kfr_row['status'];
						$kfr_name   = trim(
							(string) ( $kfr_row['customer_first_name'] ?? '' ) . ' ' .
							(string) ( $kfr_row['customer_last_name'] ?? '' )
						);
						?>
						<tr data-kfr-row="<?php echo esc_attr( (string) $kfr_id ); ?>">
							<td class="kfr-mono kfr-nowrap"><?php echo esc_html( (string) $kfr_row['reference_code'] ); ?></td>

							<td>
								<button type="button" class="kfr-person kfr-plain"
									data-kfr-customer="<?php echo esc_attr( (string) $kfr_row['customer_id'] ); ?>">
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
									<span class="kfr-text-left">
										<span class="kfr-person__name"><?php echo esc_html( $kfr_name ); ?></span><br>
										<span class="kfr-muted">
											<?php echo esc_html( Formatter::phone( (string) ( $kfr_row['customer_phone'] ?? '' ) ) ); ?>
										</span>
									</span>
								</button>
								<?php if ( ! empty( $kfr_row['customer_blocked'] ) ) : ?>
									<span class="kfr-badge kfr-badge--cancelled"><?php esc_html_e( 'Kara liste', 'kuafor-randevu' ); ?></span>
								<?php endif; ?>
							</td>

							<td>
								<span class="kfr-strong"><?php echo esc_html( (string) $kfr_row['service_name'] ); ?></span><br>
								<span class="kfr-muted"><?php echo esc_html( (string) $kfr_row['staff_name'] ); ?></span>
							</td>

							<td class="kfr-nowrap">
								<span class="kfr-strong">
									<?php echo esc_html( Formatter::date( (string) $kfr_row['appointment_date'], false ) ); ?>
								</span><br>
								<span class="kfr-muted">
									<?php echo esc_html( Formatter::time( (string) $kfr_row['start_time'] ) ); ?>
									– <?php echo esc_html( Formatter::time( (string) $kfr_row['end_time'] ) ); ?>
								</span>
							</td>

							<td class="kfr-nowrap kfr-strong">
								<?php echo esc_html( Formatter::price( (float) $kfr_row['price'] ) ); ?>
							</td>

							<td>
								<span class="kfr-badge kfr-badge--<?php echo esc_attr( $kfr_status ); ?>" data-kfr-status>
									<?php echo esc_html( Formatter::status_label( $kfr_status ) ); ?>
								</span>
								<?php if ( 'admin' === (string) $kfr_row['source'] ) : ?>
									<br><span class="kfr-muted"><?php esc_html_e( 'Panelden', 'kuafor-randevu' ); ?></span>
								<?php endif; ?>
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
									<?php elseif ( 'confirmed' === $kfr_status ) : ?>
										<button type="button" class="kfr-btn kfr-btn--sm"
											data-kfr-status-action="completed" data-id="<?php echo esc_attr( (string) $kfr_id ); ?>"
											title="<?php esc_attr_e( 'Tamamlandı', 'kuafor-randevu' ); ?>">✔</button>
										<button type="button" class="kfr-btn kfr-btn--sm"
											data-kfr-status-action="no_show" data-id="<?php echo esc_attr( (string) $kfr_id ); ?>"
											title="<?php esc_attr_e( 'Gelmedi', 'kuafor-randevu' ); ?>">✖</button>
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

		<?php if ( $result['pages'] > 1 ) : ?>
			<div class="kfr-pagination">
				<?php
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Salt okunur sayfalama.
				$kfr_args = $_GET;
				unset( $kfr_args['paged'] );

				for ( $kfr_page = 1; $kfr_page <= $result['pages']; $kfr_page++ ) :
					$kfr_url = add_query_arg(
						array_merge( array_map( 'sanitize_text_field', wp_unslash( $kfr_args ) ), array( 'paged' => $kfr_page ) ),
						admin_url( 'admin.php' )
					);
					?>
					<?php if ( $kfr_page === (int) $result['page'] ) : ?>
						<span class="kfr-pagination__item kfr-pagination__item--current"><?php echo esc_html( (string) $kfr_page ); ?></span>
					<?php else : ?>
						<a class="kfr-pagination__item" href="<?php echo esc_url( $kfr_url ); ?>"><?php echo esc_html( (string) $kfr_page ); ?></a>
					<?php endif; ?>
				<?php endfor; ?>
			</div>
		<?php endif; ?>
	</div>
</div>
