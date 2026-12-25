<?php
/**
 * Frontend Gallery Controller & Dynamic Variation Switching Handler.
 *
 * @package AVGV
 */

namespace AVGV;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Frontend
 *
 * Conditionally loads storefront assets, renders the responsive gallery template,
 * injects variation/attribute gallery payloads, and serves AJAX gallery lookups
 * for products exceeding WooCommerce's AJAX variation threshold.
 */
class Frontend {

	/**
	 * Settings instance.
	 *
	 * @var Settings
	 */
	private $settings;

	/**
	 * Gallery resolver.
	 *
	 * @var Gallery_Resolver
	 */
	private $resolver;

	/**
	 * Media manager.
	 *
	 * @var Media_Manager
	 */
	private $media_manager;

	/**
	 * Video handler.
	 *
	 * @var Video_Handler
	 */
	private $video_handler;

	/**
	 * Request-level cache of whether a product has custom galleries.
	 *
	 * @var array
	 */
	private $has_custom_cache = array();

	/**
	 * Constructor.
	 *
	 * @param Settings         $settings      Settings instance.
	 * @param Gallery_Resolver $resolver      Gallery resolver.
	 * @param Media_Manager    $media_manager Media manager.
	 * @param Video_Handler    $video_handler Video handler.
	 */
	public function __construct(
		Settings $settings,
		Gallery_Resolver $resolver,
		Media_Manager $media_manager,
		Video_Handler $video_handler
	) {
		$this->settings      = $settings;
		$this->resolver      = $resolver;
		$this->media_manager = $media_manager;
		$this->video_handler = $video_handler;
	}

	/**
	 * Register storefront hooks.
	 *
	 * @return void
	 */
	public function init() {
		if ( ! $this->settings->is_enabled( 'enabled' ) ) {
			return;
		}

		add_action( 'wp_enqueue_scripts', array( $this, 'register_assets' ), 5 );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_assets' ), 10 );
		add_filter( 'wc_get_template', array( $this, 'override_gallery_template' ), 999, 5 );
		add_filter( 'woocommerce_locate_template', array( $this, 'locate_gallery_template' ), 999, 3 );
		add_filter( 'woocommerce_available_variation', array( $this, 'attach_variation_gallery_data' ), 99, 3 );

		// AJAX endpoint for products exceeding WooCommerce's AJAX variation threshold.
		add_action( 'wp_ajax_avgv_get_variation_gallery', array( $this, 'ajax_get_variation_gallery' ) );
		add_action( 'wp_ajax_nopriv_avgv_get_variation_gallery', array( $this, 'ajax_get_variation_gallery' ) );
	}

	/**
	 * Register frontend CSS and JS handles early so Elementor widget dependencies and
	 * head enqueues load in the correct order before Elementor per-post CSS.
	 *
	 * @return void
	 */
	public function register_assets() {
		if ( ! wp_style_is( 'avgv-frontend', 'registered' ) ) {
			wp_register_style(
				'avgv-frontend',
				AVGV_PLUGIN_URL . 'assets/css/frontend.css',
				array(),
				AVGV_VERSION
			);
		}

		if ( ! wp_script_is( 'avgv-frontend', 'registered' ) ) {
			wp_register_script(
				'avgv-frontend',
				AVGV_PLUGIN_URL . 'assets/js/frontend.js',
				array( 'jquery' ),
				AVGV_VERSION,
				true
			);
		}
	}

	/**
	 * Check whether a product is a variable product or variable subtype (e.g. variable-subscription).
	 *
	 * @param \WC_Product $product Product object.
	 * @return bool
	 */
	private function is_variable_product( $product ) {
		if ( ! $product || ! is_object( $product ) ) {
			return false;
		}
		if ( is_a( $product, 'WC_Product_Variable' ) ) {
			return true;
		}
		if ( method_exists( $product, 'is_type' ) ) {
			return $product->is_type( 'variable' ) || $product->is_type( 'variable-subscription' );
		}
		return false;
	}

	/**
	 * Determine whether a product has any configured variation or attribute galleries.
	 *
	 * If a product has no custom galleries configured, the plugin fails gracefully
	 * and preserves the native WooCommerce gallery untouched.
	 *
	 * @param \WC_Product $product Product object.
	 * @return bool
	 */
	public function product_has_custom_galleries( $product ) {
		if ( ! $product || ! is_object( $product ) || ! method_exists( $product, 'get_id' ) ) {
			return false;
		}

		if ( ! $this->is_variable_product( $product ) ) {
			return false;
		}

		$product_id = absint( $product->get_id() );
		if ( array_key_exists( $product_id, $this->has_custom_cache ) ) {
			return $this->has_custom_cache[ $product_id ];
		}

		$has_custom = false;

		if ( $this->settings->is_enabled( 'enable_attribute_galleries' ) ) {
			$rules = get_post_meta( $product_id, Attribute_Gallery::META_KEY, true );
			if ( is_array( $rules ) && ! empty( $rules ) ) {
				foreach ( $rules as $rule ) {
					if ( ! empty( $rule['media'] ) ) {
						$has_custom = true;
						break;
					}
				}
			}
		}

		if ( ! $has_custom && $this->settings->is_enabled( 'enable_variation_galleries' ) && method_exists( $product, 'get_children' ) ) {
			$variation_ids = $product->get_children();
			if ( is_array( $variation_ids ) && ! empty( $variation_ids ) ) {
				$variation_ids = array_map( 'absint', $variation_ids );
				if ( function_exists( 'update_meta_cache' ) ) {
					update_meta_cache( 'post', $variation_ids );
				}
				foreach ( $variation_ids as $var_id ) {
					$var_gal = get_post_meta( $var_id, Variation_Gallery::META_KEY, true );
					if ( is_array( $var_gal ) && ! empty( $var_gal ) ) {
						$has_custom = true;
						break;
					}
				}
			}
		}

		/**
		 * Filter whether AVGV should handle the gallery for a given product.
		 *
		 * @param bool        $has_custom Whether custom galleries exist.
		 * @param \WC_Product $product    Product object.
		 */
		$has_custom = (bool) apply_filters( 'avgv_product_has_custom_galleries', $has_custom, $product );

		$this->has_custom_cache[ $product_id ] = $has_custom;
		return $has_custom;
	}

	/**
	 * Product IDs whose frontend config has already been localized in this request.
	 *
	 * @var array
	 */
	private $localized_product_ids = array();

	/**
	 * Whether frontend config has already been localized in this request.
	 *
	 * @var bool
	 */
	private $assets_enqueued = false;

	/**
	 * Conditionally enqueue frontend CSS and JS in <head> on product and builder template pages.
	 *
	 * @return void
	 */
	public function enqueue_assets() {
		$this->register_assets();

		// Always enqueue CSS in <head> on Elementor / JetWooBuilder product templates or preview.
		$is_builder_template = ( function_exists( 'is_singular' ) && is_singular( array( 'elementor_library', 'jet-woo-builder' ) ) )
			|| isset( $_GET['elementor-preview'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( $is_builder_template ) {
			wp_enqueue_style( 'avgv-frontend' );
		}

		if ( ! function_exists( 'is_product' ) || ! is_product() ) {
			return;
		}

		global $post;
		$product_id = function_exists( 'get_queried_object_id' ) ? absint( get_queried_object_id() ) : 0;
		if ( ! $product_id && $post && isset( $post->ID ) ) {
			$product_id = absint( $post->ID );
		}
		if ( ! $product_id ) {
			return;
		}

		// Always load gallery stylesheet in <head> on single product pages so Elementor/custom widgets
		// never fall back to late footer CSS that overrides Elementor per-post styles.
		wp_enqueue_style( 'avgv-frontend' );

		$product = function_exists( 'wc_get_product' ) ? wc_get_product( $product_id ) : null;
		if ( ! $product ) {
			return;
		}

		$this->enqueue_assets_for_product( $product, false );
	}

	/**
	 * Enqueue frontend CSS, JS, and localized gallery payload for a specific product.
	 * Supports multiple product galleries on the same page via window.avgvFrontendConfigs[productId].
	 *
	 * @param \WC_Product $product Product object.
	 * @param bool        $force   Force enqueue even if product has no custom galleries yet (e.g. Elementor widget).
	 * @return void
	 */
	public function enqueue_assets_for_product( $product, $force = false ) {
		if ( ! $product || ! method_exists( $product, 'get_id' ) ) {
			return;
		}

		$product_id = absint( $product->get_id() );
		if ( ! $product_id || isset( $this->localized_product_ids[ $product_id ] ) ) {
			return;
		}

		if ( function_exists( 'post_password_required' ) && post_password_required( $product_id ) ) {
			return;
		}

		if ( ! $force && ! $this->product_has_custom_galleries( $product ) ) {
			return;
		}

		$this->register_assets();
		if ( ! wp_style_is( 'avgv-frontend', 'enqueued' ) && ! wp_style_is( 'avgv-frontend', 'done' ) ) {
			wp_enqueue_style( 'avgv-frontend' );
		}
		wp_enqueue_script( 'avgv-frontend' );

		$payload = $this->build_frontend_payload( $product );
		$this->localized_product_ids[ $product_id ] = true;

		if ( ! $this->assets_enqueued ) {
			$this->assets_enqueued = true;
			wp_localize_script( 'avgv-frontend', 'avgvFrontendConfig', $payload );
		}

		if ( function_exists( 'wp_add_inline_script' ) ) {
			wp_add_inline_script(
				'avgv-frontend',
				'window.avgvFrontendConfigs = window.avgvFrontendConfigs || {}; window.avgvFrontendConfigs[' . $product_id . '] = ' . wp_json_encode( $payload ) . ';',
				'before'
			);
		}
	}

	/**
	 * Override WooCommerce's single-product/product-image.php template when appropriate.
	 *
	 * @param string $template      Located template path.
	 * @param string $template_name Template name.
	 * @param array  $args          Template args.
	 * @param string $template_path Template path.
	 * @param string $default_path  Default path.
	 * @return string
	 */
	public function override_gallery_template( $template, $template_name, $args, $template_path, $default_path ) {
		return $this->locate_gallery_template( $template, $template_name, $template_path );
	}

	/**
	 * Override WooCommerce's template locator for single-product/product-image.php.
	 *
	 * @param string $template      Located template path.
	 * @param string $template_name Template name.
	 * @param string $template_path Template path.
	 * @return string
	 */
	public function locate_gallery_template( $template, $template_name, $template_path ) {
		if ( 'single-product/product-image.php' !== $template_name ) {
			return $template;
		}

		if ( $this->settings->is_enabled( 'compatibility_mode' ) ) {
			return $template;
		}

		global $product;
		if ( ! $product || ! $this->product_has_custom_galleries( $product ) ) {
			return $template;
		}

		if ( function_exists( 'post_password_required' ) && post_password_required( $product->get_id() ) ) {
			return $template;
		}

		$custom_template = AVGV_PLUGIN_DIR . 'templates/gallery.php';
		if ( file_exists( $custom_template ) ) {
			return $custom_template;
		}

		return $template;
	}

	/**
	 * Attach compact variation gallery metadata to native WooCommerce available_variation JSON.
	 *
	 * Also populates native WooCommerce `image` props from the resolved gallery's first image
	 * so theme/page-builder galleries that rely on `variation.image` also switch accurately.
	 *
	 * @param array                 $variation_data Variation JSON payload.
	 * @param \WC_Product_Variable  $product        Parent product.
	 * @param \WC_Product_Variation $variation      Variation object.
	 * @return array
	 */
	public function attach_variation_gallery_data( $variation_data, $product, $variation ) {
		if ( ! $this->product_has_custom_galleries( $product ) ) {
			return $variation_data;
		}

		if ( function_exists( 'post_password_required' ) && post_password_required( $product->get_id() ) ) {
			return $variation_data;
		}

		$variation_id = absint( $variation->get_id() );
		$raw_gallery  = get_post_meta( $variation_id, Variation_Gallery::META_KEY, true );

		if ( is_array( $raw_gallery ) && ! empty( $raw_gallery ) && $this->settings->is_enabled( 'enable_variation_galleries' ) ) {
			$hydrated = $this->media_manager->hydrate_media_list( $raw_gallery );
			if ( ! empty( $hydrated ) ) {
				$variation_data['avgv_variation_gallery'] = $hydrated;
			}
		}

		// Also include native variation featured image hydrated for tier-5 fallback.
		$native_img_id = absint( $variation->get_image_id() );
		if ( $native_img_id > 0 ) {
			$native_hydrated = $this->media_manager->hydrate_image_item( $native_img_id );
			if ( $native_hydrated ) {
				$variation_data['avgv_native_image'] = $native_hydrated;
			}
		}

		// Resolve effective gallery and sync WooCommerce's native `image` field for theme compatibility.
		$var_attrs = method_exists( $variation, 'get_attributes' ) ? (array) $variation->get_attributes() : array();
		$resolved  = $this->resolver->resolve( $product, $variation_id, $var_attrs );
		if ( ! empty( $resolved['items'] ) ) {
			$first_item = $resolved['items'][0];
			if (
				'image' === ( $first_item['media_type'] ?? '' ) &&
				! empty( $first_item['attachment_id'] ) &&
				function_exists( 'wc_get_product_attachment_props' )
			) {
				$props = wc_get_product_attachment_props( absint( $first_item['attachment_id'] ), $variation );
				if ( is_array( $props ) && ! empty( $props['src'] ) ) {
					$variation_data['image']    = $props;
					$variation_data['image_id'] = absint( $first_item['attachment_id'] );
				}
			}
		}

		return $variation_data;
	}

	/**
	 * Build the structured frontend configuration payload for a variable product.
	 *
	 * @param \WC_Product_Variable $product Variable product.
	 * @return array
	 */
	public function build_frontend_payload( $product ) {
		$product_id = absint( $product->get_id() );
		$settings   = $this->settings->get_product_effective_settings( $product_id );

		// Parent product default gallery.
		$parent_raw     = $this->media_manager->get_parent_product_native_media( $product );
		$parent_gallery = $this->media_manager->hydrate_media_list( $parent_raw );
		if ( empty( $parent_gallery ) ) {
			$parent_gallery = array( $this->media_manager->get_placeholder_item() );
		}

		// Pre-hydrate product-specific attribute rules (typically 4-8 rules, very lightweight).
		$hydrated_rules = array();
		if ( 'yes' === ( $settings['enable_attribute_galleries'] ?? 'yes' ) ) {
			$plugin_inst = Plugin::instance();
			$raw_rules   = ( $plugin_inst && $plugin_inst->attribute_gallery )
				? $plugin_inst->attribute_gallery->get_rules( $product_id )
				: get_post_meta( $product_id, Attribute_Gallery::META_KEY, true );
			if ( is_array( $raw_rules ) ) {
				usort(
					$raw_rules,
					static function ( $a, $b ) {
						$prio_cmp = (int) ( $a['priority'] ?? 10 ) <=> (int) ( $b['priority'] ?? 10 );
						if ( 0 !== $prio_cmp ) {
							return $prio_cmp;
						}
						return (int) ( $a['order'] ?? 0 ) <=> (int) ( $b['order'] ?? 0 );
					}
				);

				foreach ( $raw_rules as $rule ) {
					if ( empty( $rule['media'] ) || ! is_array( $rule['media'] ) ) {
						continue;
					}
					$items = $this->media_manager->hydrate_media_list( $rule['media'] );
					if ( empty( $items ) ) {
						continue;
					}
					$hydrated_rules[] = array(
						'id'        => (string) ( $rule['id'] ?? '' ),
						'attribute' => (string) ( $rule['attribute'] ?? '' ),
						'value'     => (string) ( $rule['value'] ?? '' ),
						'priority'  => (int) ( $rule['priority'] ?? 10 ),
						'order'     => (int) ( $rule['order'] ?? 0 ),
						'items'     => $items,
					);
				}
			}
		}

		// Check if product uses WooCommerce AJAX variation loading (> threshold).
		$children_count = method_exists( $product, 'get_children' ) ? count( (array) $product->get_children() ) : 0;
		$ajax_threshold = (int) apply_filters( 'woocommerce_ajax_variation_threshold', 30, $product );

		return array(
			'productId'          => $product_id,
			'ajaxUrl'            => admin_url( 'admin-ajax.php' ),
			'usesAjaxVariations' => $children_count > $ajax_threshold,
			'wildcardValue'      => Attribute_Gallery::WILDCARD_VALUE,
			'anyAttributeKey'    => Attribute_Gallery::ANY_ATTRIBUTE_KEY,
			'attributeValueMap'  => $this->build_attribute_value_map( $product ),
			'defaultGallery'     => $parent_gallery,
			'placeholderItem'    => $this->media_manager->get_placeholder_item(),
			'attributeRules'     => $hydrated_rules,
			'settings'           => array(
				'galleryPriority'          => $settings['gallery_priority'] ?? 'variation_first',
				'fallbackBehavior'         => $settings['fallback_behavior'] ?? 'wc_default',
				'displayMode'              => $settings['display_mode'] ?? 'replace',
				'transitionEffect'         => $settings['transition_effect'] ?? 'fade',
				'enableVariationGalleries' => 'yes' === ( $settings['enable_variation_galleries'] ?? 'yes' ),
				'enableAttributeGalleries' => 'yes' === ( $settings['enable_attribute_galleries'] ?? 'yes' ),
				'enableWildcardGalleries'  => 'yes' === ( $settings['enable_wildcard_galleries'] ?? 'yes' ),
				'enableVideoSupport'       => 'yes' === ( $settings['enable_video_support'] ?? 'yes' ),
				'enableZoom'               => 'yes' === ( $settings['enable_zoom'] ?? 'yes' ),
				'enableLightbox'           => 'yes' === ( $settings['enable_lightbox'] ?? 'yes' ),
				'enableArrows'             => 'yes' === ( $settings['enable_arrows'] ?? 'yes' ),
				'enableThumbnails'         => 'yes' === ( $settings['enable_thumbnails'] ?? 'yes' ),
				'desktopThumbPosition'     => $settings['desktop_thumbnail_position'] ?? 'bottom',
				'desktopVisibleThumbs'     => (int) ( $settings['desktop_visible_thumbnails'] ?? 4 ),
				'desktopThumbWidth'        => (int) ( $settings['desktop_thumbnail_width'] ?? 80 ),
				'desktopThumbSpacing'      => (int) ( $settings['desktop_thumbnail_spacing'] ?? 10 ),
				'mobileThumbPosition'      => $settings['mobile_thumbnail_position'] ?? 'bottom',
				'mobileEnableSwipe'        => 'yes' === ( $settings['mobile_enable_swipe'] ?? 'yes' ),
				'mobileVisibleThumbs'      => (int) ( $settings['mobile_visible_thumbnails'] ?? 4 ),
				'mobileEnableArrows'       => 'yes' === ( $settings['mobile_enable_arrows'] ?? 'no' ),
				'mobileEnableLightbox'     => 'yes' === ( $settings['mobile_enable_lightbox'] ?? 'yes' ),
				'videoAutoplay'            => 'yes' === ( $settings['video_autoplay'] ?? 'no' ),
				'videoMute'                => 'yes' === ( $settings['video_mute'] ?? 'yes' ),
				'videoLoop'                => 'yes' === ( $settings['video_loop'] ?? 'no' ),
				'videoControls'            => 'yes' === ( $settings['video_controls'] ?? 'yes' ),
				'videoLazyLoad'            => 'yes' === ( $settings['video_lazy_load'] ?? 'yes' ),
				'videoPlaysInline'         => 'yes' === ( $settings['video_playsinline'] ?? 'yes' ),
				'enableLazyLoading'        => 'yes' === ( $settings['enable_lazy_loading'] ?? 'yes' ),
				'compatibilityMode'        => 'yes' === ( $settings['compatibility_mode'] ?? 'no' ),
			),
			'i18n'               => array(
				'productGallery' => __( 'Product gallery', 'avgv' ),
				'prevSlide'      => __( 'Previous media', 'avgv' ),
				'nextSlide'      => __( 'Next media', 'avgv' ),
				'prevThumbs'     => __( 'Previous thumbnails', 'avgv' ),
				'nextThumbs'     => __( 'Next thumbnails', 'avgv' ),
				'mediaLabel'     => __( 'Media', 'avgv' ),
				'openLightbox'   => __( 'Open fullscreen view', 'avgv' ),
				'closeLightbox'  => __( 'Close fullscreen view', 'avgv' ),
				'playVideo'      => __( 'Play video', 'avgv' ),
				'videoError'     => __( 'This video could not be played. Please select another media item.', 'avgv' ),
			),
		);
	}

	/**
	 * Build a map of raw attribute option labels/values to PHP-normalized slugs so JS matches
	 * apostrophes, accented characters, and non-ASCII text identically to PHP sanitize_title().
	 *
	 * @param \WC_Product $product Product object.
	 * @return array
	 */
	private function build_attribute_value_map( $product ) {
		$map = array();
		if ( ! $product || ! method_exists( $product, 'get_attributes' ) ) {
			return $map;
		}

		foreach ( (array) $product->get_attributes() as $attr_key => $attribute ) {
			if ( is_object( $attribute ) && method_exists( $attribute, 'get_options' ) ) {
				$is_taxonomy = method_exists( $attribute, 'is_taxonomy' ) && $attribute->is_taxonomy();
				if ( $is_taxonomy && method_exists( $attribute, 'get_terms' ) ) {
					$terms = $attribute->get_terms();
					if ( is_array( $terms ) ) {
						foreach ( $terms as $term ) {
							if ( is_object( $term ) && isset( $term->slug ) ) {
								$norm = Attribute_Gallery::normalize_attribute_value( $term->slug );
								if ( '' !== $norm ) {
									$map[ (string) $term->slug ] = $norm;
									if ( isset( $term->name ) && '' !== (string) $term->name ) {
										$map[ (string) $term->name ] = $norm;
									}
								}
							}
						}
					}
				} else {
					foreach ( (array) $attribute->get_options() as $opt ) {
						$raw = trim( (string) $opt );
						if ( '' !== $raw ) {
							$norm = Attribute_Gallery::normalize_attribute_value( $raw );
							if ( '' !== $norm ) {
								$map[ $raw ] = $norm;
							}
						}
					}
				}
			}
		}

		return $map;
	}

	/**
	 * Public AJAX endpoint for resolving variation galleries (used when products exceed WC AJAX threshold).
	 *
	 * Read-only endpoint that strictly validates published variable products, published variations,
	 * and password-protection state, so it works reliably even on long-cached pages.
	 *
	 * @return void
	 */
	public function ajax_get_variation_gallery() {
		$product_id   = isset( $_POST['product_id'] ) ? absint( $_POST['product_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$variation_id = isset( $_POST['variation_id'] ) ? absint( $_POST['variation_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$raw_attrs    = isset( $_POST['attributes'] ) && is_array( $_POST['attributes'] ) // phpcs:ignore WordPress.Security.NonceVerification.Missing
			? wp_unslash( $_POST['attributes'] ) // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.NonceVerification.Missing
			: array();

		if ( ! $product_id ) {
			wp_send_json_error( array( 'message' => __( 'Invalid product ID.', 'avgv' ) ), 400 );
		}

		$product = function_exists( 'wc_get_product' ) ? wc_get_product( $product_id ) : null;
		if (
			! $product ||
			! $this->is_variable_product( $product ) ||
			'publish' !== get_post_status( $product_id )
		) {
			wp_send_json_error( array( 'message' => __( 'Product not found.', 'avgv' ) ), 404 );
		}

		if ( function_exists( 'post_password_required' ) && post_password_required( $product_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Password required.', 'avgv' ) ), 403 );
		}

		// Validate parent-child ownership and published status if variation_id is supplied.
		if ( $variation_id > 0 ) {
			$variation = wc_get_product( $variation_id );
			if (
				! $variation ||
				! method_exists( $variation, 'is_type' ) ||
				! $variation->is_type( 'variation' ) ||
				absint( $variation->get_parent_id() ) !== $product_id ||
				'publish' !== get_post_status( $variation_id )
			) {
				wp_send_json_error( array( 'message' => __( 'Invalid variation for this product.', 'avgv' ) ), 400 );
			}
		}

		$selected_attrs = array();
		foreach ( $raw_attrs as $k => $v ) {
			if ( ! is_scalar( $v ) ) {
				continue;
			}
			$selected_attrs[ sanitize_text_field( (string) $k ) ] = sanitize_text_field( (string) $v );
		}

		$resolved = $this->resolver->resolve( $product, $variation_id, $selected_attrs );

		wp_send_json_success(
			array(
				'source'       => $resolved['source'],
				'display_mode' => $resolved['display_mode'],
				'items'        => $resolved['items'],
			)
		);
	}
}
