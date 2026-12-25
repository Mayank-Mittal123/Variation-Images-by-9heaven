<?php
/**
 * Product-Specific Attribute Gallery Manager.
 *
 * @package AVGV
 */

namespace AVGV;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Attribute_Gallery
 *
 * Adds the dedicated "Attribute Galleries" tab inside the WooCommerce Product Data
 * panel and manages product-specific attribute rules, Any <Attribute> wildcards,
 * and Any Attribute wildcard rules.
 */
class Attribute_Gallery {

	/**
	 * Product meta key for attribute gallery rules.
	 *
	 * @var string
	 */
	const META_KEY = '_avgv_attribute_galleries';

	/**
	 * Sentinel value representing "Any <Attribute>" wildcard (e.g., Any Color).
	 *
	 * @var string
	 */
	const WILDCARD_VALUE = '__any__';

	/**
	 * Sentinel attribute key representing "Any Attribute" universal wildcard.
	 *
	 * @var string
	 */
	const ANY_ATTRIBUTE_KEY = '__any_attribute__';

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
	 * Register WooCommerce product data tab and save hooks.
	 *
	 * @return void
	 */
	public function init() {
		add_filter( 'woocommerce_product_data_tabs', array( $this, 'add_product_data_tab' ), 60 );
		add_action( 'woocommerce_product_data_panels', array( $this, 'render_product_data_panel' ) );
		add_action( 'woocommerce_process_product_meta_variable', array( $this, 'save_product_attribute_galleries' ), 20 );
		add_action( 'woocommerce_process_product_meta_variable-subscription', array( $this, 'save_product_attribute_galleries' ), 20 );
	}

	/**
	 * Add the Attribute Galleries tab to WooCommerce Product Data metabox.
	 *
	 * @param array $tabs Existing tabs.
	 * @return array
	 */
	public function add_product_data_tab( $tabs ) {
		if ( ! $this->settings->is_enabled( 'enable_attribute_galleries' ) ) {
			return $tabs;
		}

		$tabs['avgv_attribute_galleries'] = array(
			'label'    => __( 'Attribute Galleries', 'avgv' ),
			'target'   => 'avgv_attribute_galleries_data',
			'class'    => array( 'show_if_variable' ),
			'priority' => 65,
		);

		return $tabs;
	}

	/**
	 * Retrieve saved attribute gallery rules for a product.
	 *
	 * @param int $product_id Parent product ID.
	 * @return array
	 */
	public function get_rules( $product_id ) {
		$product_id = absint( $product_id );
		if ( ! $product_id ) {
			return array();
		}

		$rules = null;
		if ( function_exists( 'wc_get_product' ) ) {
			$product = wc_get_product( $product_id );
			if ( $product && is_object( $product ) && method_exists( $product, 'get_meta' ) ) {
				$rules = $product->get_meta( self::META_KEY, true );
			}
		}

		if ( null === $rules ) {
			$rules = get_post_meta( $product_id, self::META_KEY, true );
		}

		if ( ! is_array( $rules ) ) {
			return array();
		}

		usort(
			$rules,
			static function ( $a, $b ) {
				$prio_cmp = (int) ( $a['priority'] ?? 10 ) <=> (int) ( $b['priority'] ?? 10 );
				if ( 0 !== $prio_cmp ) {
					return $prio_cmp;
				}
				return (int) ( $a['order'] ?? 0 ) <=> (int) ( $b['order'] ?? 0 );
			}
		);

		/**
		 * Filter attribute gallery rules for a product.
		 *
		 * @param array $rules      Attribute gallery rules.
		 * @param int   $product_id Parent product ID.
		 */
		return apply_filters( 'avgv_attribute_gallery_rules', $rules, $product_id );
	}

	/**
	 * Sanitize and save attribute gallery rules for a product.
	 *
	 * Prevents duplicate (attribute, value) rules by keeping the first valid entry.
	 *
	 * @param int   $product_id Parent product ID.
	 * @param mixed $raw_rules  Raw rules array or JSON string.
	 * @return array Sanitized rules saved.
	 */
	public function save_rules( $product_id, $raw_rules ) {
		$product_id = absint( $product_id );
		if ( ! $product_id ) {
			return array();
		}

		if ( is_string( $raw_rules ) ) {
			$trimmed = trim( $raw_rules );
			if ( '' !== $trimmed ) {
				$decoded = json_decode( $trimmed, true );
				if ( JSON_ERROR_NONE !== json_last_error() || ! is_array( $decoded ) ) {
					return $this->get_rules( $product_id );
				}
				$raw_rules = $decoded;
			} else {
				$raw_rules = array();
			}
		}

		$sanitized = $this->sanitize_rules( $raw_rules );

		if ( function_exists( 'wc_get_product' ) ) {
			$product = wc_get_product( $product_id );
			if ( $product && is_object( $product ) && method_exists( $product, 'update_meta_data' ) ) {
				if ( empty( $sanitized ) ) {
					$product->delete_meta_data( self::META_KEY );
				} else {
					$product->update_meta_data( self::META_KEY, $sanitized );
				}
				$product->save_meta_data();

				/**
				 * Fires after product attribute gallery rules are saved.
				 *
				 * @param int   $product_id Parent product ID.
				 * @param array $sanitized  Saved rules.
				 */
				do_action( 'avgv_attribute_galleries_saved', $product_id, $sanitized );
				return $sanitized;
			}
		}

		if ( empty( $sanitized ) ) {
			delete_post_meta( $product_id, self::META_KEY );
		} else {
			update_post_meta( $product_id, self::META_KEY, $sanitized );
		}

		do_action( 'avgv_attribute_galleries_saved', $product_id, $sanitized );
		return $sanitized;
	}

	/**
	 * Sanitize an array or JSON string of attribute gallery rules.
	 *
	 * @param mixed $raw_rules Raw rules input.
	 * @return array
	 */
	public function sanitize_rules( $raw_rules ) {
		if ( is_string( $raw_rules ) ) {
			$decoded   = json_decode( $raw_rules, true );
			$raw_rules = is_array( $decoded ) ? $decoded : array();
		}

		if ( ! is_array( $raw_rules ) ) {
			return array();
		}

		$sanitized = array();
		$seen_keys = array();
		$order     = 0;

		foreach ( $raw_rules as $raw_rule ) {
			if ( ! is_array( $raw_rule ) ) {
				continue;
			}

			$attribute = isset( $raw_rule['attribute'] ) ? self::normalize_attribute_key( $raw_rule['attribute'] ) : '';
			if ( '' === $attribute ) {
				continue;
			}

			if ( self::ANY_ATTRIBUTE_KEY === $attribute ) {
				$value = self::WILDCARD_VALUE;
			} else {
				$raw_value = isset( $raw_rule['value'] ) ? (string) $raw_rule['value'] : '';
				if ( self::WILDCARD_VALUE === $raw_value ) {
					$value = self::WILDCARD_VALUE;
				} else {
					$value = self::normalize_attribute_value( $raw_value );
				}
			}

			if ( '' === $value ) {
				continue;
			}

			// Prevent duplicate (attribute, value) rules.
			$unique_key = $attribute . '::' . $value;
			if ( isset( $seen_keys[ $unique_key ] ) ) {
				continue;
			}
			$seen_keys[ $unique_key ] = true;

			$media    = $this->media_manager->sanitize_media_list( $raw_rule['media'] ?? array() );
			$priority = isset( $raw_rule['priority'] ) ? max( 1, min( 999, absint( $raw_rule['priority'] ) ) ) : 10;
			$rule_id  = ! empty( $raw_rule['id'] ) ? sanitize_key( $raw_rule['id'] ) : 'rule_' . substr( md5( $unique_key ), 0, 8 );

			$sanitized[] = array(
				'id'        => $rule_id,
				'attribute' => $attribute,
				'value'     => $value,
				'priority'  => $priority,
				'order'     => $order,
				'media'     => $media,
			);
			$order++;
		}

		return $sanitized;
	}

	/**
	 * Normalize an attribute name/taxonomy key consistently across global and custom attributes.
	 *
	 * @param string $attribute Raw attribute name (e.g., "attribute_pa_color", "pa_color", "Color").
	 * @return string
	 */
	public static function normalize_attribute_key( $attribute ) {
		$attribute = trim( (string) $attribute );
		if ( self::ANY_ATTRIBUTE_KEY === $attribute ) {
			return self::ANY_ATTRIBUTE_KEY;
		}

		if ( 0 === strpos( $attribute, 'attribute_' ) ) {
			$attribute = substr( $attribute, strlen( 'attribute_' ) );
		}

		return sanitize_title( $attribute );
	}

	/**
	 * Normalize an attribute value for reliable matching across taxonomy slugs and custom text values.
	 *
	 * @param string $value Raw attribute value.
	 * @return string
	 */
	public static function normalize_attribute_value( $value ) {
		$value = trim( (string) $value );
		if ( self::WILDCARD_VALUE === $value ) {
			return self::WILDCARD_VALUE;
		}

		return sanitize_title( $value );
	}

	/**
	 * Detect all variation attributes and their values assigned to a product.
	 *
	 * Supports both global WooCommerce taxonomy attributes and custom product-level attributes.
	 *
	 * @param int|\WC_Product $product Product ID or object.
	 * @return array Structured list of attributes with label, slug, is_taxonomy, and values.
	 */
	public function get_product_attributes_catalog( $product ) {
		if ( is_numeric( $product ) && function_exists( 'wc_get_product' ) ) {
			$product = wc_get_product( absint( $product ) );
		}

		if ( ! $product || ! is_object( $product ) || ! method_exists( $product, 'get_attributes' ) ) {
			return array();
		}

		$catalog    = array();
		$attributes = $product->get_attributes();

		foreach ( $attributes as $attr_key => $attribute ) {
			if ( ! is_object( $attribute ) || ! method_exists( $attribute, 'get_variation' ) ) {
				continue;
			}

			// Include variation attributes (or all product attributes if none marked yet).
			if ( ! $attribute->get_variation() ) {
				continue;
			}

			$is_taxonomy = (bool) $attribute->is_taxonomy();
			$name        = $attribute->get_name();
			$slug        = self::normalize_attribute_key( $name );
			$label       = function_exists( 'wc_attribute_label' ) ? wc_attribute_label( $name, $product ) : $name;
			$values      = array();

			if ( $is_taxonomy ) {
				$terms = wp_get_post_terms( $product->get_id(), $name, array( 'fields' => 'all' ) );
				if ( ! is_wp_error( $terms ) && is_array( $terms ) ) {
					foreach ( $terms as $term ) {
						$values[] = array(
							'slug'  => self::normalize_attribute_value( $term->slug ),
							'label' => $term->name,
						);
					}
				}
			} else {
				$options = $attribute->get_options();
				if ( is_array( $options ) ) {
					foreach ( $options as $opt ) {
						$opt_str = trim( (string) $opt );
						if ( '' !== $opt_str ) {
							$values[] = array(
								'slug'  => self::normalize_attribute_value( $opt_str ),
								'label' => $opt_str,
							);
						}
					}
				}
			}

			$catalog[ $slug ] = array(
				'slug'           => $slug,
				'name'           => $name,
				'label'          => $label,
				'is_taxonomy'    => $is_taxonomy,
				'wildcard_label' => sprintf(
					/* translators: %s: Attribute label such as Color or Size. */
					__( 'Any %s', 'avgv' ),
					$label
				),
				'values'         => $values,
			);
		}

		return $catalog;
	}

	/**
	 * Render the Attribute Galleries panel inside WooCommerce Product Data.
	 *
	 * @return void
	 */
	public function render_product_data_panel() {
		if ( ! $this->settings->is_enabled( 'enable_attribute_galleries' ) ) {
			return;
		}

		global $post;
		$product_id = $post ? absint( $post->ID ) : 0;
		$product    = ( $product_id && function_exists( 'wc_get_product' ) ) ? wc_get_product( $product_id ) : null;
		$catalog    = $product ? $this->get_product_attributes_catalog( $product ) : array();
		$rules      = $product_id ? $this->get_rules( $product_id ) : array();

		$product_priority = $product_id ? get_post_meta( $product_id, Settings::PRODUCT_PRIORITY_META, true ) : 'inherit';
		if ( ! in_array( $product_priority, array( 'inherit', 'variation_first', 'attribute_first' ), true ) ) {
			$product_priority = 'inherit';
		}

		$product_settings = $product_id ? get_post_meta( $product_id, Settings::PRODUCT_SETTINGS_META, true ) : array();
		$product_settings = is_array( $product_settings ) ? $product_settings : array();

		$wildcards_enabled = $this->settings->is_enabled( 'enable_wildcard_galleries' );
		$video_enabled     = $this->settings->is_enabled( 'enable_video_support' );

		// Hydrate existing rules for admin thumbnail previews.
		$hydrated_rules = array();
		foreach ( $rules as $rule ) {
			$hydrated_media = array();
			foreach ( (array) ( $rule['media'] ?? array() ) as $item ) {
				$view             = $this->media_manager->hydrate_single_item( $item );
				$item['thumb']    = $view ? ( $view['thumb_src'] ?? '' ) : '';
				$item['broken']   = ! $view;
				$hydrated_media[] = $item;
			}
			$rule['media']    = $hydrated_media;
			$hydrated_rules[] = $rule;
		}
		?>
		<div id="avgv_attribute_galleries_data" class="panel woocommerce_options_panel hidden avgv-attribute-galleries-panel"
			data-product-id="<?php echo esc_attr( (string) $product_id ); ?>"
			data-attributes="<?php echo esc_attr( wp_json_encode( $catalog ) ); ?>"
			data-wildcards-enabled="<?php echo $wildcards_enabled ? '1' : '0'; ?>"
			data-video-enabled="<?php echo $video_enabled ? '1' : '0'; ?>">

			<?php wp_nonce_field( 'avgv_save_attribute_galleries_' . $product_id, 'avgv_attribute_galleries_nonce' ); ?>

			<input type="hidden"
				id="avgv_attribute_galleries_json"
				name="avgv_attribute_galleries_json"
				value="<?php echo esc_attr( wp_json_encode( $hydrated_rules ) ); ?>" />

			<div class="options_group avgv-product-overrides">
				<p class="form-field">
					<label for="avgv_gallery_priority"><?php esc_html_e( 'Gallery Priority Override', 'avgv' ); ?></label>
					<select id="avgv_gallery_priority" name="avgv_gallery_priority" class="select short">
						<option value="inherit" <?php selected( $product_priority, 'inherit' ); ?>><?php esc_html_e( 'Use Global Setting', 'avgv' ); ?></option>
						<option value="variation_first" <?php selected( $product_priority, 'variation_first' ); ?>><?php esc_html_e( 'Variation Gallery First', 'avgv' ); ?></option>
						<option value="attribute_first" <?php selected( $product_priority, 'attribute_first' ); ?>><?php esc_html_e( 'Attribute Gallery First', 'avgv' ); ?></option>
					</select>
				</p>
				<p class="form-field">
					<label for="avgv_product_display_mode"><?php esc_html_e( 'Gallery Display Mode', 'avgv' ); ?></label>
					<select id="avgv_product_display_mode" name="avgv_product_settings[display_mode]" class="select short">
						<option value="inherit" <?php selected( $product_settings['display_mode'] ?? 'inherit', 'inherit' ); ?>><?php esc_html_e( 'Use Global Setting', 'avgv' ); ?></option>
						<option value="replace" <?php selected( $product_settings['display_mode'] ?? 'inherit', 'replace' ); ?>><?php esc_html_e( 'Replace Gallery', 'avgv' ); ?></option>
						<option value="append" <?php selected( $product_settings['display_mode'] ?? 'inherit', 'append' ); ?>><?php esc_html_e( 'Append Gallery', 'avgv' ); ?></option>
					</select>
				</p>
				<p class="form-field">
					<label for="avgv_product_thumb_pos"><?php esc_html_e( 'Desktop Thumbnail Position', 'avgv' ); ?></label>
					<select id="avgv_product_thumb_pos" name="avgv_product_settings[desktop_thumbnail_position]" class="select short">
						<option value="inherit" <?php selected( $product_settings['desktop_thumbnail_position'] ?? 'inherit', 'inherit' ); ?>><?php esc_html_e( 'Use Global Setting', 'avgv' ); ?></option>
						<option value="bottom" <?php selected( $product_settings['desktop_thumbnail_position'] ?? 'inherit', 'bottom' ); ?>><?php esc_html_e( 'Bottom', 'avgv' ); ?></option>
						<option value="left" <?php selected( $product_settings['desktop_thumbnail_position'] ?? 'inherit', 'left' ); ?>><?php esc_html_e( 'Left', 'avgv' ); ?></option>
						<option value="right" <?php selected( $product_settings['desktop_thumbnail_position'] ?? 'inherit', 'right' ); ?>><?php esc_html_e( 'Right', 'avgv' ); ?></option>
					</select>
				</p>
			</div>

			<div class="options_group avgv-attr-builder-bar">
				<div class="avgv-builder-controls">
					<select id="avgv-attr-select" class="avgv-attr-select" aria-label="<?php esc_attr_e( 'Select Attribute', 'avgv' ); ?>">
						<option value=""><?php esc_html_e( 'Select Attribute...', 'avgv' ); ?></option>
						<?php foreach ( $catalog as $attr ) : ?>
							<option value="<?php echo esc_attr( $attr['slug'] ); ?>">
								<?php echo esc_html( $attr['label'] ); ?>
							</option>
						<?php endforeach; ?>
						<?php if ( $wildcards_enabled ) : ?>
							<option value="<?php echo esc_attr( self::ANY_ATTRIBUTE_KEY ); ?>">
								<?php esc_html_e( 'Any Attribute (Universal Fallback)', 'avgv' ); ?>
							</option>
						<?php endif; ?>
					</select>

					<select id="avgv-attr-value-select" class="avgv-attr-value-select" aria-label="<?php esc_attr_e( 'Select Attribute Value', 'avgv' ); ?>" disabled>
						<option value=""><?php esc_html_e( 'Select Value...', 'avgv' ); ?></option>
					</select>

					<button type="button" id="avgv-add-attr-gallery-btn" class="button button-primary">
						<?php esc_html_e( 'Add Attribute Gallery', 'avgv' ); ?>
					</button>
				</div>

				<div class="avgv-attr-warning notice-warning inline" style="display:none;"></div>

				<?php if ( empty( $catalog ) ) : ?>
					<p class="description avgv-no-attrs-hint">
						<?php esc_html_e( 'Add variation attributes under the Attributes tab and save the product to configure exact attribute galleries. You can still configure an Any Attribute gallery.', 'avgv' ); ?>
					</p>
				<?php endif; ?>
			</div>

			<div id="avgv-attr-rules-list" class="avgv-attr-rules-list">
				<!-- Rendered and managed dynamically by admin.js from #avgv_attribute_galleries_json -->
			</div>
		</div>
		<?php
	}

	/**
	 * Save product-specific attribute galleries and product-level settings overrides.
	 *
	 * @param int $product_id Parent product ID.
	 * @return void
	 */
	public function save_product_attribute_galleries( $product_id ) {
		$product_id = absint( $product_id );
		if ( ! $product_id ) {
			return;
		}

		$nonce = isset( $_POST['avgv_attribute_galleries_nonce'] )
			? sanitize_text_field( wp_unslash( $_POST['avgv_attribute_galleries_nonce'] ) )
			: '';

		if ( ! wp_verify_nonce( $nonce, 'avgv_save_attribute_galleries_' . $product_id ) ) {
			return;
		}

		if ( ! current_user_can( 'edit_post', $product_id ) ) {
			return;
		}

		if ( isset( $_POST['avgv_attribute_galleries_json'] ) && is_string( $_POST['avgv_attribute_galleries_json'] ) ) {
			$raw_json = wp_unslash( $_POST['avgv_attribute_galleries_json'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$this->save_rules( $product_id, $raw_json );
		}

		if ( isset( $_POST['avgv_gallery_priority'] ) ) {
			$priority = sanitize_key( wp_unslash( $_POST['avgv_gallery_priority'] ) );
			if ( in_array( $priority, array( 'variation_first', 'attribute_first' ), true ) ) {
				update_post_meta( $product_id, Settings::PRODUCT_PRIORITY_META, $priority );
			} else {
				delete_post_meta( $product_id, Settings::PRODUCT_PRIORITY_META );
			}
		}

		if ( isset( $_POST['avgv_product_settings'] ) && is_array( $_POST['avgv_product_settings'] ) ) {
			$raw_settings = wp_unslash( $_POST['avgv_product_settings'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$sanitized    = $this->settings->sanitize_product_settings( $raw_settings );
			update_post_meta( $product_id, Settings::PRODUCT_SETTINGS_META, $sanitized );
		}
	}
}
