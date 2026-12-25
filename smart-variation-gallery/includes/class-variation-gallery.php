<?php
/**
 * Standard Variation Image & Video Gallery Manager.
 *
 * @package AVGV
 */

namespace AVGV;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Variation_Gallery
 *
 * Extends the native WooCommerce variation editor to store and manage
 * multiple images and videos per individual variation.
 */
class Variation_Gallery {

	/**
	 * Meta key stored on each variation post.
	 *
	 * @var string
	 */
	const META_KEY = '_avgv_variation_gallery';

	/**
	 * Media manager instance.
	 *
	 * @var Media_Manager
	 */
	private $media_manager;

	/**
	 * Settings instance.
	 *
	 * @var Settings
	 */
	private $settings;

	/**
	 * Constructor.
	 *
	 * @param Media_Manager $media_manager Media manager.
	 * @param Settings      $settings      Settings instance.
	 */
	public function __construct( Media_Manager $media_manager, Settings $settings ) {
		$this->media_manager = $media_manager;
		$this->settings      = $settings;
	}

	/**
	 * Register WooCommerce variation hooks.
	 *
	 * @return void
	 */
	public function init() {
		add_action( 'woocommerce_product_after_variable_attributes', array( $this, 'render_variation_gallery_fields' ), 10, 3 );
		add_action( 'woocommerce_save_product_variation', array( $this, 'save_variation_gallery' ), 10, 2 );
	}

	/**
	 * Retrieve stored raw gallery records for a variation.
	 *
	 * @param int $variation_id Variation ID.
	 * @return array
	 */
	public function get_gallery( $variation_id ) {
		$variation_id = absint( $variation_id );
		if ( ! $variation_id ) {
			return array();
		}

		$data = null;
		if ( function_exists( 'wc_get_product' ) ) {
			$variation = wc_get_product( $variation_id );
			if ( $variation && is_object( $variation ) && method_exists( $variation, 'get_meta' ) ) {
				$data = $variation->get_meta( self::META_KEY, true );
			}
		}

		if ( null === $data ) {
			$data = get_post_meta( $variation_id, self::META_KEY, true );
		}

		if ( ! is_array( $data ) ) {
			return array();
		}

		usort(
			$data,
			static function ( $a, $b ) {
				return (int) ( $a['sort_order'] ?? 0 ) <=> (int) ( $b['sort_order'] ?? 0 );
			}
		);

		/**
		 * Filter raw variation gallery records.
		 *
		 * @param array $data         Structured media records.
		 * @param int   $variation_id Variation ID.
		 */
		return apply_filters( 'avgv_variation_gallery_items', $data, $variation_id );
	}

	/**
	 * Persist sanitized gallery records for a variation using WooCommerce CRUD.
	 *
	 * @param int   $variation_id Variation ID.
	 * @param array $raw_items    Raw or structured media records.
	 * @return array Sanitized records saved.
	 */
	public function save_gallery_data( $variation_id, $raw_items ) {
		$variation_id = absint( $variation_id );
		if ( ! $variation_id ) {
			return array();
		}

		if ( is_string( $raw_items ) ) {
			$trimmed = trim( $raw_items );
			if ( '' !== $trimmed ) {
				$decoded = json_decode( $trimmed, true );
				if ( JSON_ERROR_NONE !== json_last_error() || ! is_array( $decoded ) ) {
					return $this->get_gallery( $variation_id );
				}
				$raw_items = $decoded;
			} else {
				$raw_items = array();
			}
		}

		$sanitized = $this->media_manager->sanitize_media_list( $raw_items );

		if ( function_exists( 'wc_get_product' ) ) {
			$variation = wc_get_product( $variation_id );
			if ( $variation && is_object( $variation ) && method_exists( $variation, 'update_meta_data' ) ) {
				if ( empty( $sanitized ) ) {
					$variation->delete_meta_data( self::META_KEY );
				} else {
					$variation->update_meta_data( self::META_KEY, $sanitized );
				}
				$variation->save_meta_data();

				/**
				 * Fires after a variation gallery is saved.
				 *
				 * @param int   $variation_id Variation ID.
				 * @param array $sanitized    Saved media records.
				 */
				do_action( 'avgv_variation_gallery_saved', $variation_id, $sanitized );
				return $sanitized;
			}
		}

		if ( empty( $sanitized ) ) {
			delete_post_meta( $variation_id, self::META_KEY );
		} else {
			update_post_meta( $variation_id, self::META_KEY, $sanitized );
		}

		do_action( 'avgv_variation_gallery_saved', $variation_id, $sanitized );
		return $sanitized;
	}

	/**
	 * Render the Advanced Variation Gallery & Video UI inside each variation panel.
	 *
	 * @param int      $loop           Variation loop index.
	 * @param array    $variation_data Variation meta data.
	 * @param \WP_Post $variation      Variation post object.
	 * @return void
	 */
	public function render_variation_gallery_fields( $loop, $variation_data, $variation ) {
		if ( ! $this->settings->is_enabled( 'enable_variation_galleries' ) ) {
			return;
		}

		$variation_id  = absint( $variation->ID );
		$parent_id     = absint( $variation->post_parent );
		$items         = $this->get_gallery( $variation_id );
		$video_enabled = $this->settings->is_enabled( 'enable_video_support' );
		$input_name    = 'avgv_variation_gallery[' . $variation_id . ']';
		?>
		<div class="form-row form-row-full avgv-variation-gallery-wrapper"
			data-variation-id="<?php echo esc_attr( (string) $variation_id ); ?>"
			data-parent-id="<?php echo esc_attr( (string) $parent_id ); ?>">
			<div class="avgv-section-header">
				<strong><?php esc_html_e( 'Advanced Variation Gallery & Video', 'avgv' ); ?></strong>
				<span class="avgv-count-badge"><?php echo esc_html( (string) count( $items ) ); ?></span>
			</div>

			<input type="hidden"
				name="avgv_variation_gallery_nonce[<?php echo esc_attr( (string) $variation_id ); ?>]"
				value="<?php echo esc_attr( wp_create_nonce( 'avgv_save_variation_' . $variation_id ) ); ?>" />

			<input type="hidden"
				class="avgv-media-json-input"
				name="<?php echo esc_attr( $input_name ); ?>"
				value="<?php echo esc_attr( wp_json_encode( $items ) ); ?>" />

			<ul class="avgv-media-list avgv-sortable-media" data-empty-text="<?php esc_attr_e( 'No media assigned to this variation yet.', 'avgv' ); ?>">
				<?php
				foreach ( $items as $index => $item ) {
					$this->render_admin_media_tile( $item, $index );
				}
				?>
			</ul>

			<div class="avgv-media-actions">
				<button type="button" class="button avgv-add-images-btn">
					<?php esc_html_e( 'Add Images', 'avgv' ); ?>
				</button>
				<?php if ( $video_enabled ) : ?>
					<button type="button" class="button avgv-add-videos-btn">
						<?php esc_html_e( 'Add Videos', 'avgv' ); ?>
					</button>
					<button type="button" class="button avgv-add-external-video-btn">
						<?php esc_html_e( 'Add External Video', 'avgv' ); ?>
					</button>
				<?php endif; ?>
				<button type="button" class="button-link button-link-delete avgv-remove-all-media-btn" <?php echo empty( $items ) ? 'style="display:none;"' : ''; ?>>
					<?php esc_html_e( 'Remove All Media', 'avgv' ); ?>
				</button>
			</div>
		</div>
		<?php
	}

	/**
	 * Render a single sortable media tile in the admin editor.
	 *
	 * @param array $item  Structured media record.
	 * @param int   $index Sort index.
	 * @return void
	 */
	public function render_admin_media_tile( array $item, $index ) {
		$hydrated  = $this->media_manager->hydrate_single_item( $item );
		$type      = $item['media_type'] ?? 'image';
		$thumb_url = $hydrated ? ( $hydrated['thumb_src'] ?? '' ) : '';
		$label     = 'image' === $type ? __( 'Image', 'avgv' ) : ( 'video' === $type ? __( 'Video', 'avgv' ) : __( 'External Video', 'avgv' ) );
		$is_broken = ! $hydrated;
		?>
		<li class="avgv-media-tile <?php echo $is_broken ? 'avgv-media-broken' : ''; ?>"
			data-index="<?php echo esc_attr( (string) $index ); ?>"
			data-media-type="<?php echo esc_attr( $type ); ?>">
			<div class="avgv-media-thumb">
				<?php if ( $thumb_url ) : ?>
					<img src="<?php echo esc_url( $thumb_url ); ?>" alt="<?php echo esc_attr( $label ); ?>" />
				<?php else : ?>
					<span class="avgv-media-placeholder dashicons <?php echo 'image' === $type ? 'dashicons-format-image' : 'dashicons-video-alt3'; ?>"></span>
				<?php endif; ?>
				<?php if ( 'image' !== $type ) : ?>
					<span class="avgv-video-badge" title="<?php echo esc_attr( $label ); ?>">&#9658;</span>
				<?php endif; ?>
				<?php if ( $is_broken ) : ?>
					<span class="avgv-broken-badge" title="<?php esc_attr_e( 'Missing attachment or invalid video', 'avgv' ); ?>">!</span>
				<?php endif; ?>
			</div>
			<div class="avgv-tile-controls">
				<?php if ( 'image' !== $type ) : ?>
					<button type="button" class="avgv-set-poster-btn" title="<?php esc_attr_e( 'Set Video Poster Thumbnail', 'avgv' ); ?>">
						<span class="dashicons dashicons-format-image"></span>
					</button>
				<?php else : ?>
					<button type="button" class="avgv-replace-media-btn" title="<?php esc_attr_e( 'Replace Image', 'avgv' ); ?>">
						<span class="dashicons dashicons-update"></span>
					</button>
				<?php endif; ?>
				<button type="button" class="avgv-remove-media-btn" title="<?php esc_attr_e( 'Remove Media', 'avgv' ); ?>">
					<span class="dashicons dashicons-no-alt"></span>
				</button>
			</div>
		</li>
		<?php
	}

	/**
	 * Handle saving variation gallery metadata with strict security checks.
	 *
	 * @param int $variation_id Variation ID.
	 * @param int $i            Loop index.
	 * @return void
	 */
	public function save_variation_gallery( $variation_id, $i ) {
		$variation_id = absint( $variation_id );
		if ( ! $variation_id ) {
			return;
		}

		// Only process if our variation field was submitted.
		if ( ! isset( $_POST['avgv_variation_gallery'][ $variation_id ] ) ) {
			return;
		}

		// Verify per-variation nonce.
		$nonce = isset( $_POST['avgv_variation_gallery_nonce'][ $variation_id ] )
			? sanitize_text_field( wp_unslash( $_POST['avgv_variation_gallery_nonce'][ $variation_id ] ) )
			: '';

		if ( ! wp_verify_nonce( $nonce, 'avgv_save_variation_' . $variation_id ) ) {
			return;
		}

		// Verify user capability and parent product ownership.
		$variation_post = get_post( $variation_id );
		if ( ! $variation_post || 'product_variation' !== $variation_post->post_type ) {
			return;
		}

		$parent_id = absint( $variation_post->post_parent );
		if ( ! $parent_id || ! current_user_can( 'edit_post', $parent_id ) ) {
			return;
		}

		// If product_id is present in POST (AJAX save_variations), verify ownership matches.
		if ( isset( $_POST['product_id'] ) && absint( $_POST['product_id'] ) !== $parent_id ) {
			return;
		}

		if ( ! is_string( $_POST['avgv_variation_gallery'][ $variation_id ] ) ) {
			return;
		}

		$raw_json = wp_unslash( $_POST['avgv_variation_gallery'][ $variation_id ] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$this->save_gallery_data( $variation_id, $raw_json );
	}
}
