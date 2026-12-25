<?php
/**
 * Uninstall handler for Advanced Variation Gallery & Video.
 *
 * Deletes plugin options and product/variation metadata only when the
 * administrator has explicitly enabled "Delete Plugin Data on Uninstall".
 *
 * @package AVGV
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Clean up plugin data for the current blog.
 */
function avgv_uninstall_single_site() {
	$settings = get_option( 'avgv_settings', array() );

	if ( ! is_array( $settings ) || empty( $settings['delete_data_on_uninstall'] ) || 'yes' !== $settings['delete_data_on_uninstall'] ) {
		return;
	}

	delete_option( 'avgv_settings' );
	delete_option( 'avgv_version' );

	$meta_keys = array(
		'_avgv_variation_gallery',
		'_avgv_attribute_galleries',
		'_avgv_gallery_priority',
		'_avgv_product_settings',
	);

	foreach ( $meta_keys as $meta_key ) {
		delete_post_meta_by_key( $meta_key );
	}
}

if ( is_multisite() ) {
	$site_ids = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);
	foreach ( $site_ids as $site_id ) {
		switch_to_blog( (int) $site_id );
		try {
			avgv_uninstall_single_site();
		} finally {
			restore_current_blog();
			if ( function_exists( 'wp_cache_flush_runtime' ) ) {
				wp_cache_flush_runtime();
			}
		}
	}
} else {
	avgv_uninstall_single_site();
}
