<?php
/**
 * Frontend Gallery Thumbnails Template.
 *
 * Included by templates/gallery.php and Elementor_Widget with $items available in scope.
 * Supports configurable visible thumbnail counts and automatic prev/next navigation arrows
 * when total media items exceed the visible thumbnail count.
 *
 * @package AVGV
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( empty( $items ) || ! is_array( $items ) ) {
	return;
}

$thumb_visible_desktop = isset( $visible_desktop ) ? max( 1, absint( $visible_desktop ) ) : 4;
$thumb_arrows_enabled  = isset( $enable_thumb_arrows ) ? (bool) $enable_thumb_arrows : true;
$thumb_arrow_pos       = isset( $thumb_arrow_position ) ? sanitize_key( $thumb_arrow_position ) : 'sides';
$needs_thumb_nav       = $thumb_arrows_enabled && ( count( $items ) > $thumb_visible_desktop );
?>
<div class="avgv-thumbnails-wrap avgv-thumb-arrows-<?php echo esc_attr( $thumb_arrow_pos ); ?>" <?php echo count( $items ) <= 1 ? 'hidden' : ''; ?>>
	<?php if ( $thumb_arrows_enabled ) : ?>
		<button type="button"
			class="avgv-thumb-nav avgv-thumb-prev"
			aria-label="<?php esc_attr_e( 'Previous thumbnails', 'avgv' ); ?>"
			<?php echo $needs_thumb_nav ? '' : 'hidden'; ?>
			disabled>
			<span aria-hidden="true">&#8592;</span>
		</button>
	<?php endif; ?>

	<div class="avgv-thumbnails-viewport">
		<ul class="avgv-thumbnails-list" role="tablist" aria-label="<?php esc_attr_e( 'Product media thumbnails', 'avgv' ); ?>">
			<?php foreach ( $items as $index => $item ) : ?>
				<?php
				$is_video = isset( $item['media_type'] ) && 'image' !== $item['media_type'];
				$is_first = ( 0 === (int) $index );
				$thumb_img = ! empty( $item['src'] ) ? $item['src'] : ( $item['thumb_src'] ?? '' );
				?>
				<li class="avgv-thumb-item <?php echo $is_first ? 'is-active' : ''; ?> <?php echo $is_video ? 'is-video' : ''; ?>"
					role="presentation">
					<button type="button"
						class="avgv-thumb-btn"
						role="tab"
						data-index="<?php echo esc_attr( (string) $index ); ?>"
						aria-selected="<?php echo $is_first ? 'true' : 'false'; ?>"
						aria-label="<?php echo esc_attr( $item['alt'] ?? sprintf( __( 'View media %d', 'avgv' ), $index + 1 ) ); ?>">
						<?php if ( $thumb_img ) : ?>
							<img src="<?php echo esc_url( $thumb_img ); ?>"
								alt="<?php echo esc_attr( $item['alt'] ?? '' ); ?>"
								loading="lazy"
								decoding="async" />
						<?php else : ?>
							<span class="avgv-thumb-fallback" aria-hidden="true"></span>
						<?php endif; ?>
						<?php if ( $is_video ) : ?>
							<span class="avgv-thumb-play-badge" aria-hidden="true">&#9658;</span>
						<?php endif; ?>
					</button>
				</li>
			<?php endforeach; ?>
		</ul>
	</div>

	<?php if ( $thumb_arrows_enabled ) : ?>
		<button type="button"
			class="avgv-thumb-nav avgv-thumb-next"
			aria-label="<?php esc_attr_e( 'Next thumbnails', 'avgv' ); ?>"
			<?php echo $needs_thumb_nav ? '' : 'hidden'; ?>>
			<span aria-hidden="true">&#8594;</span>
		</button>
	<?php endif; ?>
</div>
