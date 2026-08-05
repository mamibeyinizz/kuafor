<?php
/**
 * Müşteri yönetimi ekranı.
 *
 * @package KuaforRandevu
 *
 * @var array<string, mixed>  $result         Sayfalanmış müşteri listesi.
 * @var string                $search         Arama terimi.
 * @var array<string, string> $note_types     Not tipleri.
 * @var bool                  $can_view_notes Gizli not yetkisi.
 * @var int                   $total          Toplam müşteri.
 */

use KuaforRandevu\Support\Formatter;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wrap kfr-app">

	<div class="kfr-page-head">
		<div>
			<h1 class="kfr-page-head__title"><?php esc_html_e( 'Müşteriler', 'kuafor-randevu' ); ?></h1>
			<p class="kfr-page-head__subtitle">
				<?php
				printf(
					/* translators: %d: müşteri sayısı */
					esc_html__( 'Kayıtlı %d müşteri', 'kuafor-randevu' ),
					(int) $total
				);
				?>
			</p>
		</div>
	</div>

	<?php if ( ! $can_view_notes ) : ?>
		<div class="kfr-inline-alert kfr-inline-alert--info">
			<?php esc_html_e( 'Gizli müşteri notlarını görüntüleme yetkiniz bulunmuyor. Notlar yalnızca yetkili yöneticilere gösterilir.', 'kuafor-randevu' ); ?>
		</div>
	<?php endif; ?>

	<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="kfr-filters">
		<input type="hidden" name="page" value="kfr-customers">

		<div class="kfr-filter kfr-filter--grow">
			<label class="kfr-filter__label" for="kfr-c-search"><?php esc_html_e( 'Müşteri ara', 'kuafor-randevu' ); ?></label>
			<input type="search" class="kfr-input kfr-full" id="kfr-c-search" name="s"
				value="<?php echo esc_attr( $search ); ?>"
				placeholder="<?php esc_attr_e( 'Ad, soyad, telefon veya e-posta', 'kuafor-randevu' ); ?>">
		</div>

		<button type="submit" class="kfr-btn kfr-btn--primary"><?php esc_html_e( 'Ara', 'kuafor-randevu' ); ?></button>

		<?php if ( '' !== $search ) : ?>
			<a class="kfr-btn" href="<?php echo esc_url( admin_url( 'admin.php?page=kfr-customers' ) ); ?>">
				<?php esc_html_e( 'Temizle', 'kuafor-randevu' ); ?>
			</a>
		<?php endif; ?>
	</form>

	<div class="kfr-card">
		<div class="kfr-table-wrap">
			<table class="kfr-table">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Müşteri', 'kuafor-randevu' ); ?></th>
						<th><?php esc_html_e( 'İletişim', 'kuafor-randevu' ); ?></th>
						<th><?php esc_html_e( 'Randevu', 'kuafor-randevu' ); ?></th>
						<th><?php esc_html_e( 'Son Randevu', 'kuafor-randevu' ); ?></th>
						<th><?php esc_html_e( 'Harcama', 'kuafor-randevu' ); ?></th>
						<th class="kfr-text-right"><?php esc_html_e( 'İşlem', 'kuafor-randevu' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php if ( empty( $result['items'] ) ) : ?>
						<tr>
							<td colspan="6" class="kfr-table__empty">
								<div class="kfr-empty-state__icon">👥</div>
								<?php esc_html_e( 'Henüz müşteri kaydı bulunmuyor.', 'kuafor-randevu' ); ?>
							</td>
						</tr>
					<?php endif; ?>

					<?php foreach ( $result['items'] as $kfr_customer ) : ?>
						<?php
						$kfr_id   = (int) $kfr_customer['id'];
						$kfr_name = trim( (string) $kfr_customer['first_name'] . ' ' . (string) $kfr_customer['last_name'] );
						?>
						<tr>
							<td>
								<div class="kfr-person">
									<span class="kfr-avatar">
										<?php
										echo esc_html(
											Formatter::initials(
												(string) $kfr_customer['first_name'],
												(string) $kfr_customer['last_name']
											)
										);
										?>
									</span>
									<span>
										<span class="kfr-person__name"><?php echo esc_html( $kfr_name ); ?></span>
										<?php if ( ! empty( $kfr_customer['is_blocked'] ) ) : ?>
											<br><span class="kfr-badge kfr-badge--cancelled"><?php esc_html_e( 'Kara liste', 'kuafor-randevu' ); ?></span>
										<?php endif; ?>
									</span>
								</div>
							</td>

							<td>
								<?php echo esc_html( Formatter::phone( (string) $kfr_customer['phone'] ) ); ?>
								<?php if ( ! empty( $kfr_customer['email'] ) ) : ?>
									<br><span class="kfr-muted"><?php echo esc_html( (string) $kfr_customer['email'] ); ?></span>
								<?php endif; ?>
							</td>

							<td>
								<span class="kfr-strong"><?php echo esc_html( (string) $kfr_customer['total_appointments'] ); ?></span>
								<span class="kfr-muted">
									(<?php echo esc_html( (string) $kfr_customer['completed_appointments'] ); ?>
									<?php esc_html_e( 'tamamlanan', 'kuafor-randevu' ); ?>)
								</span>
								<?php if ( (int) $kfr_customer['no_show_count'] > 0 ) : ?>
									<br><span class="kfr-badge kfr-badge--no_show">
										<?php
										printf(
											/* translators: %d: gelmeme sayısı */
											esc_html__( '%d kez gelmedi', 'kuafor-randevu' ),
											(int) $kfr_customer['no_show_count']
										);
										?>
									</span>
								<?php endif; ?>
							</td>

							<td class="kfr-nowrap">
								<?php if ( ! empty( $kfr_customer['last_appointment_at'] ) ) : ?>
									<?php echo esc_html( Formatter::date( substr( (string) $kfr_customer['last_appointment_at'], 0, 10 ), false ) ); ?>
								<?php else : ?>
									<span class="kfr-muted">—</span>
								<?php endif; ?>
							</td>

							<td class="kfr-strong kfr-nowrap">
								<?php echo esc_html( Formatter::price( (float) $kfr_customer['total_spent'] ) ); ?>
							</td>

							<td class="kfr-text-right">
								<button type="button" class="kfr-btn kfr-btn--sm"
									data-kfr-customer="<?php echo esc_attr( (string) $kfr_id ); ?>">
									<?php esc_html_e( 'Detay', 'kuafor-randevu' ); ?>
								</button>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>

		<?php if ( $result['pages'] > 1 ) : ?>
			<div class="kfr-pagination">
				<?php for ( $kfr_page = 1; $kfr_page <= $result['pages']; $kfr_page++ ) : ?>
					<?php
					$kfr_url = add_query_arg(
						array(
							'page'  => 'kfr-customers',
							's'     => $search,
							'paged' => $kfr_page,
						),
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
