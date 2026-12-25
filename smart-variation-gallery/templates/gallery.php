<?php
/**
 * Frontend Product Gallery Template.
 *
 * Overrides WooCommerce's single-product/product-image.php only for variable products
 * with configured variation or attribute galleries. Preserves WooCommerce wrapper
 * classes so themes retain their native layout and responsive widths.
 *
 * @package AVGV
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

global $product;

if ( ! $product || ! is_object( $product ) ) {
	return;
}

$plugin   = \AVGV\Plugin::instance();
$settings = $plugin->settings->get_product_effective_settings( $product->get_id() );

// Resolve initial gallery (supports default preselected attributes if configured on the product).
$default_attrs = method_exists( $product, 'get_default_attributes' ) ? (array) $product->get_default_attributes() : array();
$initial       = $plugin->gallery_resolver->resolve( $product, 0, $default_attrs );
$items         = ! empty( $initial['items'] ) ? $initial['items'] : array( $plugin->media_manager->get_placeholder_item() );

$thumb_pos_desktop = sanitize_key( $settings['desktop_thumbnail_position'] ?? 'bottom' );
$thumb_pos_mobile  = sanitize_key( $settings['mobile_thumbnail_position'] ?? 'bottom' );
$transition        = sanitize_key( $settings['transition_effect'] ?? 'fade' );
$show_arrows       = 'yes' === ( $settings['enable_arrows'] ?? 'yes' );
$show_thumbs       = 'yes' === ( $settings['enable_thumbnails'] ?? 'yes' );
$enable_lightbox   = 'yes' === ( $settings['enable_lightbox'] ?? 'yes' );
$enable_zoom       = 'yes' === ( $settings['enable_zoom'] ?? 'yes' );
$thumb_width       = absint( $settings['desktop_thumbnail_width'] ?? 80 );
$thumb_spacing     = absint( $settings['desktop_thumbnail_spacing'] ?? 10 );
$visible_desktop   = absint( $settings['desktop_visible_thumbnails'] ?? 4 );
$visible_mobile    = absint( $settings['mobile_visible_thumbnails'] ?? 4 );

$wrapper_classes = apply_filters(
	'woocommerce_single_product_image_gallery_classes',
	array(
		'woocommerce-product-gallery',
		'images',
		'avgv-gallery',
		'avgv-thumb-pos-desktop-' . $thumb_pos_desktop,
		'avgv-thumb-pos-mobile-' . $thumb_pos_mobile,
		'avgv-transition-' . $transition,
		$enable_zoom ? 'avgv-zoom-enabled' : 'avgv-zoom-disabled',
	)
);

$inline_vars = sprintf(
	'--avgv-thumb-width:%dpx;--avgv-thumb-spacing:%dpx;--avgv-visible-desktop:%d;--avgv-visible-mobile:%d;',
	$thumb_width,
	$thumb_spacing,
	$visible_desktop,
	$visible_mobile
);

$first_item = $items[0];
?>
<div class="<?php echo esc_attr( implode( ' ', array_map( 'sanitize_html_class', $wrapper_classes ) ) ); ?>"
	data-product-id="<?php echo esc_attr( (string) $product->get_id() ); ?>"
	style="<?php echo esc_attr( $inline_vars ); ?>"
	role="region"
	aria-label="<?php esc_attr_e( 'Product gallery', 'avgv' ); ?>">

	<div class="avgv-gallery-layout">
		<div class="avgv-main-stage">
			<div class="avgv-slides-viewport" tabindex="0">
				<?php if ( 'image' === $first_item['media_type'] ) : ?>
					<div class="avgv-slide is-active" data-index="0" data-media-type="image">
						<img class="avgv-main-image wp-post-image"
							src="<?php echo esc_url( $first_item['src'] ); ?>"
							<?php if ( ! empty( $first_item['srcset'] ) ) : ?>
								srcset="<?php echo esc_attr( $first_item['srcset'] ); ?>"
							<?php endif; ?>
							<?php if ( ! empty( $first_item['sizes'] ) ) : ?>
								sizes="<?php echo esc_attr( $first_item['sizes'] ); ?>"
							<?php endif; ?>
							data-full-src="<?php echo esc_url( $first_item['full_src'] ); ?>"
							alt="<?php echo esc_attr( $first_item['alt'] ); ?>"
							decoding="async" />
					</div>
				<?php else : ?>
					<div class="avgv-slide is-active avgv-slide-video" data-index="0" data-media-type="<?php echo esc_attr( $first_item['media_type'] ); ?>">
						<div class="avgv-video-facade">
							<?php if ( ! empty( $first_item['poster_url'] ) ) : ?>
								<img class="avgv-video-poster" src="<?php echo esc_url( $first_item['poster_url'] ); ?>" alt="<?php echo esc_attr( $first_item['alt'] ); ?>" />
							<?php endif; ?>
							<button type="button" class="avgv-video-play-trigger" aria-label="<?php esc_attr_e( 'Play video', 'avgv' ); ?>">
								<span class="avgv-play-icon" aria-hidden="true"></span>
							</button>
						</div>
					</div>
				<?php endif; ?>
			</div>

			<?php if ( $show_arrows ) : ?>
				<button type="button" class="avgv-nav-btn avgv-nav-prev" aria-label="<?php esc_attr_e( 'Previous media', 'avgv' ); ?>" <?php echo count( $items ) <= 1 ? 'hidden' : ''; ?>>
					<span aria-hidden="true">&#10094;</span>
				</button>
				<button type="button" class="avgv-nav-btn avgv-nav-next" aria-label="<?php esc_attr_e( 'Next media', 'avgv' ); ?>" <?php echo count( $items ) <= 1 ? 'hidden' : ''; ?>>
					<span aria-hidden="true">&#10095;</span>
				</button>
			<?php endif; ?>

			<?php if ( $enable_lightbox ) : ?>
				<button type="button" class="avgv-lightbox-trigger" aria-label="<?php esc_attr_e( 'Open fullscreen view', 'avgv' ); ?>">
					<span aria-hidden="true">&#x26F6;</span>
				</button>
			<?php endif; ?>
		</div>

		<?php
		if ( $show_thumbs ) {
			include AVGV_PLUGIN_DIR . 'templates/thumbnails.php';
		}
		?>
	</div>

	<?php if ( $enable_lightbox ) : ?>
		<div class="avgv-lightbox" hidden role="dialog" aria-modal="true" aria-label="<?php esc_attr_e( 'Product media viewer', 'avgv' ); ?>">
			<div class="avgv-lightbox-backdrop"></div>
			<div class="avgv-lightbox-dialog">
				<button type="button" class="avgv-lightbox-close" aria-label="<?php esc_attr_e( 'Close fullscreen view', 'avgv' ); ?>">&times;</button>
				<button type="button" class="avgv-lightbox-prev" aria-label="<?php esc_attr_e( 'Previous media', 'avgv' ); ?>">&#10094;</button>
				<div class="avgv-lightbox-content"></div>
				<button type="button" class="avgv-lightbox-next" aria-label="<?php esc_attr_e( 'Next media', 'avgv' ); ?>">&#10095;</button>
				<div class="avgv-lightbox-counter" aria-live="polite"></div>
			</div>
		</div>
	<?php endif; ?>
</div>
