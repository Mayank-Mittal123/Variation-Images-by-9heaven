<?php
/**
 * Comprehensive PHP Automated Test Suite for Advanced Variation Gallery & Video.
 *
 * @package AVGV\Tests
 */

require_once __DIR__ . '/bootstrap.php';

$passed = 0;
$failed = 0;

function avgv_assert( $condition, $name, $detail = '' ) {
	global $passed, $failed;
	if ( $condition ) {
		$passed++;
		echo "[PASS] {$name}\n";
	} else {
		$failed++;
		echo "[FAIL] {$name}" . ( $detail ? " — {$detail}" : '' ) . "\n";
	}
}

// =========================================================================
// 1. Missing WooCommerce dependency check
// =========================================================================
avgv_assert(
	false === avgv_is_woocommerce_active(),
	'Missing WooCommerce dependency detected gracefully without fatal error'
);

// =========================================================================
// 2. Plugin activation & default settings (including autoplay disabled)
// =========================================================================
avgv_activate();
$settings = new \AVGV\Settings();
$all      = $settings->get_all( true );
avgv_assert(
	'yes' === $all['enabled'] && 'no' === $all['video_autoplay'] && 'variation_first' === $all['gallery_priority'] && 'no' === $all['delete_data_on_uninstall'],
	'Plugin activation initializes safe defaults (video autoplay disabled, uninstall delete opt-in)'
);

// =========================================================================
// 3. Video Handler: MIME validation & YouTube/Vimeo allowlist security
// =========================================================================
$video_handler = new \AVGV\Video_Handler( $settings );

avgv_assert(
	$video_handler->is_allowed_video_mime( 'video/mp4' )
		&& $video_handler->is_allowed_video_mime( 'video/webm' )
		&& $video_handler->is_allowed_video_mime( 'video/ogg' )
		&& ! $video_handler->is_allowed_video_mime( 'application/x-php' )
		&& ! $video_handler->is_allowed_video_mime( 'text/html' ),
	'Self-hosted video MIME allowlist accepts MP4/WebM/Ogg and rejects executables/HTML'
);

$yt = $video_handler->parse_external_video_url( 'https://youtu.be/dQw4w9WgXcQ' );
$vm = $video_handler->parse_external_video_url( 'https://vimeo.com/123456789' );
avgv_assert(
	is_array( $yt ) && 'youtube' === $yt['provider'] && 'dQw4w9WgXcQ' === $yt['video_id']
		&& is_array( $vm ) && 'vimeo' === $vm['provider'] && '123456789' === $vm['video_id'],
	'YouTube and Vimeo URLs parsed and normalized cleanly'
);

avgv_assert(
	false === $video_handler->parse_external_video_url( '<iframe src="https://evil.com"></iframe>' )
		&& false === $video_handler->parse_external_video_url( 'javascript:alert(1)' )
		&& false === $video_handler->parse_external_video_url( 'https://evil-video.example/watch?v=dQw4w9WgXcQ' ),
	'Arbitrary iframe HTML, javascript: URLs, and non-allowlisted domains rejected'
);

// =========================================================================
// 4. Media Manager: attachment validation, sorting, deduplication, broken skipping
// =========================================================================
$media_manager = new \AVGV\Media_Manager( $video_handler, $settings );

// Register test media attachments.
for ( $i = 101; $i <= 120; $i++ ) {
	avgv_test_register_attachment( $i, 'image/jpeg', "Product Image {$i}" );
}
avgv_test_register_attachment( 201, 'video/mp4', 'Demo Video MP4' );
avgv_test_register_attachment( 202, 'application/x-httpd-php', 'Malicious Script' );

$sanitized_media = $media_manager->sanitize_media_list(
	array(
		array( 'media_type' => 'image', 'attachment_id' => 101 ),
		array( 'media_type' => 'image', 'attachment_id' => 101 ), // duplicate
		array( 'media_type' => 'video', 'attachment_id' => 201, 'poster_attachment_id' => 102 ),
		array( 'media_type' => 'video', 'attachment_id' => 202 ), // invalid MIME
		array( 'media_type' => 'external_video', 'external_video_url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ' ),
	)
);

avgv_assert(
	3 === count( $sanitized_media )
		&& 101 === $sanitized_media[0]['attachment_id']
		&& 201 === $sanitized_media[1]['attachment_id']
		&& 'external_video' === $sanitized_media[2]['media_type'],
	'Media sanitization deduplicates, validates MIME types, and preserves images + videos'
);

// =========================================================================
// 5. Variation Gallery & Attribute Gallery Setup (20-Variation Product: 4 Colors x 5 Sizes)
// =========================================================================
$variation_gallery = new \AVGV\Variation_Gallery( $media_manager, $settings );
$attribute_gallery = new \AVGV\Attribute_Gallery( $media_manager, $settings );
$resolver          = new \AVGV\Gallery_Resolver( $variation_gallery, $attribute_gallery, $media_manager, $settings );

$parent_id = 500;
$colors    = array( 'red', 'blue', 'green', 'black' );
$sizes     = array( 's', 'm', 'l', 'xl', 'xxl' );
$var_ids   = array();

$vid = 600;
foreach ( $colors as $c ) {
	foreach ( $sizes as $s ) {
		$vid++;
		$var_ids[] = $vid;
		$GLOBALS['avgv_test_state']['posts'][ $vid ] = (object) array(
			'ID'          => $vid,
			'post_type'   => 'product_variation',
			'post_parent' => $parent_id,
			'post_status' => 'publish',
		);
		$GLOBALS['avgv_test_state']['products'][ $vid ] = new Mock_WC_Product(
			$vid,
			'variation',
			array(
				'parent_id'  => $parent_id,
				'image_id'   => ( 'black' === $c && 'xxl' === $s ) ? 119 : 0,
				'attributes' => array(
					'pa_color' => $c,
					'pa_size'  => $s,
				),
			)
		);
	}
}

$parent_product = new Mock_WC_Product(
	$parent_id,
	'variable',
	array(
		'image_id'    => 110,
		'gallery_ids' => array( 111, 112 ),
		'children'    => $var_ids,
	)
);
$GLOBALS['avgv_test_state']['products'][ $parent_id ] = $parent_product;

avgv_assert(
	20 === count( $var_ids ),
	'20-variation product (4 Colors x 5 Sizes) fixture initialized'
);

// Save attribute galleries: Red, Blue, Any Color, Material: Cotton, Any Attribute + duplicate Red attempt.
$saved_rules = $attribute_gallery->save_rules(
	$parent_id,
	array(
		array(
			'attribute' => 'pa_color',
			'value'     => 'red',
			'priority'  => 10,
			'media'     => array(
				array( 'media_type' => 'image', 'attachment_id' => 101 ),
				array( 'media_type' => 'video', 'attachment_id' => 201, 'poster_attachment_id' => 102 ),
			),
		),
		array(
			'attribute' => 'pa_color',
			'value'     => 'red', // Duplicate rule should be skipped!
			'priority'  => 5,
			'media'     => array( array( 'media_type' => 'image', 'attachment_id' => 109 ) ),
		),
		array(
			'attribute' => 'pa_color',
			'value'     => 'blue',
			'priority'  => 10,
			'media'     => array( array( 'media_type' => 'image', 'attachment_id' => 103 ) ),
		),
		array(
			'attribute' => 'pa_color',
			'value'     => \AVGV\Attribute_Gallery::WILDCARD_VALUE,
			'priority'  => 10,
			'media'     => array( array( 'media_type' => 'image', 'attachment_id' => 104 ) ),
		),
		array(
			'attribute' => 'material', // Custom attribute
			'value'     => 'Cotton',
			'priority'  => 5, // Higher priority than Color (10)
			'media'     => array( array( 'media_type' => 'image', 'attachment_id' => 105 ) ),
		),
		array(
			'attribute' => \AVGV\Attribute_Gallery::ANY_ATTRIBUTE_KEY,
			'value'     => \AVGV\Attribute_Gallery::WILDCARD_VALUE,
			'priority'  => 20,
			'media'     => array( array( 'media_type' => 'image', 'attachment_id' => 106 ) ),
		),
	)
);

avgv_assert(
	5 === count( $saved_rules ),
	'Attribute gallery saving deduplicates duplicate rules and supports global + custom + wildcard rules'
);

// =========================================================================
// 6. Exact Attribute Matching across all 5 sizes (and partial selection)
// =========================================================================
$res_red_partial = $resolver->resolve( $parent_product, 0, array( 'attribute_pa_color' => 'red', 'attribute_pa_size' => '' ) );
$res_red_s       = $resolver->resolve( $parent_product, 601, array( 'attribute_pa_color' => 'red', 'attribute_pa_size' => 's' ) );
$res_red_xl      = $resolver->resolve( $parent_product, 604, array( 'attribute_pa_color' => 'red', 'attribute_pa_size' => 'xl' ) );

avgv_assert(
	'exact_attribute' === $res_red_partial['source']
		&& 101 === $res_red_partial['items'][0]['attachment_id']
		&& 'video' === $res_red_partial['items'][1]['media_type']
		&& $res_red_s['items'][0]['attachment_id'] === $res_red_xl['items'][0]['attachment_id'],
	'Exact attribute gallery works on partial selection and identically across all sizes'
);

// =========================================================================
// 7. Any Color Wildcard Matching & Unselected Attribute Non-Matching
// =========================================================================
$res_green = $resolver->resolve( $parent_product, 611, array( 'attribute_pa_color' => 'green', 'attribute_pa_size' => 's' ) );
avgv_assert(
	'wildcard_attribute' === $res_green['source'] && 104 === $res_green['items'][0]['attachment_id'],
	'Any Color wildcard matches Green when no exact Green gallery exists'
);

// Selecting ONLY Size=M (Color is unselected!) must NOT match Any Color; it should fall through to Any Attribute (106).
$res_only_size = $resolver->resolve( $parent_product, 0, array( 'attribute_pa_color' => '', 'attribute_pa_size' => 'm' ) );
avgv_assert(
	'any_attribute' === $res_only_size['source'] && 106 === $res_only_size['items'][0]['attachment_id'],
	'Unselected Color does NOT trigger Any Color wildcard; falls through to Any Attribute'
);

// =========================================================================
// 8. Conflicting Exact Attribute Rules Resolved by Priority
// =========================================================================
$res_conflict = $resolver->resolve( $parent_product, 0, array( 'attribute_pa_color' => 'red', 'attribute_material' => 'Cotton' ) );
avgv_assert(
	'exact_attribute' === $res_conflict['source'] && 105 === $res_conflict['items'][0]['attachment_id'],
	'Conflicting exact attribute rules resolved by lower priority number (Material: Cotton [5] beats Color: Red [10])'
);

// =========================================================================
// 9. Individual Variation Gallery & Configurable Priority (variation_first vs attribute_first)
// =========================================================================
$variation_gallery->save_gallery_data(
	601, // Red + S
	array(
		array( 'media_type' => 'image', 'attachment_id' => 115 ),
		array( 'media_type' => 'image', 'attachment_id' => 110 ), // overlaps parent featured image for append dedup test
	)
);

$res_var_first = $resolver->resolve( $parent_product, 601, array( 'attribute_pa_color' => 'red', 'attribute_pa_size' => 's' ) );
avgv_assert(
	'variation' === $res_var_first['source'] && 115 === $res_var_first['items'][0]['attachment_id'],
	'Variation Gallery First takes priority over exact attribute gallery'
);

// Switch product-level priority override to attribute_first.
update_post_meta( $parent_id, \AVGV\Settings::PRODUCT_PRIORITY_META, 'attribute_first' );
$res_attr_first = $resolver->resolve( $parent_product, 601, array( 'attribute_pa_color' => 'red', 'attribute_pa_size' => 's' ) );
avgv_assert(
	'exact_attribute' === $res_attr_first['source'] && 101 === $res_attr_first['items'][0]['attachment_id'],
	'Attribute Gallery First override takes priority over individual variation gallery'
);
delete_post_meta( $parent_id, \AVGV\Settings::PRODUCT_PRIORITY_META );

// =========================================================================
// 10. Append Gallery Mode with Automatic Deduplication
// =========================================================================
update_post_meta( $parent_id, \AVGV\Settings::PRODUCT_SETTINGS_META, array( 'display_mode' => 'append' ) );
$res_append = $resolver->resolve( $parent_product, 601, array( 'attribute_pa_color' => 'red', 'attribute_pa_size' => 's' ) );
$append_ids = array_column( $res_append['items'], 'attachment_id' );
avgv_assert(
	$append_ids === array( 115, 110, 111, 112 ),
	'Append Gallery mode merges parent gallery after variation gallery and removes duplicate attachment 110'
);
delete_post_meta( $parent_id, \AVGV\Settings::PRODUCT_SETTINGS_META );

// =========================================================================
// 11. Deleted Attachment Skipping & Fallback Hierarchy
// =========================================================================
// Assign attachment 118 to variation 620 (Black + XXL, which has native image 119), then delete 118.
$variation_gallery->save_gallery_data( 620, array( array( 'media_type' => 'image', 'attachment_id' => 118 ) ) );
avgv_test_delete_attachment( 118 );
// Clear attribute rules temporarily to test native variation image fallback (Tier 5 -> Tier 6 -> Tier 7).
$attribute_gallery->save_rules( $parent_id, array() );

$res_fallback_var = $resolver->resolve( $parent_product, 620, array( 'attribute_pa_color' => 'black', 'attribute_pa_size' => 'xxl' ) );
avgv_assert(
	'native_variation_image' === $res_fallback_var['source'] && 119 === $res_fallback_var['items'][0]['attachment_id'],
	'Deleted variation gallery attachment skipped; falls back to Native WooCommerce Variation Featured Image'
);

// Variation 619 has no custom gallery and no native image -> falls back to Parent Product Gallery (Tier 6).
$res_fallback_parent = $resolver->resolve( $parent_product, 619, array( 'attribute_pa_color' => 'black', 'attribute_pa_size' => 'xl' ) );
avgv_assert(
	'parent_product_gallery' === $res_fallback_parent['source'] && 110 === $res_fallback_parent['items'][0]['attachment_id'],
	'Falls back to Parent Product Featured Image and Gallery when variation has no image'
);

// Product with no images at all -> falls back to WooCommerce Placeholder (Tier 7).
$empty_product = new Mock_WC_Product( 501, 'variable', array() );
$res_fallback_ph = $resolver->resolve( $empty_product, 0, array() );
avgv_assert(
	'placeholder' === $res_fallback_ph['source'] && ! empty( $res_fallback_ph['items'][0]['is_placeholder'] ),
	'Falls back to WooCommerce Placeholder Image when no valid images exist'
);

// =========================================================================
// 12. Security: Unauthorized Variation Gallery Edit Blocked
// =========================================================================
$GLOBALS['avgv_test_state']['caps']['edit_post'] = false;
$_POST['avgv_variation_gallery'][602]            = wp_json_encode( array( array( 'media_type' => 'image', 'attachment_id' => 101 ) ) );
$_POST['avgv_variation_gallery_nonce'][602]      = wp_create_nonce( 'avgv_save_variation_602' );
$variation_gallery->save_variation_gallery( 602, 0 );
avgv_assert(
	empty( $variation_gallery->get_gallery( 602 ) ),
	'Unauthorized user without edit_post capability cannot save variation gallery'
);

// Restore capability, test invalid nonce.
$GLOBALS['avgv_test_state']['caps']['edit_post'] = true;
$_POST['avgv_variation_gallery_nonce'][602]      = 'invalid_nonce';
$variation_gallery->save_variation_gallery( 602, 0 );
avgv_assert(
	empty( $variation_gallery->get_gallery( 602 ) ),
	'Request with invalid CSRF nonce cannot save variation gallery'
);

// Test parent ownership mismatch.
$_POST['avgv_variation_gallery_nonce'][602] = wp_create_nonce( 'avgv_save_variation_602' );
$_POST['product_id']                        = 9999; // wrong parent
$variation_gallery->save_variation_gallery( 602, 0 );
avgv_assert(
	empty( $variation_gallery->get_gallery( 602 ) ),
	'Variation save with mismatched parent product ID is rejected'
);

// Valid authorized save succeeds.
$_POST['product_id'] = $parent_id;
$variation_gallery->save_variation_gallery( 602, 0 );
avgv_assert(
	1 === count( $variation_gallery->get_gallery( 602 ) ),
	'Authorized variation save with valid nonce and matching parent succeeds'
);
$_POST = array();

// =========================================================================
// 13. Deactivation & Uninstallation Behavior
// =========================================================================
avgv_deactivate();
avgv_assert(
	! empty( $variation_gallery->get_gallery( 602 ) ) && is_array( get_option( 'avgv_settings' ) ),
	'Deactivation preserves saved gallery metadata and settings'
);

// Uninstall with delete_data_on_uninstall = 'no' preserves data.
define( 'WP_UNINSTALL_PLUGIN', true );
require dirname( __DIR__ ) . '/uninstall.php';
avgv_assert(
	! empty( $variation_gallery->get_gallery( 602 ) ) && is_array( get_option( 'avgv_settings' ) ),
	'Uninstall preserves plugin data when Delete Plugin Data on Uninstall is disabled'
);

// Enable delete_data_on_uninstall = 'yes' and run uninstall helper.
$opts                             = get_option( 'avgv_settings' );
$opts['delete_data_on_uninstall'] = 'yes';
update_option( 'avgv_settings', $opts );
avgv_uninstall_single_site();
avgv_assert(
	false === get_option( 'avgv_settings', false ) && empty( get_post_meta( 602, \AVGV\Variation_Gallery::META_KEY, true ) ),
	'Uninstall removes options and metadata when Delete Plugin Data on Uninstall is enabled'
);

echo "\nPHP Tests Summary: {$passed} passed, {$failed} failed.\n";
exit( $failed > 0 ? 1 : 0 );
