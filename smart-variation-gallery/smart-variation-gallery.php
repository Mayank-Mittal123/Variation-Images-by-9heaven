<?php
/**
 * Plugin Name:       Smart Variation Gallery
 * Description:       Lightweight, secure, performance-optimized WooCommerce plugin for managing variation images, videos, and product-specific attribute galleries with wildcard and fallback support.
 * Version:           1.3.4
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * WC requires at least: 6.0
 * WC tested up to:   9.6
 * Author:            9heaven
 * Author URI:        https://www.9heaven.in/
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       avgv
 * Domain Path:       /languages
 *
 * @package AVGV
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'AVGV_VERSION', '1.3.4' );
define( 'AVGV_PLUGIN_FILE', __FILE__ );
define( 'AVGV_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );
define( 'AVGV_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'AVGV_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'AVGV_MIN_PHP', '7.4' );
define( 'AVGV_MIN_WP', '5.8' );
define( 'AVGV_MIN_WC', '6.0' );

/**
 * Declare WooCommerce High-Performance Order Storage (HPOS) compatibility.
 */
add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility(
				'custom_order_tables',
				AVGV_PLUGIN_FILE,
				true
			);
		}
	}
);

/**
 * Plugin activation hook.
 */
function avgv_activate() {
	if ( version_compare( PHP_VERSION, AVGV_MIN_PHP, '<' ) ) {
		deactivate_plugins( AVGV_PLUGIN_BASENAME );
		wp_die(
			sprintf(
				/* translators: %s: Minimum required PHP version. */
				esc_html__( 'Advanced Variation Gallery & Video requires PHP %s or higher.', 'avgv' ),
				esc_html( AVGV_MIN_PHP )
			)
		);
	}

	require_once AVGV_PLUGIN_DIR . 'includes/class-settings.php';
	\AVGV\Settings::ensure_defaults();
	update_option( 'avgv_version', AVGV_VERSION );

	/**
	 * Fires after Advanced Variation Gallery & Video is activated.
	 */
	do_action( 'avgv_activated' );
}
register_activation_hook( __FILE__, 'avgv_activate' );

/**
 * Plugin deactivation hook.
 *
 * Restores native WooCommerce gallery rendering while preserving saved metadata.
 */
function avgv_deactivate() {
	/**
	 * Fires when Advanced Variation Gallery & Video is deactivated.
	 */
	do_action( 'avgv_deactivated' );
}
register_deactivation_hook( __FILE__, 'avgv_deactivate' );

/**
 * Display admin notice when WooCommerce is inactive or below minimum version.
 */
function avgv_woocommerce_missing_notice() {
	if ( ! current_user_can( 'activate_plugins' ) ) {
		return;
	}
	?>
	<div class="notice notice-error">
		<p>
			<?php
			printf(
				/* translators: %s: Minimum required WooCommerce version. */
				esc_html__( 'Smart Variation Gallery requires WooCommerce %s or higher to be installed and active.', 'avgv' ),
				esc_html( AVGV_MIN_WC )
			);
			?>
		</p>
	</div>
	<?php
}

/**
 * Check if WooCommerce is active and meets the minimum version requirement.
 *
 * @return bool
 */
function avgv_is_woocommerce_active() {
	if ( ! class_exists( 'WooCommerce' ) ) {
		return false;
	}

	if ( defined( 'WC_VERSION' ) && version_compare( WC_VERSION, AVGV_MIN_WC, '<' ) ) {
		return false;
	}

	return true;
}

/**
 * Load plugin translations on init (WordPress 6.7+ compliant).
 */
function avgv_load_textdomain() {
	load_plugin_textdomain( 'avgv', false, dirname( AVGV_PLUGIN_BASENAME ) . '/languages' );
}
add_action( 'init', 'avgv_load_textdomain' );

/**
 * Bootstrap the plugin after all plugins have loaded.
 */
function avgv_init_plugin() {
	if ( ! avgv_is_woocommerce_active() ) {
		add_action( 'admin_notices', 'avgv_woocommerce_missing_notice' );
		return;
	}

	require_once AVGV_PLUGIN_DIR . 'includes/class-plugin.php';
	\AVGV\Plugin::instance()->init();
}
add_action( 'plugins_loaded', 'avgv_init_plugin', 20 );
