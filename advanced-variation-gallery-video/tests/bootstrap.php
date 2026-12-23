<?php
/**
 * Standalone WordPress & WooCommerce test shim for AVGV automated tests.
 *
 * @package AVGV\Tests
 */

define( 'ABSPATH', dirname( __DIR__ ) . '/' );

$GLOBALS['avgv_test_state'] = array(
	'options'      => array(),
	'post_meta'    => array(),
	'posts'        => array(),
	'products'     => array(),
	'caps'         => array(
		'manage_woocommerce' => true,
		'edit_products'      => true,
		'edit_post'          => true,
		'activate_plugins'   => true,
	),
	'valid_nonces' => array(),
	'actions'      => array(),
	'filters'      => array(),
	'multisite'    => false,
);

function plugin_basename( $file ) {
	return 'advanced-variation-gallery-video/' . basename( $file );
}
function plugin_dir_path( $file ) {
	return rtrim( dirname( $file ), '/' ) . '/';
}
function plugin_dir_url( $file ) {
	return 'https://example.test/wp-content/plugins/advanced-variation-gallery-video/';
}
function add_action( $tag, $cb, $prio = 10, $args = 1 ) {
	$GLOBALS['avgv_test_state']['actions'][ $tag ][] = $cb;
}
function do_action( $tag, ...$args ) {
	$GLOBALS['avgv_test_state']['fired_actions'][] = $tag;
}
function add_filter( $tag, $cb, $prio = 10, $args = 1 ) {
	$GLOBALS['avgv_test_state']['filters'][ $tag ][] = $cb;
}
function apply_filters( $tag, $val, ...$args ) {
	return $val;
}
function register_activation_hook( $file, $cb ) {}
function register_deactivation_hook( $file, $cb ) {}
function load_plugin_textdomain( $domain, $dep, $path ) {}
function is_admin() { return false; }
function wp_doing_ajax() { return false; }
function is_multisite() { return ! empty( $GLOBALS['avgv_test_state']['multisite'] ); }
function __( $text, $domain = 'default' ) { return $text; }
function esc_html__( $text, $domain = 'default' ) { return $text; }
function esc_html( $text ) { return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' ); }
function esc_attr( $text ) { return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' ); }
function esc_url( $url ) { return (string) $url; }
function absint( $val ) { return abs( (int) $val ); }
function wp_unslash( $val ) { return $val; }
function sanitize_key( $key ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $key ) ); }
function sanitize_text_field( $str ) { return trim( strip_tags( (string) $str ) ); }
function sanitize_title( $str ) {
	$str = strtolower( trim( (string) $str ) );
	$str = preg_replace( '/[^a-z0-9_\-]+/', '-', $str );
	return trim( $str, '-' );
}
function wp_parse_args( $args, $defaults = array() ) {
	return array_merge( $defaults, is_array( $args ) ? $args : array() );
}
function wp_parse_url( $url ) { return parse_url( $url ); }
function wp_json_encode( $data ) { return json_encode( $data ); }
function add_query_arg( $params, $url ) {
	$sep = ( false === strpos( $url, '?' ) ) ? '?' : '&';
	return $url . $sep . http_build_query( $params );
}
function get_option( $key, $default = false ) {
	return array_key_exists( $key, $GLOBALS['avgv_test_state']['options'] )
		? $GLOBALS['avgv_test_state']['options'][ $key ]
		: $default;
}
function add_option( $key, $val ) {
	if ( ! array_key_exists( $key, $GLOBALS['avgv_test_state']['options'] ) ) {
		$GLOBALS['avgv_test_state']['options'][ $key ] = $val;
	}
	return true;
}
function update_option( $key, $val ) {
	$GLOBALS['avgv_test_state']['options'][ $key ] = $val;
	return true;
}
function delete_option( $key ) {
	unset( $GLOBALS['avgv_test_state']['options'][ $key ] );
	return true;
}
function get_post_meta( $post_id, $key = '', $single = false ) {
	$val = $GLOBALS['avgv_test_state']['post_meta'][ $post_id ][ $key ] ?? ( $single ? '' : array() );
	return $val;
}
function update_post_meta( $post_id, $key, $val ) {
	$GLOBALS['avgv_test_state']['post_meta'][ $post_id ][ $key ] = $val;
	return true;
}
function delete_post_meta( $post_id, $key ) {
	unset( $GLOBALS['avgv_test_state']['post_meta'][ $post_id ][ $key ] );
	return true;
}
function delete_post_meta_by_key( $meta_key ) {
	foreach ( $GLOBALS['avgv_test_state']['post_meta'] as $pid => &$metas ) {
		unset( $metas[ $meta_key ] );
	}
	return true;
}
function get_post( $post_id ) {
	return $GLOBALS['avgv_test_state']['posts'][ $post_id ] ?? null;
}
function get_post_status( $post_id ) {
	$p = get_post( $post_id );
	return $p ? ( $p->post_status ?? 'publish' ) : false;
}
function get_post_mime_type( $post_id ) {
	$p = get_post( $post_id );
	return $p ? ( $p->post_mime_type ?? '' ) : false;
}
function get_the_title( $post_id ) {
	$p = get_post( $post_id );
	return $p ? ( $p->post_title ?? '' ) : '';
}
function get_post_thumbnail_id( $post_id ) {
	return (int) get_post_meta( $post_id, '_thumbnail_id', true );
}
function wp_get_attachment_image_src( $att_id, $size = 'full' ) {
	$p = get_post( $att_id );
	if ( ! $p || 'attachment' !== $p->post_type ) {
		return false;
	}
	return array( "https://example.test/uploads/att-{$att_id}-{$size}.jpg", 800, 800, false );
}
function wp_get_attachment_url( $att_id ) {
	$p = get_post( $att_id );
	if ( ! $p || 'attachment' !== $p->post_type ) {
		return false;
	}
	return "https://example.test/uploads/att-{$att_id}.mp4";
}
function wp_get_attachment_image_srcset( $att_id, $size = 'full' ) {
	return "https://example.test/uploads/att-{$att_id}-400.jpg 400w, https://example.test/uploads/att-{$att_id}-800.jpg 800w";
}
function wp_get_attachment_image_sizes( $att_id, $size = 'full' ) {
	return '(max-width: 800px) 100vw, 800px';
}
function wp_get_attachment_caption( $att_id ) {
	return '';
}
function wc_placeholder_img_src( $size = 'woocommerce_single' ) {
	return "https://example.test/uploads/woocommerce-placeholder-{$size}.png";
}
function current_user_can( $cap, ...$args ) {
	return ! empty( $GLOBALS['avgv_test_state']['caps'][ $cap ] );
}
function wp_create_nonce( $action ) {
	$token = 'nonce_' . md5( $action );
	$GLOBALS['avgv_test_state']['valid_nonces'][ $action ] = $token;
	return $token;
}
function wp_verify_nonce( $nonce, $action ) {
	return isset( $GLOBALS['avgv_test_state']['valid_nonces'][ $action ] )
		&& hash_equals( $GLOBALS['avgv_test_state']['valid_nonces'][ $action ], (string) $nonce );
}

/**
 * Mock WooCommerce Product/Variation class supporting CRUD meta methods.
 */
class Mock_WC_Product {
	public $id;
	public $type;
	public $parent_id;
	public $image_id;
	public $gallery_ids;
	public $attributes;
	public $children;

	public function __construct( $id, $type = 'variable', $args = array() ) {
		$this->id          = $id;
		$this->type        = $type;
		$this->parent_id   = $args['parent_id'] ?? 0;
		$this->image_id    = $args['image_id'] ?? 0;
		$this->gallery_ids = $args['gallery_ids'] ?? array();
		$this->attributes  = $args['attributes'] ?? array();
		$this->children    = $args['children'] ?? array();
	}
	public function get_id() { return $this->id; }
	public function get_parent_id() { return $this->parent_id; }
	public function is_type( $t ) { return $this->type === $t; }
	public function get_image_id() { return $this->image_id; }
	public function get_gallery_image_ids() { return $this->gallery_ids; }
	public function get_attributes() { return $this->attributes; }
	public function get_children() { return $this->children; }
	public function get_meta( $key, $single = true ) {
		return get_post_meta( $this->id, $key, $single );
	}
	public function update_meta_data( $key, $val ) {
		update_post_meta( $this->id, $key, $val );
	}
	public function delete_meta_data( $key ) {
		delete_post_meta( $this->id, $key );
	}
	public function save_meta_data() {}
}

function wc_get_product( $id ) {
	return $GLOBALS['avgv_test_state']['products'][ $id ] ?? null;
}

function avgv_test_register_attachment( $id, $mime = 'image/jpeg', $title = '' ) {
	$GLOBALS['avgv_test_state']['posts'][ $id ] = (object) array(
		'ID'             => $id,
		'post_type'      => 'attachment',
		'post_mime_type' => $mime,
		'post_title'     => $title ? $title : "Attachment {$id}",
		'post_status'    => 'inherit',
	);
}

function avgv_test_delete_attachment( $id ) {
	unset( $GLOBALS['avgv_test_state']['posts'][ $id ] );
}

require_once dirname( __DIR__ ) . '/advanced-variation-gallery-video.php';
require_once dirname( __DIR__ ) . '/includes/class-settings.php';
require_once dirname( __DIR__ ) . '/includes/class-video-handler.php';
require_once dirname( __DIR__ ) . '/includes/class-media-manager.php';
require_once dirname( __DIR__ ) . '/includes/class-variation-gallery.php';
require_once dirname( __DIR__ ) . '/includes/class-attribute-gallery.php';
require_once dirname( __DIR__ ) . '/includes/class-gallery-resolver.php';
require_once dirname( __DIR__ ) . '/includes/class-admin.php';
require_once dirname( __DIR__ ) . '/includes/class-frontend.php';
