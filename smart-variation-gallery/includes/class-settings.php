<?php
/**
 * Global and Product-Level Settings Manager.
 *
 * @package AVGV
 */

namespace AVGV;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Settings
 *
 * Manages WooCommerce -> Variation Gallery settings page and option retrieval.
 */
class Settings {

	/**
	 * Option name in wp_options.
	 *
	 * @var string
	 */
	const OPTION_KEY = 'avgv_settings';

	/**
	 * Product meta key for product-level settings overrides.
	 *
	 * @var string
	 */
	const PRODUCT_SETTINGS_META = '_avgv_product_settings';

	/**
	 * Product meta key for gallery priority override.
	 *
	 * @var string
	 */
	const PRODUCT_PRIORITY_META = '_avgv_gallery_priority';

	/**
	 * Request-level cached settings.
	 *
	 * @var array|null
	 */
	private $cache = null;

	/**
	 * Return default plugin settings.
	 *
	 * @return array
	 */
	public static function get_defaults() {
		return array(
			// General Settings.
			'enabled'                    => 'yes',
			'enable_variation_galleries' => 'yes',
			'enable_attribute_galleries' => 'yes',
			'enable_wildcard_galleries'  => 'yes',
			'enable_video_support'       => 'yes',

			// Gallery Settings.
			'gallery_priority'           => 'variation_first',
			'fallback_behavior'          => 'wc_default',
			'display_mode'               => 'replace',
			'transition_effect'          => 'fade',
			'enable_zoom'                => 'yes',
			'enable_lightbox'            => 'yes',
			'enable_arrows'              => 'yes',
			'enable_thumbnails'          => 'yes',

			// Desktop Settings.
			'desktop_thumbnail_position' => 'bottom',
			'desktop_visible_thumbnails' => 4,
			'desktop_thumbnail_width'    => 80,
			'desktop_thumbnail_spacing'  => 10,

			// Mobile Settings.
			'mobile_thumbnail_position'  => 'bottom',
			'mobile_enable_swipe'        => 'yes',
			'mobile_visible_thumbnails'  => 4,
			'mobile_enable_arrows'       => 'no',
			'mobile_enable_lightbox'     => 'yes',

			// Video Settings (autoplay disabled by default).
			'video_autoplay'             => 'no',
			'video_mute'                 => 'yes',
			'video_loop'                 => 'no',
			'video_controls'             => 'yes',
			'video_lazy_load'            => 'yes',
			'video_playsinline'          => 'yes',

			// Advanced Settings.
			'enable_lazy_loading'        => 'yes',
			'compatibility_mode'         => 'no',
			'delete_data_on_uninstall'   => 'no',
		);
	}

	/**
	 * Ensure default settings exist on activation.
	 *
	 * @return void
	 */
	public static function ensure_defaults() {
		$existing = get_option( self::OPTION_KEY, null );
		if ( null === $existing || ! is_array( $existing ) ) {
			add_option( self::OPTION_KEY, self::get_defaults() );
		} else {
			update_option( self::OPTION_KEY, wp_parse_args( $existing, self::get_defaults() ) );
		}
	}

	/**
	 * Hook settings page and registration.
	 *
	 * @return void
	 */
	public function init() {
		add_action( 'admin_menu', array( $this, 'register_menu' ), 60 );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_filter( 'option_page_capability_avgv_settings_group', array( $this, 'settings_capability' ) );
	}

	/**
	 * Capability required to save plugin settings via options.php.
	 *
	 * @return string
	 */
	public function settings_capability() {
		return 'manage_woocommerce';
	}

	/**
	 * Register WooCommerce -> Variation Gallery submenu.
	 *
	 * @return void
	 */
	public function register_menu() {
		add_submenu_page(
			'woocommerce',
			__( 'Variation Gallery Settings', 'avgv' ),
			__( 'Variation Gallery', 'avgv' ),
			'manage_woocommerce',
			'avgv-settings',
			array( $this, 'render_settings_page' )
		);
	}

	/**
	 * Register settings with the WordPress Settings API.
	 *
	 * @return void
	 */
	public function register_settings() {
		register_setting(
			'avgv_settings_group',
			self::OPTION_KEY,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize_settings' ),
				'default'           => self::get_defaults(),
			)
		);
	}

	/**
	 * Get all global settings merged with defaults.
	 *
	 * @param bool $force_refresh Bypass request-level cache.
	 * @return array
	 */
	public function get_all( $force_refresh = false ) {
		if ( null === $this->cache || $force_refresh ) {
			$saved       = get_option( self::OPTION_KEY, array() );
			$saved       = is_array( $saved ) ? $saved : array();
			$this->cache = wp_parse_args( $saved, self::get_defaults() );
		}

		/**
		 * Filter global plugin settings.
		 *
		 * @param array $settings Current settings.
		 */
		return apply_filters( 'avgv_settings', $this->cache );
	}

	/**
	 * Get a single setting value.
	 *
	 * @param string $key     Setting key.
	 * @param mixed  $default Fallback value.
	 * @return mixed
	 */
	public function get( $key, $default = null ) {
		$all = $this->get_all();
		if ( array_key_exists( $key, $all ) ) {
			return $all[ $key ];
		}
		return $default;
	}

	/**
	 * Check whether a boolean yes/no setting is enabled.
	 *
	 * @param string $key Setting key.
	 * @return bool
	 */
	public function is_enabled( $key ) {
		return 'yes' === $this->get( $key, 'no' );
	}

	/**
	 * Get effective settings for a specific product (merging product overrides).
	 *
	 * @param int $product_id Parent product ID.
	 * @return array
	 */
	public function get_product_effective_settings( $product_id ) {
		$global     = $this->get_all();
		$product_id = absint( $product_id );

		if ( ! $product_id ) {
			return $global;
		}

		$product_settings = get_post_meta( $product_id, self::PRODUCT_SETTINGS_META, true );
		$product_priority = get_post_meta( $product_id, self::PRODUCT_PRIORITY_META, true );

		$effective = $global;

		if ( in_array( $product_priority, array( 'variation_first', 'attribute_first' ), true ) ) {
			$effective['gallery_priority'] = $product_priority;
		}

		if ( is_array( $product_settings ) ) {
			$overridable_map = array(
				'display_mode'               => array( 'replace', 'append' ),
				'fallback_behavior'          => array( 'wc_default', 'parent_gallery', 'placeholder' ),
				'enable_zoom'                => array( 'yes', 'no' ),
				'enable_lightbox'            => array( 'yes', 'no' ),
				'desktop_thumbnail_position' => array( 'bottom', 'left', 'right' ),
			);

			foreach ( $overridable_map as $key => $allowed_values ) {
				if ( isset( $product_settings[ $key ] ) && in_array( $product_settings[ $key ], $allowed_values, true ) ) {
					$effective[ $key ] = $product_settings[ $key ];
				}
			}
		}

		/**
		 * Filter effective settings for a specific product.
		 *
		 * @param array $effective  Merged settings.
		 * @param int   $product_id Parent product ID.
		 */
		return apply_filters( 'avgv_product_effective_settings', $effective, $product_id );
	}

	/**
	 * Sanitize global settings on save.
	 *
	 * @param mixed $input Raw submitted settings.
	 * @return array
	 */
	public function sanitize_settings( $input ) {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return $this->get_all();
		}

		$input    = is_array( $input ) ? $input : array();
		$defaults = self::get_defaults();
		$output   = array();

		$checkbox_keys = array(
			'enabled',
			'enable_variation_galleries',
			'enable_attribute_galleries',
			'enable_wildcard_galleries',
			'enable_video_support',
			'enable_zoom',
			'enable_lightbox',
			'enable_arrows',
			'enable_thumbnails',
			'mobile_enable_swipe',
			'mobile_enable_arrows',
			'mobile_enable_lightbox',
			'video_autoplay',
			'video_mute',
			'video_loop',
			'video_controls',
			'video_lazy_load',
			'video_playsinline',
			'enable_lazy_loading',
			'compatibility_mode',
			'delete_data_on_uninstall',
		);

		foreach ( $checkbox_keys as $key ) {
			$output[ $key ] = ( isset( $input[ $key ] ) && 'yes' === $input[ $key ] ) ? 'yes' : 'no';
		}

		$select_rules = array(
			'gallery_priority'           => array( 'variation_first', 'attribute_first' ),
			'fallback_behavior'          => array( 'wc_default', 'parent_gallery', 'placeholder' ),
			'display_mode'               => array( 'replace', 'append' ),
			'transition_effect'          => array( 'fade', 'slide', 'none' ),
			'desktop_thumbnail_position' => array( 'bottom', 'left', 'right' ),
			'mobile_thumbnail_position'  => array( 'bottom', 'left', 'right' ),
		);

		foreach ( $select_rules as $key => $allowed ) {
			$val            = isset( $input[ $key ] ) ? sanitize_key( $input[ $key ] ) : $defaults[ $key ];
			$output[ $key ] = in_array( $val, $allowed, true ) ? $val : $defaults[ $key ];
		}

		$int_rules = array(
			'desktop_visible_thumbnails' => array( 2, 10, 4 ),
			'desktop_thumbnail_width'    => array( 40, 180, 80 ),
			'desktop_thumbnail_spacing'  => array( 0, 40, 10 ),
			'mobile_visible_thumbnails'  => array( 2, 8, 4 ),
		);

		foreach ( $int_rules as $key => $bounds ) {
			$raw            = isset( $input[ $key ] ) ? absint( $input[ $key ] ) : $bounds[2];
			$output[ $key ] = max( $bounds[0], min( $bounds[1], $raw ) );
		}

		$this->cache = $output;

		return $output;
	}

	/**
	 * Sanitize product-level override settings.
	 *
	 * @param array $input Raw product settings.
	 * @return array
	 */
	public function sanitize_product_settings( $input ) {
		$input  = is_array( $input ) ? $input : array();
		$output = array();

		$allowed = array(
			'display_mode'               => array( 'inherit', 'replace', 'append' ),
			'fallback_behavior'          => array( 'inherit', 'wc_default', 'parent_gallery', 'placeholder' ),
			'enable_zoom'                => array( 'inherit', 'yes', 'no' ),
			'enable_lightbox'            => array( 'inherit', 'yes', 'no' ),
			'desktop_thumbnail_position' => array( 'inherit', 'bottom', 'left', 'right' ),
		);

		foreach ( $allowed as $key => $valid_values ) {
			$val            = isset( $input[ $key ] ) ? sanitize_key( $input[ $key ] ) : 'inherit';
			$output[ $key ] = in_array( $val, $valid_values, true ) ? $val : 'inherit';
		}

		return $output;
	}

	/**
	 * Render the WooCommerce -> Variation Gallery settings page.
	 *
	 * @return void
	 */
	public function render_settings_page() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'avgv' ) );
		}

		$settings   = $this->get_all( true );
		$active_tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'general'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$tabs       = array(
			'general'  => __( 'General', 'avgv' ),
			'gallery'  => __( 'Gallery', 'avgv' ),
			'desktop'  => __( 'Desktop', 'avgv' ),
			'mobile'   => __( 'Mobile', 'avgv' ),
			'video'    => __( 'Video', 'avgv' ),
			'advanced' => __( 'Advanced', 'avgv' ),
		);

		if ( ! array_key_exists( $active_tab, $tabs ) ) {
			$active_tab = 'general';
		}
		?>
		<div class="wrap avgv-settings-wrap">
			<h1><?php esc_html_e( 'Smart Variation Gallery', 'avgv' ); ?></h1>

			<?php settings_errors(); ?>

			<h2 class="nav-tab-wrapper avgv-settings-tabs">
				<?php foreach ( $tabs as $tab_key => $tab_label ) : ?>
					<a href="#avgv-tab-<?php echo esc_attr( $tab_key ); ?>"
						data-tab="<?php echo esc_attr( $tab_key ); ?>"
						class="nav-tab <?php echo $active_tab === $tab_key ? 'nav-tab-active' : ''; ?>">
						<?php echo esc_html( $tab_label ); ?>
					</a>
				<?php endforeach; ?>
			</h2>

			<form method="post" action="options.php" class="avgv-settings-form">
				<?php settings_fields( 'avgv_settings_group' ); ?>

				<div id="avgv-tab-general" class="avgv-tab-panel <?php echo 'general' === $active_tab ? 'is-active' : ''; ?>">
					<h2><?php esc_html_e( 'General Settings', 'avgv' ); ?></h2>
					<table class="form-table" role="presentation">
						<?php
						$this->render_checkbox_row( 'enabled', __( 'Enable Plugin', 'avgv' ), __( 'Enable Advanced Variation Gallery & Video on the storefront.', 'avgv' ), $settings );
						$this->render_checkbox_row( 'enable_variation_galleries', __( 'Enable Variation Galleries', 'avgv' ), __( 'Allow individual galleries on each WooCommerce variation.', 'avgv' ), $settings );
						$this->render_checkbox_row( 'enable_attribute_galleries', __( 'Enable Attribute Galleries', 'avgv' ), __( 'Allow product-specific attribute galleries in the Product Data panel.', 'avgv' ), $settings );
						$this->render_checkbox_row( 'enable_wildcard_galleries', __( 'Enable Wildcard Galleries', 'avgv' ), __( 'Enable Any Color / Any Attribute wildcard matching rules.', 'avgv' ), $settings );
						$this->render_checkbox_row( 'enable_video_support', __( 'Enable Video Support', 'avgv' ), __( 'Allow self-hosted MP4/WebM/Ogg and YouTube/Vimeo videos in galleries.', 'avgv' ), $settings );
						?>
					</table>
				</div>

				<div id="avgv-tab-gallery" class="avgv-tab-panel <?php echo 'gallery' === $active_tab ? 'is-active' : ''; ?>">
					<h2><?php esc_html_e( 'Gallery Settings', 'avgv' ); ?></h2>
					<table class="form-table" role="presentation">
						<?php
						$this->render_select_row(
							'gallery_priority',
							__( 'Gallery Priority', 'avgv' ),
							array(
								'variation_first' => __( 'Variation Gallery First (Recommended)', 'avgv' ),
								'attribute_first' => __( 'Attribute Gallery First', 'avgv' ),
							),
							__( 'Choose whether individual variation galleries or product attribute galleries take precedence.', 'avgv' ),
							$settings
						);
						$this->render_select_row(
							'fallback_behavior',
							__( 'Fallback Behavior', 'avgv' ),
							array(
								'wc_default'     => __( 'Native Variation Image -> Parent Product Gallery -> Placeholder', 'avgv' ),
								'parent_gallery' => __( 'Parent Product Gallery -> Placeholder', 'avgv' ),
								'placeholder'    => __( 'WooCommerce Placeholder Image', 'avgv' ),
							),
							__( 'Select how the gallery falls back when no custom gallery matches.', 'avgv' ),
							$settings
						);
						$this->render_select_row(
							'display_mode',
							__( 'Display Mode', 'avgv' ),
							array(
								'replace' => __( 'Replace Gallery', 'avgv' ),
								'append'  => __( 'Append Gallery (Assigned + Original Product Gallery)', 'avgv' ),
							),
							__( 'Replace the default product gallery or append it after the assigned gallery (duplicates are removed automatically).', 'avgv' ),
							$settings
						);
						$this->render_select_row(
							'transition_effect',
							__( 'Gallery Transition Effect', 'avgv' ),
							array(
								'fade'  => __( 'Fade', 'avgv' ),
								'slide' => __( 'Slide', 'avgv' ),
								'none'  => __( 'None', 'avgv' ),
							),
							__( 'Visual transition when switching slides or variations.', 'avgv' ),
							$settings
						);
						$this->render_checkbox_row( 'enable_zoom', __( 'Enable Image Zoom', 'avgv' ), __( 'Enable hover zoom on the main product image.', 'avgv' ), $settings );
						$this->render_checkbox_row( 'enable_lightbox', __( 'Enable Lightbox', 'avgv' ), __( 'Allow customers to open images and videos in a fullscreen lightbox.', 'avgv' ), $settings );
						$this->render_checkbox_row( 'enable_arrows', __( 'Enable Navigation Arrows', 'avgv' ), __( 'Show previous and next arrows on the main gallery stage.', 'avgv' ), $settings );
						$this->render_checkbox_row( 'enable_thumbnails', __( 'Enable Thumbnail Navigation', 'avgv' ), __( 'Display clickable media thumbnails alongside or below the main image.', 'avgv' ), $settings );
						?>
					</table>
				</div>

				<div id="avgv-tab-desktop" class="avgv-tab-panel <?php echo 'desktop' === $active_tab ? 'is-active' : ''; ?>">
					<h2><?php esc_html_e( 'Desktop Settings', 'avgv' ); ?></h2>
					<table class="form-table" role="presentation">
						<?php
						$this->render_select_row(
							'desktop_thumbnail_position',
							__( 'Thumbnail Position', 'avgv' ),
							array(
								'bottom' => __( 'Bottom', 'avgv' ),
								'left'   => __( 'Left', 'avgv' ),
								'right'  => __( 'Right', 'avgv' ),
							),
							__( 'Position of the thumbnail strip on desktop viewports.', 'avgv' ),
							$settings
						);
						$this->render_number_row( 'desktop_visible_thumbnails', __( 'Visible Thumbnails', 'avgv' ), 2, 10, __( 'Number of thumbnails visible at once on desktop.', 'avgv' ), $settings );
						$this->render_number_row( 'desktop_thumbnail_width', __( 'Thumbnail Width (px)', 'avgv' ), 40, 180, __( 'Width of each thumbnail in pixels (when positioned left or right).', 'avgv' ), $settings );
						$this->render_number_row( 'desktop_thumbnail_spacing', __( 'Thumbnail Spacing (px)', 'avgv' ), 0, 40, __( 'Gap between thumbnails in pixels.', 'avgv' ), $settings );
						?>
					</table>
				</div>

				<div id="avgv-tab-mobile" class="avgv-tab-panel <?php echo 'mobile' === $active_tab ? 'is-active' : ''; ?>">
					<h2><?php esc_html_e( 'Mobile Settings', 'avgv' ); ?></h2>
					<table class="form-table" role="presentation">
						<?php
						$this->render_select_row(
							'mobile_thumbnail_position',
							__( 'Thumbnail Position', 'avgv' ),
							array(
								'bottom' => __( 'Bottom', 'avgv' ),
								'left'   => __( 'Left', 'avgv' ),
								'right'  => __( 'Right', 'avgv' ),
							),
							__( 'Position of the thumbnail strip on mobile devices.', 'avgv' ),
							$settings
						);
						$this->render_checkbox_row( 'mobile_enable_swipe', __( 'Enable Swipe Navigation', 'avgv' ), __( 'Allow horizontal touch swiping between gallery items on mobile.', 'avgv' ), $settings );
						$this->render_number_row( 'mobile_visible_thumbnails', __( 'Visible Thumbnails', 'avgv' ), 2, 8, __( 'Number of thumbnails visible at once on mobile.', 'avgv' ), $settings );
						$this->render_checkbox_row( 'mobile_enable_arrows', __( 'Enable Navigation Arrows', 'avgv' ), __( 'Show previous/next arrows on mobile viewports.', 'avgv' ), $settings );
						$this->render_checkbox_row( 'mobile_enable_lightbox', __( 'Enable Lightbox on Mobile', 'avgv' ), __( 'Allow opening the fullscreen lightbox on mobile devices.', 'avgv' ), $settings );
						?>
					</table>
				</div>

				<div id="avgv-tab-video" class="avgv-tab-panel <?php echo 'video' === $active_tab ? 'is-active' : ''; ?>">
					<h2><?php esc_html_e( 'Video Settings', 'avgv' ); ?></h2>
					<table class="form-table" role="presentation">
						<?php
						$this->render_checkbox_row( 'video_autoplay', __( 'Autoplay', 'avgv' ), __( 'Automatically start video playback when a video slide becomes active (disabled by default).', 'avgv' ), $settings );
						$this->render_checkbox_row( 'video_mute', __( 'Mute', 'avgv' ), __( 'Mute videos by default (recommended when autoplay is enabled).', 'avgv' ), $settings );
						$this->render_checkbox_row( 'video_loop', __( 'Loop', 'avgv' ), __( 'Continuously loop video playback.', 'avgv' ), $settings );
						$this->render_checkbox_row( 'video_controls', __( 'Playback Controls', 'avgv' ), __( 'Display native video playback controls.', 'avgv' ), $settings );
						$this->render_checkbox_row( 'video_lazy_load', __( 'Lazy Video Loading', 'avgv' ), __( 'Load video sources and embeds only when the customer selects or plays the video.', 'avgv' ), $settings );
						$this->render_checkbox_row( 'video_playsinline', __( 'Inline Mobile Playback', 'avgv' ), __( 'Play videos inline on mobile browsers instead of forcing fullscreen.', 'avgv' ), $settings );
						?>
					</table>
				</div>

				<div id="avgv-tab-advanced" class="avgv-tab-panel <?php echo 'advanced' === $active_tab ? 'is-active' : ''; ?>">
					<h2><?php esc_html_e( 'Advanced Settings', 'avgv' ); ?></h2>
					<table class="form-table" role="presentation">
						<?php
						$this->render_checkbox_row( 'enable_lazy_loading', __( 'Enable Lazy Loading', 'avgv' ), __( 'Add native lazy loading to non-primary gallery images.', 'avgv' ), $settings );
						$this->render_checkbox_row( 'compatibility_mode', __( 'Compatibility Mode', 'avgv' ), __( 'Use a non-invasive fallback wrapper for themes with heavily customized product gallery templates.', 'avgv' ), $settings );
						$this->render_checkbox_row( 'delete_data_on_uninstall', __( 'Delete Plugin Data on Uninstall', 'avgv' ), __( 'Permanently remove all plugin settings, variation galleries, and attribute galleries when the plugin is deleted.', 'avgv' ), $settings );
						?>
					</table>
				</div>

				<?php submit_button( __( 'Save Settings', 'avgv' ) ); ?>
			</form>
		</div>
		<?php
	}

	/**
	 * Render a checkbox table row.
	 *
	 * @param string $key         Setting key.
	 * @param string $label       Row label.
	 * @param string $description Field description.
	 * @param array  $settings    Current settings array.
	 * @return void
	 */
	private function render_checkbox_row( $key, $label, $description, $settings ) {
		$value = isset( $settings[ $key ] ) ? $settings[ $key ] : 'no';
		?>
		<tr>
			<th scope="row">
				<label for="avgv_<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label>
			</th>
			<td>
				<label>
					<input type="checkbox"
						id="avgv_<?php echo esc_attr( $key ); ?>"
						name="<?php echo esc_attr( self::OPTION_KEY . '[' . $key . ']' ); ?>"
						value="yes"
						<?php checked( 'yes', $value ); ?> />
					<?php echo esc_html( $description ); ?>
				</label>
			</td>
		</tr>
		<?php
	}

	/**
	 * Render a select dropdown table row.
	 *
	 * @param string $key         Setting key.
	 * @param string $label       Row label.
	 * @param array  $options     Value => label map.
	 * @param string $description Field description.
	 * @param array  $settings    Current settings array.
	 * @return void
	 */
	private function render_select_row( $key, $label, $options, $description, $settings ) {
		$value = isset( $settings[ $key ] ) ? $settings[ $key ] : '';
		?>
		<tr>
			<th scope="row">
				<label for="avgv_<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label>
			</th>
			<td>
				<select id="avgv_<?php echo esc_attr( $key ); ?>"
					name="<?php echo esc_attr( self::OPTION_KEY . '[' . $key . ']' ); ?>">
					<?php foreach ( $options as $opt_value => $opt_label ) : ?>
						<option value="<?php echo esc_attr( $opt_value ); ?>" <?php selected( $value, $opt_value ); ?>>
							<?php echo esc_html( $opt_label ); ?>
						</option>
					<?php endforeach; ?>
				</select>
				<?php if ( $description ) : ?>
					<p class="description"><?php echo esc_html( $description ); ?></p>
				<?php endif; ?>
			</td>
		</tr>
		<?php
	}

	/**
	 * Render a numeric input table row.
	 *
	 * @param string $key         Setting key.
	 * @param string $label       Row label.
	 * @param int    $min         Minimum value.
	 * @param int    $max         Maximum value.
	 * @param string $description Field description.
	 * @param array  $settings    Current settings array.
	 * @return void
	 */
	private function render_number_row( $key, $label, $min, $max, $description, $settings ) {
		$value = isset( $settings[ $key ] ) ? absint( $settings[ $key ] ) : $min;
		?>
		<tr>
			<th scope="row">
				<label for="avgv_<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label>
			</th>
			<td>
				<input type="number"
					id="avgv_<?php echo esc_attr( $key ); ?>"
					name="<?php echo esc_attr( self::OPTION_KEY . '[' . $key . ']' ); ?>"
					value="<?php echo esc_attr( (string) $value ); ?>"
					min="<?php echo esc_attr( (string) $min ); ?>"
					max="<?php echo esc_attr( (string) $max ); ?>"
					class="small-text" />
				<?php if ( $description ) : ?>
					<p class="description"><?php echo esc_html( $description ); ?></p>
				<?php endif; ?>
			</td>
		</tr>
		<?php
	}
}
