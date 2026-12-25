<?php
/**
 * Admin Controller for asset enqueuing, plugin links, and admin AJAX actions.
 *
 * @package AVGV
 */

namespace AVGV;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Admin
 *
 * Conditionally loads admin assets only on product edit and settings screens
 * and handles secure admin AJAX helpers.
 */
class Admin {

	/**
	 * Settings instance.
	 *
	 * @var Settings
	 */
	private $settings;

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
	 * Constructor.
	 *
	 * @param Settings          $settings          Settings instance.
	 * @param Variation_Gallery $variation_gallery Variation gallery manager.
	 * @param Attribute_Gallery $attribute_gallery Attribute gallery manager.
	 * @param Media_Manager     $media_manager     Media manager.
	 */
	public function __construct(
		Settings $settings,
		Variation_Gallery $variation_gallery,
		Attribute_Gallery $attribute_gallery,
		Media_Manager $media_manager
	) {
		$this->settings          = $settings;
		$this->variation_gallery = $variation_gallery;
		$this->attribute_gallery = $attribute_gallery;
		$this->media_manager     = $media_manager;
	}

	/**
	 * Register admin hooks.
	 *
	 * @return void
	 */
	public function init() {
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_filter( 'plugin_action_links_' . AVGV_PLUGIN_BASENAME, array( $this, 'add_plugin_action_links' ) );
		add_action( 'wp_ajax_avgv_validate_external_video', array( $this, 'ajax_validate_external_video' ) );
	}

	/**
	 * Add a Settings link on the WordPress Plugins list page.
	 *
	 * @param array $links Existing action links.
	 * @return array
	 */
	public function add_plugin_action_links( $links ) {
		$settings_url  = admin_url( 'admin.php?page=avgv-settings' );
		$settings_link = '<a href="' . esc_url( $settings_url ) . '">' . esc_html__( 'Settings', 'avgv' ) . '</a>';
		array_unshift( $links, $settings_link );
		return $links;
	}

	/**
	 * Conditionally enqueue admin CSS and JS only on product edit and plugin settings screens.
	 *
	 * @param string $hook_suffix Current admin page hook suffix.
	 * @return void
	 */
	public function enqueue_assets( $hook_suffix ) {
		$is_settings_page = ( 'woocommerce_page_avgv-settings' === $hook_suffix );
		$is_product_edit  = false;

		if ( in_array( $hook_suffix, array( 'post.php', 'post-new.php' ), true ) ) {
			$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
			if ( $screen && 'product' === $screen->post_type ) {
				$is_product_edit = true;
			}
		}

		if ( ! $is_settings_page && ! $is_product_edit ) {
			return;
		}

		wp_enqueue_style(
			'avgv-admin',
			AVGV_PLUGIN_URL . 'assets/css/admin.css',
			array(),
			AVGV_VERSION
		);

		$deps = array( 'jquery' );
		if ( $is_product_edit ) {
			wp_enqueue_media();
			$deps[] = 'jquery-ui-sortable';
		}

		wp_enqueue_script(
			'avgv-admin',
			AVGV_PLUGIN_URL . 'assets/js/admin.js',
			$deps,
			AVGV_VERSION,
			true
		);

		wp_localize_script(
			'avgv-admin',
			'avgvAdminData',
			array(
				'ajaxUrl'         => admin_url( 'admin-ajax.php' ),
				'nonce'           => wp_create_nonce( 'avgv_admin_nonce' ),
				'wildcardValue'   => Attribute_Gallery::WILDCARD_VALUE,
				'anyAttributeKey' => Attribute_Gallery::ANY_ATTRIBUTE_KEY,
				'allowedImages'   => Media_Manager::ALLOWED_IMAGE_MIMES,
				'allowedVideos'   => Video_Handler::ALLOWED_VIDEO_MIMES,
				'i18n'            => array(
					'selectImages'        => __( 'Select Gallery Images', 'avgv' ),
					'addImages'           => __( 'Add Images', 'avgv' ),
					'selectVideos'        => __( 'Select Gallery Videos (MP4, WebM, Ogg)', 'avgv' ),
					'addVideos'           => __( 'Add Videos', 'avgv' ),
					'selectPoster'        => __( 'Select Video Poster Image', 'avgv' ),
					'usePoster'           => __( 'Use as Poster', 'avgv' ),
					'replaceImage'        => __( 'Replace Gallery Image', 'avgv' ),
					'useImage'            => __( 'Use Image', 'avgv' ),
					'enterExternalUrl'    => __( 'Enter a valid YouTube or Vimeo video URL:', 'avgv' ),
					'invalidExternalUrl'  => __( 'Invalid video URL. Only standard YouTube and Vimeo URLs are allowed.', 'avgv' ),
					'duplicateMedia'      => __( 'Duplicate media items were skipped.', 'avgv' ),
					'unsupportedFormat'   => __( 'Some selected files have unsupported formats and were skipped.', 'avgv' ),
					'confirmRemoveAll'    => __( 'Remove all media items from this gallery?', 'avgv' ),
					'confirmDeleteRule'   => __( 'Delete this attribute gallery rule?', 'avgv' ),
					'selectAttrFirst'     => __( 'Please select an attribute and value first.', 'avgv' ),
					'duplicateRule'       => __( 'A gallery rule for this attribute and value already exists.', 'avgv' ),
					'anyAttributeLabel'   => __( 'Any Attribute', 'avgv' ),
					'anyValuePrefix'      => __( 'Any', 'avgv' ),
					'priorityLabel'       => __( 'Priority', 'avgv' ),
					'deleteRule'          => __( 'Delete Gallery', 'avgv' ),
					'addExternalVideo'    => __( 'Add External Video', 'avgv' ),
					'removeAll'           => __( 'Remove All', 'avgv' ),
					'noMediaYet'          => __( 'No media assigned yet.', 'avgv' ),
					'setPosterTitle'      => __( 'Set Video Poster Thumbnail', 'avgv' ),
					'replaceImageTitle'   => __( 'Replace Image', 'avgv' ),
					'removeMediaTitle'    => __( 'Remove Media', 'avgv' ),
					'selectValueOption'   => __( 'Select Value...', 'avgv' ),
				),
			)
		);
	}

	/**
	 * AJAX handler to validate a YouTube or Vimeo URL against the provider allowlist.
	 *
	 * @return void
	 */
	public function ajax_validate_external_video() {
		check_ajax_referer( 'avgv_admin_nonce', 'nonce' );

		if ( ! current_user_can( 'edit_products' ) ) {
			wp_send_json_error(
				array( 'message' => __( 'You do not have permission to perform this action.', 'avgv' ) ),
				403
			);
		}

		$raw_url = isset( $_POST['url'] ) && is_string( $_POST['url'] ) ? sanitize_text_field( wp_unslash( $_POST['url'] ) ) : '';
		$plugin  = Plugin::instance();
		$handler = ( $plugin && $plugin->video_handler ) ? $plugin->video_handler : new Video_Handler( $this->settings );
		$parsed  = $handler->parse_external_video_url( $raw_url );

		if ( ! $parsed ) {
			wp_send_json_error(
				array( 'message' => __( 'Invalid video URL. Only YouTube and Vimeo URLs are supported.', 'avgv' ) ),
				400
			);
		}

		wp_send_json_success( $parsed );
	}
}
