<?php
/**
 * Elementor Integration Bootstrap.
 *
 * Registers the Advanced Variation Gallery Elementor widget when Elementor is active
 * and ensures frontend assets are enqueued on Elementor product templates.
 *
 * @package AVGV
 */

namespace AVGV;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Elementor_Integration
 */
class Elementor_Integration {

	/**
	 * Settings instance.
	 *
	 * @var Settings
	 */
	private $settings;

	/**
	 * Frontend controller.
	 *
	 * @var Frontend|null
	 */
	private $frontend;

	/**
	 * Constructor.
	 *
	 * @param Settings      $settings Settings instance.
	 * @param Frontend|null $frontend Frontend controller.
	 */
	public function __construct( Settings $settings, $frontend = null ) {
		$this->settings = $settings;
		$this->frontend = $frontend;
	}

	/**
	 * Whether widget has already been registered.
	 *
	 * @var bool
	 */
	private $widget_registered = false;

	/**
	 * Hook into Elementor if it is loaded.
	 *
	 * @return void
	 */
	public function init() {
		if ( ! $this->settings->is_enabled( 'enabled' ) ) {
			return;
		}

		add_action( 'elementor/widgets/register', array( $this, 'register_widgets' ) );
		if ( defined( 'ELEMENTOR_VERSION' ) && version_compare( ELEMENTOR_VERSION, '3.5.0', '<' ) ) {
			add_action( 'elementor/widgets/widgets_registered', array( $this, 'register_widgets_legacy' ) );
		}
		add_action( 'elementor/frontend/after_register_styles', array( $this, 'register_assets' ), 5 );
		add_action( 'elementor/frontend/after_register_scripts', array( $this, 'register_assets' ), 5 );
		add_action( 'elementor/preview/enqueue_styles', array( $this, 'enqueue_preview_styles' ) );
	}

	/**
	 * Ensure gallery stylesheet is loaded inside Elementor editor preview iframe.
	 *
	 * @return void
	 */
	public function enqueue_preview_styles() {
		$this->register_assets();
		wp_enqueue_style( 'avgv-frontend' );
	}

	/**
	 * Register plugin stylesheet/script handles so Elementor widget dependencies resolve cleanly.
	 *
	 * @return void
	 */
	public function register_assets() {
		wp_register_style(
			'avgv-frontend',
			AVGV_PLUGIN_URL . 'assets/css/frontend.css',
			array(),
			AVGV_VERSION
		);

		wp_register_script(
			'avgv-frontend',
			AVGV_PLUGIN_URL . 'assets/js/frontend.js',
			array( 'jquery' ),
			AVGV_VERSION,
			true
		);
	}

	/**
	 * Register the Advanced Variation Gallery Elementor widget (Elementor 3.5+).
	 *
	 * @param \Elementor\Widgets_Manager $widgets_manager Elementor widgets manager.
	 * @return void
	 */
	public function register_widgets( $widgets_manager ) {
		if ( $this->widget_registered || ! class_exists( '\Elementor\Widget_Base' ) ) {
			return;
		}

		require_once AVGV_PLUGIN_DIR . 'includes/class-elementor-widget.php';

		if ( method_exists( $widgets_manager, 'register' ) ) {
			$widgets_manager->register( new Elementor_Widget() );
			$this->widget_registered = true;
		} elseif ( method_exists( $widgets_manager, 'register_widget_type' ) ) {
			$widgets_manager->register_widget_type( new Elementor_Widget() );
			$this->widget_registered = true;
		}
	}

	/**
	 * Legacy fallback registration for Elementor < 3.5.
	 *
	 * @return void
	 */
	public function register_widgets_legacy() {
		if ( $this->widget_registered || ! class_exists( '\Elementor\Plugin' ) ) {
			return;
		}

		$widgets_manager = \Elementor\Plugin::instance()->widgets_manager;
		if ( $widgets_manager ) {
			$this->register_widgets( $widgets_manager );
		}
	}
}
