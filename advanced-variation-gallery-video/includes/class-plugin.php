<?php
/**
 * Main Plugin Coordinator.
 *
 * @package AVGV
 */

namespace AVGV;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Plugin
 *
 * Loads and wires all plugin modules.
 */
class Plugin {

	/**
	 * Singleton instance.
	 *
	 * @var Plugin|null
	 */
	private static $instance = null;

	/**
	 * Settings module.
	 *
	 * @var Settings
	 */
	public $settings;

	/**
	 * Video handler module.
	 *
	 * @var Video_Handler
	 */
	public $video_handler;

	/**
	 * Media manager module.
	 *
	 * @var Media_Manager
	 */
	public $media_manager;

	/**
	 * Variation gallery module.
	 *
	 * @var Variation_Gallery
	 */
	public $variation_gallery;

	/**
	 * Attribute gallery module.
	 *
	 * @var Attribute_Gallery
	 */
	public $attribute_gallery;

	/**
	 * Gallery resolver module.
	 *
	 * @var Gallery_Resolver
	 */
	public $gallery_resolver;

	/**
	 * Admin module.
	 *
	 * @var Admin
	 */
	public $admin;

	/**
	 * Frontend module.
	 *
	 * @var Frontend
	 */
	public $frontend;

	/**
	 * Elementor integration module.
	 *
	 * @var Elementor_Integration|null
	 */
	public $elementor = null;

	/**
	 * Whether init() has already run.
	 *
	 * @var bool
	 */
	private $initialized = false;

	/**
	 * Get singleton instance.
	 *
	 * @return Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Private constructor.
	 */
	private function __construct() {}

	/**
	 * Initialize plugin modules.
	 *
	 * @return void
	 */
	public function init() {
		if ( $this->initialized ) {
			return;
		}
		$this->initialized = true;

		$this->load_dependencies();

		$this->settings          = new Settings();
		$this->video_handler     = new Video_Handler( $this->settings );
		$this->media_manager     = new Media_Manager( $this->video_handler, $this->settings );
		$this->variation_gallery = new Variation_Gallery( $this->media_manager, $this->settings );
		$this->attribute_gallery = new Attribute_Gallery( $this->media_manager, $this->settings );
		$this->gallery_resolver  = new Gallery_Resolver(
			$this->variation_gallery,
			$this->attribute_gallery,
			$this->media_manager,
			$this->settings
		);

		$this->settings->init();
		$this->variation_gallery->init();
		$this->attribute_gallery->init();

		if ( is_admin() ) {
			$this->admin = new Admin(
				$this->settings,
				$this->variation_gallery,
				$this->attribute_gallery,
				$this->media_manager
			);
			$this->admin->init();
		}

		if ( ! is_admin() || wp_doing_ajax() ) {
			$this->frontend = new Frontend(
				$this->settings,
				$this->gallery_resolver,
				$this->media_manager,
				$this->video_handler
			);
			$this->frontend->init();
		}

		$this->elementor = new Elementor_Integration( $this->settings, $this->frontend );
		$this->elementor->init();

		/**
		 * Fires after all Advanced Variation Gallery & Video modules are initialized.
		 *
		 * @param Plugin $plugin Main plugin instance.
		 */
		do_action( 'avgv_init', $this );
	}

	/**
	 * Require plugin class files.
	 *
	 * @return void
	 */
	private function load_dependencies() {
		$dir = AVGV_PLUGIN_DIR . 'includes/';

		require_once $dir . 'class-settings.php';
		require_once $dir . 'class-video-handler.php';
		require_once $dir . 'class-media-manager.php';
		require_once $dir . 'class-variation-gallery.php';
		require_once $dir . 'class-attribute-gallery.php';
		require_once $dir . 'class-gallery-resolver.php';
		require_once $dir . 'class-admin.php';
		require_once $dir . 'class-frontend.php';
		require_once $dir . 'class-elementor.php';
	}
}
