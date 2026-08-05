<?php
/**
 * [krs_services] hizmet vitrini.
 *
 * Tema tarafından geçersiz kılınabilir:
 *   {tema}/kuafor-randevu/frontend/services.php
 *
 * Not: Bu şablonda hiçbir inline CSS bulunmaz. Sütun sayısı, köşe
 * yarıçapı, boşluk ve gölge gibi sayısal seçenekler önceden tanımlı
 * BEM değiştirici (modifier) sınıflarıyla uygulanır.
 *
 * @package KuaforRandevu
 *
 * @var array<string, mixed>             $config      Çözümlenmiş yapılandırma.
 * @var array<int, array<string, mixed>> $items       Hizmetler.
 * @var string                           $instance_id Benzersiz örnek kimliği.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Sayısal değeri en yakın önceden tanımlı adıma yuvarlar.
 *
 * @param int   $value Değer.
 * @param int[] $steps İzin verilen adımlar.
 * @return int
 */
$krs_snap = static function ( int $value, array $steps ): int {
	$closest = $steps[0];

	foreach ( $steps as $step ) {
		if ( abs( $step - $value ) < abs( $closest - $value ) ) {
			$closest = $step;
		}
	}

	return $closest;
};

$krs_radius  = $krs_snap( (int) $config['radius'], array( 0, 4, 8, 12, 16, 20, 24, 28, 32, 40 ) );
$krs_padding = $krs_snap( (int) $config['padding'], array( 0, 8, 16, 24, 32, 40, 48, 64, 80 ) );
$krs_margin  = $krs_snap( (int) $config['margin'], array( 0, 8, 16, 24, 32, 48, 64, 80, 120 ) );

$krs_classes = array(
	// kfr-scope: tasarım belirteçlerinin ve tema izolasyonunun kökü.
	'kfr-scope',
	'kfr-scope--auto',
	'krs-services',
	'krs-services--tpl-' . $config['template_slug'],
	'krs-services--cols-' . (int) $config['columns'],
	'krs-services--mcols-' . (int) $config['columns_mobile'],
	'krs-services--radius-' . $krs_radius,
	'krs-services--pad-' . $krs_padding,
	'krs-services--gap-' . $krs_margin,
	'krs-services--shadow-' . $config['shadow'],
	'krs-services--hover-' . $config['hover'],
	'krs-services--anim-' . $config['animation'],
);

if ( ! $config['show_image'] ) {
	$krs_classes[] = 'krs-services--no-image';
}

$krs_has_header = $config['show_header']
	&& ( '' !== trim( (string) $config['title'] )
		|| '' !== trim( (string) $config['subtitle'] )
		|| '' !== trim( (string) $config['description'] ) );

$krs_button_text = '' !== trim( (string) $config['button_text'] )
	? (string) $config['button_text']
	: __( 'Randevu Al', 'kuafor-randevu' );

$krs_button_link = (string) $config['button_link'];
?>
<section id="<?php echo esc_attr( $instance_id ); ?>" class="<?php echo esc_attr( implode( ' ', $krs_classes ) ); ?>">

	<?php if ( $krs_has_header ) : ?>
		<header class="krs-services__header">
			<?php if ( '' !== trim( (string) $config['subtitle'] ) ) : ?>
				<p class="krs-services__eyebrow"><?php echo esc_html( (string) $config['subtitle'] ); ?></p>
			<?php endif; ?>

			<?php if ( '' !== trim( (string) $config['title'] ) ) : ?>
				<h2 class="krs-services__title"><?php echo esc_html( (string) $config['title'] ); ?></h2>
			<?php endif; ?>

			<?php if ( '' !== trim( (string) $config['description'] ) ) : ?>
				<p class="krs-services__intro"><?php echo esc_html( (string) $config['description'] ); ?></p>
			<?php endif; ?>
		</header>
	<?php endif; ?>

	<?php if ( empty( $items ) ) : ?>

		<p class="krs-services__empty">
			<?php esc_html_e( 'Görüntülenecek hizmet bulunamadı.', 'kuafor-randevu' ); ?>
		</p>

	<?php else : ?>

		<ul class="krs-services__grid">
			<?php foreach ( $items as $krs_index => $krs_item ) : ?>
				<?php
				$krs_card_classes = array( 'krs-card' );

				if ( ! empty( $krs_item['on_sale'] ) ) {
					$krs_card_classes[] = 'krs-card--sale';
				}

				// Kademeli giriş animasyonu için sıra sınıfı (en fazla 12).
				$krs_card_classes[] = 'krs-card--delay-' . min( 11, (int) $krs_index );
				?>
				<li class="<?php echo esc_attr( implode( ' ', $krs_card_classes ) ); ?>">

					<?php if ( $config['show_image'] ) : ?>
						<div class="krs-card__media">
							<?php if ( '' !== $krs_item['image'] ) : ?>
								<img
									class="krs-card__image"
									src="<?php echo esc_url( (string) $krs_item['image'] ); ?>"
									alt="<?php echo esc_attr( (string) $krs_item['name'] ); ?>"
									loading="lazy"
									decoding="async"
								>
							<?php else : ?>
								<span class="krs-card__placeholder" aria-hidden="true">
									<?php echo esc_html( mb_substr( (string) $krs_item['name'], 0, 1 ) ); ?>
								</span>
							<?php endif; ?>

							<?php if ( $config['show_category'] && '' !== $krs_item['category_name'] ) : ?>
								<span class="krs-card__category">
									<?php echo esc_html( (string) $krs_item['category_name'] ); ?>
								</span>
							<?php endif; ?>

							<?php if ( ! empty( $krs_item['on_sale'] ) ) : ?>
								<span class="krs-card__ribbon"><?php esc_html_e( 'İndirim', 'kuafor-randevu' ); ?></span>
							<?php endif; ?>
						</div>
					<?php endif; ?>

					<div class="krs-card__body">

						<?php if ( $config['show_category'] && ! $config['show_image'] && '' !== $krs_item['category_name'] ) : ?>
							<span class="krs-card__category krs-card__category--inline">
								<?php echo esc_html( (string) $krs_item['category_name'] ); ?>
							</span>
						<?php endif; ?>

						<h3 class="krs-card__name"><?php echo esc_html( (string) $krs_item['name'] ); ?></h3>

						<?php if ( $config['show_description'] && '' !== trim( (string) $krs_item['description'] ) ) : ?>
							<p class="krs-card__text">
								<?php echo esc_html( wp_trim_words( (string) $krs_item['description'], 22 ) ); ?>
							</p>
						<?php endif; ?>

						<?php if ( $config['show_staff'] && ! empty( $krs_item['staff'] ) ) : ?>
							<p class="krs-card__staff">
								<?php echo esc_html( implode( ', ', array_map( 'strval', $krs_item['staff'] ) ) ); ?>
							</p>
						<?php endif; ?>

						<?php if ( $config['show_duration'] || $config['show_price'] ) : ?>
							<div class="krs-card__meta">
								<?php if ( $config['show_duration'] ) : ?>
									<span class="krs-card__duration">
										<?php echo esc_html( (string) $krs_item['duration_label'] ); ?>
									</span>
								<?php endif; ?>

								<?php if ( $config['show_price'] ) : ?>
									<span class="krs-card__price">
										<?php if ( ! empty( $krs_item['on_sale'] ) ) : ?>
											<s class="krs-card__price-old">
												<?php echo esc_html( (string) $krs_item['base_price_label'] ); ?>
											</s>
										<?php endif; ?>
										<?php echo esc_html( (string) $krs_item['price_label'] ); ?>
									</span>
								<?php endif; ?>
							</div>
						<?php endif; ?>

						<?php if ( $config['show_button'] ) : ?>
							<?php if ( '' !== trim( $krs_button_link ) ) : ?>
								<a
									class="krs-card__button"
									href="<?php echo esc_url( add_query_arg( 'kfr_service', (int) $krs_item['id'], $krs_button_link ) ); ?>"
								>
									<?php echo esc_html( $krs_button_text ); ?>
								</a>
							<?php else : ?>
								<button
									type="button"
									class="krs-card__button"
									data-krs-book="<?php echo esc_attr( (string) $krs_item['id'] ); ?>"
								>
									<?php echo esc_html( $krs_button_text ); ?>
								</button>
							<?php endif; ?>
						<?php endif; ?>
					</div>
				</li>
			<?php endforeach; ?>
		</ul>

	<?php endif; ?>
</section>
