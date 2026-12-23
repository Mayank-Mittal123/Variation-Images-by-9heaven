<?php
/**
 * Intelligent Gallery Priority Resolver & Fallback Engine.
 *
 * @package AVGV
 */

namespace AVGV;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Gallery_Resolver
 *
 * Resolves the active gallery for a product given a variation ID and/or
 * selected attributes, honoring priority rules, wildcards, replace/append
 * display modes, deduplication, and multi-tier fallback.
 */
class Gallery_Resolver {

	/**
	 * Variation gallery manager.
	 *
	 * @var Variation_Gallery
	 */
	private $variation_gallery;

	/**
	 * Attribute gallery manager.
	 *
	 * @var Attribute_Gallery
	 */
	private $attribute_gallery;

	/**
	 * Media manager.
	 *
	 * @var Media_Manager
	 */
	private $media_manager;

	/**
	 * Settings manager.
	 *
	 * @var Settings
	 */
	private $settings;

	/**
	 * Constructor.
	 *
	 * @param Variation_Gallery $variation_gallery Variation gallery manager.
	 * @param Attribute_Gallery $attribute_gallery Attribute gallery manager.
	 * @param Media_Manager     $media_manager     Media manager.
	 * @param Settings          $settings          Settings manager.
	 */
	public function __construct(
		Variation_Gallery $variation_gallery,
		Attribute_Gallery $attribute_gallery,
		Media_Manager $media_manager,
		Settings $settings
	) {
		$this->variation_gallery = $variation_gallery;
		$this->attribute_gallery = $attribute_gallery;
		$this->media_manager     = $media_manager;
		$this->settings          = $settings;
	}

	/**
	 * Resolve the final hydrated gallery for a product and selection state.
	 *
	 * Default priority hierarchy (variation_first):
	 * 1. Individual Variation Gallery
	 * 2. Exact Attribute Value Gallery
	 * 3. Specific Attribute Wildcard Gallery (e.g., Any Color)
	 * 4. Any Attribute Gallery
	 * 5. Native WooCommerce Variation Featured Image
	 * 6. Parent Product Featured Image and Gallery
	 * 7. WooCommerce Placeholder Image
	 *
	 * When gallery_priority = attribute_first, tiers 2-4 are checked before tier 1.
	 *
	 * @param \WC_Product $product             Parent variable product.
	 * @param int         $variation_id        Selected variation ID (0 if partial/unselected).
	 * @param array       $selected_attributes Map of attribute => selected value (empty values ignored).
	 * @return array {
	 *     @type string $source       Identifier of the winning source tier.
	 *     @type string $display_mode 'replace' or 'append'.
	 *     @type array  $items        Hydrated frontend media items.
	 *     @type array  $raw_items    Structured media records before hydration.
	 * }
	 */
	public function resolve( $product, $variation_id = 0, array $selected_attributes = array() ) {
		$product_id = ( $product && is_object( $product ) && method_exists( $product, 'get_id' ) ) ? absint( $product->get_id() ) : 0;
		$settings   = $this->settings->get_product_effective_settings( $product_id );

		$normalized_attrs = $this->normalize_selected_attributes( $selected_attributes );
		$variation_id     = absint( $variation_id );

		// If variation_id is provided but selected_attributes is empty, derive from variation.
		if ( $variation_id > 0 && empty( $normalized_attrs ) && function_exists( 'wc_get_product' ) ) {
			$variation = wc_get_product( $variation_id );
			if ( $variation && is_object( $variation ) && method_exists( $variation, 'get_attributes' ) ) {
				$normalized_attrs = $this->normalize_selected_attributes( $variation->get_attributes() );
			}
		}

		$priority_mode    = $settings['gallery_priority'] ?? 'variation_first';
		$display_mode     = $settings['display_mode'] ?? 'replace';
		$fallback_mode    = $settings['fallback_behavior'] ?? 'wc_default';
		$enable_var_gal   = 'yes' === ( $settings['enable_variation_galleries'] ?? 'yes' );
		$enable_attr_gal  = 'yes' === ( $settings['enable_attribute_galleries'] ?? 'yes' );
		$enable_wildcards = 'yes' === ( $settings['enable_wildcard_galleries'] ?? 'yes' );

		$has_selection = ( $variation_id > 0 || ! empty( $normalized_attrs ) );

		$winning_source = '';
		$winning_raw    = array();
		$winning_items  = array();

		if ( $has_selection ) {
			$tiers = ( 'attribute_first' === $priority_mode )
				? array( 'exact_attribute', 'wildcard_attribute', 'any_attribute', 'variation' )
				: array( 'variation', 'exact_attribute', 'wildcard_attribute', 'any_attribute' );

			$rules = ( $enable_attr_gal && $product_id ) ? $this->attribute_gallery->get_rules( $product_id ) : array();

			foreach ( $tiers as $tier ) {
				$candidate_raw = array();

				if ( 'variation' === $tier && $enable_var_gal && $variation_id > 0 ) {
					$candidate_raw = $this->variation_gallery->get_gallery( $variation_id );
				} elseif ( 'exact_attribute' === $tier && $enable_attr_gal && ! empty( $normalized_attrs ) ) {
					$candidate_raw = $this->match_attribute_rules( $rules, $normalized_attrs, 'exact' );
				} elseif ( 'wildcard_attribute' === $tier && $enable_attr_gal && $enable_wildcards && ! empty( $normalized_attrs ) ) {
					$candidate_raw = $this->match_attribute_rules( $rules, $normalized_attrs, 'wildcard' );
				} elseif ( 'any_attribute' === $tier && $enable_attr_gal && $enable_wildcards ) {
					$candidate_raw = $this->match_attribute_rules( $rules, $normalized_attrs, 'any_attribute' );
				}

				if ( empty( $candidate_raw ) ) {
					continue;
				}

				// Skip galleries whose attachments are all deleted/invalid.
				$hydrated = $this->media_manager->hydrate_media_list( $candidate_raw );
				if ( ! empty( $hydrated ) ) {
					$winning_source = $tier;
					$winning_raw    = $candidate_raw;
					$winning_items  = $hydrated;
					break;
				}
			}
		}

		// Apply Append Gallery mode (only when a custom gallery matched).
		if ( ! empty( $winning_items ) && 'append' === $display_mode ) {
			$parent_raw    = $this->media_manager->get_parent_product_native_media( $product );
			$merged_raw    = $this->media_manager->deduplicate_items( array_merge( $winning_raw, $parent_raw ) );
			$winning_raw   = $merged_raw;
			$winning_items = $this->media_manager->hydrate_media_list( $merged_raw );
		}

		// Tier 5: Native WooCommerce Variation Featured Image.
		if ( empty( $winning_items ) && 'wc_default' === $fallback_mode && $variation_id > 0 ) {
			$var_image_raw = $this->get_native_variation_image_media( $variation_id );
			if ( ! empty( $var_image_raw ) ) {
				$parent_raw   = $this->media_manager->get_parent_product_native_media( $product );
				$combined_raw = $this->media_manager->deduplicate_items( array_merge( $var_image_raw, $parent_raw ) );
				$hydrated     = $this->media_manager->hydrate_media_list( $combined_raw );
				if ( ! empty( $hydrated ) ) {
					$winning_source = 'native_variation_image';
					$winning_raw    = $combined_raw;
					$winning_items  = $hydrated;
				}
			}
		}

		// Tier 6: Parent Product Featured Image and Gallery.
		if ( empty( $winning_items ) && in_array( $fallback_mode, array( 'wc_default', 'parent_gallery' ), true ) ) {
			$parent_raw = $this->media_manager->get_parent_product_native_media( $product );
			$hydrated   = $this->media_manager->hydrate_media_list( $parent_raw );
			if ( ! empty( $hydrated ) ) {
				$winning_source = 'parent_product_gallery';
				$winning_raw    = $parent_raw;
				$winning_items  = $hydrated;
			}
		}

		// Tier 7: WooCommerce Placeholder Image.
		if ( empty( $winning_items ) ) {
			$winning_source = 'placeholder';
			$winning_raw    = array();
			$winning_items  = array( $this->media_manager->get_placeholder_item() );
		}

		$result = array(
			'source'       => $winning_source,
			'display_mode' => $display_mode,
			'items'        => $winning_items,
			'raw_items'    => $winning_raw,
		);

		/**
		 * Filter the resolved gallery result.
		 *
		 * @param array       $result              Resolved gallery data.
		 * @param \WC_Product $product             Parent product.
		 * @param int         $variation_id        Variation ID.
		 * @param array       $normalized_attrs    Normalized selected attributes.
		 */
		return apply_filters( 'avgv_resolved_gallery', $result, $product, $variation_id, $normalized_attrs );
	}

	/**
	 * Match attribute gallery rules for a given specificity tier.
	 *
	 * Rules are already sorted by (priority ASC, order ASC).
	 * Crucially, an unselected (empty) attribute NEVER triggers a wildcard match.
	 *
	 * @param array  $rules            Sorted product attribute rules.
	 * @param array  $selected_attrs   Normalized map of selected attribute => value (non-empty only).
	 * @param string $tier             'exact', 'wildcard', or 'any_attribute'.
	 * @return array Winning rule's raw media records, or empty array.
	 */
	public function match_attribute_rules( array $rules, array $selected_attrs, $tier ) {
		foreach ( $rules as $rule ) {
			$rule_attr  = isset( $rule['attribute'] ) ? (string) $rule['attribute'] : '';
			$rule_val   = isset( $rule['value'] ) ? (string) $rule['value'] : '';
			$rule_media = isset( $rule['media'] ) && is_array( $rule['media'] ) ? $rule['media'] : array();

			if ( empty( $rule_media ) ) {
				continue;
			}

			$matched = false;

			if ( 'exact' === $tier ) {
				if (
					Attribute_Gallery::ANY_ATTRIBUTE_KEY !== $rule_attr &&
					Attribute_Gallery::WILDCARD_VALUE !== $rule_val &&
					isset( $selected_attrs[ $rule_attr ] ) &&
					$selected_attrs[ $rule_attr ] === $rule_val
				) {
					$matched = true;
				}
			} elseif ( 'wildcard' === $tier ) {
				// Specific attribute wildcard (e.g., Any Color): ONLY matches if that attribute IS selected.
				if (
					Attribute_Gallery::ANY_ATTRIBUTE_KEY !== $rule_attr &&
					Attribute_Gallery::WILDCARD_VALUE === $rule_val &&
					isset( $selected_attrs[ $rule_attr ] ) &&
					'' !== $selected_attrs[ $rule_attr ]
				) {
					$matched = true;
				}
			} elseif ( 'any_attribute' === $tier ) {
				if ( Attribute_Gallery::ANY_ATTRIBUTE_KEY === $rule_attr ) {
					$matched = true;
				}
			}

			if ( $matched ) {
				// Ensure rule actually has at least one valid hydrated media item before winning.
				$hydrated = $this->media_manager->hydrate_media_list( $rule_media );
				if ( ! empty( $hydrated ) ) {
					return $rule_media;
				}
			}
		}

		return array();
	}

	/**
	 * Normalize selected attributes map, stripping unselected/empty entries.
	 *
	 * @param array $selected_attributes Raw attribute map (e.g. ['attribute_pa_color' => 'red']).
	 * @return array Normalized map (e.g. ['pa_color' => 'red']).
	 */
	public function normalize_selected_attributes( array $selected_attributes ) {
		$normalized = array();

		foreach ( $selected_attributes as $raw_key => $raw_val ) {
			if ( ! is_scalar( $raw_val ) ) {
				continue;
			}

			$val_str = trim( (string) $raw_val );
			if ( '' === $val_str ) {
				// Unselected attribute — intentionally excluded so it cannot trigger wildcards.
				continue;
			}

			$key = Attribute_Gallery::normalize_attribute_key( (string) $raw_key );
			$val = Attribute_Gallery::normalize_attribute_value( $val_str );

			if ( '' !== $key && '' !== $val ) {
				$normalized[ $key ] = $val;
			}
		}

		return $normalized;
	}

	/**
	 * Build a structured media record for a variation's native WooCommerce featured image.
	 *
	 * @param int $variation_id Variation ID.
	 * @return array
	 */
	private function get_native_variation_image_media( $variation_id ) {
		$image_id = 0;

		if ( function_exists( 'wc_get_product' ) ) {
			$variation = wc_get_product( $variation_id );
			if ( $variation && is_object( $variation ) && method_exists( $variation, 'get_image_id' ) ) {
				$image_id = absint( $variation->get_image_id() );
			}
		}

		if ( ! $image_id ) {
			$image_id = absint( get_post_thumbnail_id( $variation_id ) );
		}

		if ( $image_id > 0 && $this->media_manager->is_valid_image_attachment( $image_id ) ) {
			return array(
				array(
					'media_type'           => 'image',
					'attachment_id'        => $image_id,
					'external_video_url'   => '',
					'poster_attachment_id' => 0,
					'sort_order'           => 0,
				),
			);
		}

		return array();
	}
}
