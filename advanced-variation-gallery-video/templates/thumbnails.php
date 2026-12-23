<?php
/**
 * Frontend Gallery Thumbnails Template.
 *
 * Included by templates/gallery.php with $items available in scope.
 *
 * @package AVGV
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( empty( $items ) || ! is_array( $items ) ) {
	return;
}
?>
<div class="avgv-thumbnails-wrap" <?php echo count( $items ) <= 1 ? 'hidden' : ''; ?>>
	<ul class="avgv-thumbnails-list" role="tablist" aria-label="<?php esc_attr_e( 'Product media thumbnails', 'avgv' ); ?>">
		<?php foreach ( $items as $index => $item ) : ?>
			<?php
			$is_video = isset( $item['media_type'] ) && 'image' !== $item['media_type'];
			$is_first = ( 0 === (int) $index );
			?>
			<li class="avgv-thumb-item <?php echo $is_first ? 'is-active' : ''; ?> <?php echo $is_video ? 'is-video' : ''; ?>"
				role="presentation">
				<button type="button"
					class="avgv-thumb-btn"
					role="tab"
					data-index="<?php echo esc_attr( (string) $index ); ?>"
					aria-selected="<?php echo $is_first ? 'true' : 'false'; ?>"
					aria-label="<?php echo esc_attr( $item['alt'] ?? sprintf( __( 'View media %d', 'avgv' ), $index + 1 ) ); ?>">
					<?php if ( ! empty( $item['thumb_src'] ) ) : ?>
						<img src="<?php echo esc_url( $item['thumb_src'] ); ?>"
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
