<?php
/**
 * Plugin Name:       VariaMedia – Variation Gallery and Video for WooCommerce
 * Plugin URI:        https://example.com/variamedia
 * Description:       Lightweight, secure variation gallery video support and cross-builder compatibility extending WooCommerce's native variation galleries.
 * Version:           0.1.0-alpha
 * Requires at least: 7.0
 * Requires PHP:      7.4
 * WC requires at least: 11.1
 * Author:            VariaMedia
 * Text Domain:       variamedia
 * Domain Path:       /languages
 *
 * @package VariaMedia
 */

declare( strict_types=1 );

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'VARIAMEDIA_VERSION', '0.1.0-alpha' );
define( 'VARIAMEDIA_FILE', __FILE__ );
define( 'VARIAMEDIA_PATH', plugin_dir_path( __FILE__ ) );
define( 'VARIAMEDIA_URL', plugin_dir_url( __FILE__ ) );

require_once VARIAMEDIA_PATH . 'includes/Admin/Settings.php';

if ( is_admin() ) {
	\VariaMedia\Admin\Settings::init();
}

/*
 * Phase 1 & Phase 2 Foundation Stub.
 *
 * Full plugin implementation is intentionally gated pending review and approval
 * of TECHNICAL_AUDIT.md, PROJECT_PLAN.md, and docs/ARCHITECTURE.md.
 */
