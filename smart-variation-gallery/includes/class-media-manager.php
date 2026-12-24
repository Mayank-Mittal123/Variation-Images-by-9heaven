<?php
/**
 * Media Manager for sanitizing, validating, and hydrating gallery media records.
 *
 * @package AVGV
 */

namespace AVGV;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Media_Manager
 *
 * Handles structured media records, attachment validation, deduplication,
 * responsive image metadata, and request-level caching.
 */
class Media_Manager {

	/**
	 * Allowed image MIME types.
	 *
	 * @var array
	 */
	const ALLOWED_IMAGE_MIMES = array(
		'image/jpeg',
		'image/jpg',
		'image/png',
		'image/gif',
		'image/webp',
		'image/avif',
	);

	/**
	 * Video handler instance.
	 *
	 * @var Video_Handler
	 */
	private $video_handler;

	/**
	 * Settings instance.
	 *
	 * @var Settings
	 */
	private $settings;

	/**
	 * Request-level cache of hydrated media items keyed by signature.
	 *
	 * @var array
	 */
	private $hydration_cache = array();

	/**
	 * Constructor.
	 *
	 * @param Video_Handler $video_handler Video handler.
	 * @param Settings      $settings      Settings instance.
	 */
	public function __construct( Video_Handler $video_handler, Settings $settings ) {
		$this->video_handler = $video_handler;
		$this->settings      = $settings;
	}

	/**
	 * Sanitize an array of raw media items submitted from admin UI.
	 *
	 * Validates attachment IDs, MIME types, external video URLs, poster IDs,
	 * and removes duplicate media entries.
	 *
	 * @param mixed $raw_items Raw input array or JSON string.
	 * @return array Sanitized list of structured media records.
	 */
	public function sanitize_media_list( $raw_items ) {
		if ( is_string( $raw_items ) ) {
			$decoded   = json_decode( wp_unslash( $raw_items ), true );
			$raw_items = is_array( $decoded ) ? $decoded : array();
		}

		if ( ! is_array( $raw_items ) ) {
			return array();
		}

		$sanitized = array();
		$seen_keys = array();
		$index     = 0;

		foreach ( $raw_items as $raw_item ) {
			if ( ! is_array( $raw_item ) ) {
				continue;
			}

			$item = $this->sanitize_single_media_item( $raw_item, $index );
			if ( ! $item ) {
				continue;
			}

			$dedup_key = $this->get_item_dedup_key( $item );
			if ( isset( $seen_keys[ $dedup_key ] ) ) {
				continue;
			}

			$seen_keys[ $dedup_key ] = true;
			$item['sort_order']      = $index;
			$sanitized[]             = $item;
			$index++;
		}

		return $sanitized;
	}

	/**
	 * Sanitize a single media record.
	 *
	 * @param array $raw_item   Raw media record.
	 * @param int   $sort_order Default sort order.
	 * @return array|null Sanitized record or null if invalid.
	 */
	public function sanitize_single_media_item( array $raw_item, $sort_order = 0 ) {
		$media_type = isset( $raw_item['media_type'] ) ? sanitize_key( $raw_item['media_type'] ) : 'image';
		if ( ! in_array( $media_type, array( 'image', 'video', 'external_video' ), true ) ) {
			return null;
		}

		$attachment_id        = isset( $raw_item['attachment_id'] ) ? absint( $raw_item['attachment_id'] ) : 0;
		$poster_attachment_id = isset( $raw_item['poster_attachment_id'] ) ? absint( $raw_item['poster_attachment_id'] ) : 0;
		$external_video_url   = '';

		// Validate poster attachment if specified.
		if ( $poster_attachment_id > 0 && ! $this->is_valid_image_attachment( $poster_attachment_id ) ) {
			$poster_attachment_id = 0;
		}

		if ( 'external_video' === $media_type ) {
			$raw_url            = isset( $raw_item['external_video_url'] ) ? (string) $raw_item['external_video_url'] : '';
			$external_video_url = $this->video_handler->sanitize_external_video_url( $raw_url );
			if ( '' === $external_video_url ) {
				return null;
			}
			$attachment_id = 0;
		} elseif ( 'video' === $media_type ) {
			if ( ! $this->is_valid_video_attachment( $attachment_id ) ) {
				return null;
			}
		} else {
			if ( ! $this->is_valid_image_attachment( $attachment_id ) ) {
				return null;
			}
			$poster_attachment_id = 0;
		}

		$record = array(
			'media_type'           => $media_type,
			'attachment_id'        => $attachment_id,
			'external_video_url'   => $external_video_url,
			'poster_attachment_id' => $poster_attachment_id,
			'sort_order'           => absint( $sort_order ),
		);

		// Optional per-video overrides.
		if ( 'image' !== $media_type ) {
			foreach ( array( 'autoplay', 'mute', 'loop', 'controls' ) as $opt_key ) {
				if ( isset( $raw_item[ $opt_key ] ) && in_array( $raw_item[ $opt_key ], array( 'yes', 'no', '' ), true ) ) {
					$record[ $opt_key ] = $raw_item[ $opt_key ];
				} else {
					$record[ $opt_key ] = '';
				}
			}
		}

		return $record;
	}

	/**
	 * Build a unique deduplication key for a media item.
	 *
	 * @param array $item Structured media record.
	 * @return string
	 */
	public function get_item_dedup_key( array $item ) {
		if ( isset( $item['media_type'] ) && 'external_video' === $item['media_type'] ) {
			return 'ext:' . strtolower( (string) ( $item['external_video_url'] ?? '' ) );
		}

		return 'att:' . absint( $item['attachment_id'] ?? 0 );
	}

	/**
	 * Deduplicate an ordered list of media items, preserving first occurrence.
	 *
	 * @param array $items List of structured media records.
	 * @return array
	 */
	public function deduplicate_items( array $items ) {
		$result = array();
		$seen   = array();

		foreach ( $items as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$key = $this->get_item_dedup_key( $item );
			if ( isset( $seen[ $key ] ) ) {
				continue;
			}
			$seen[ $key ] = true;
			$result[]     = $item;
		}

		return $result;
	}

	/**
	 * Check whether an attachment ID refers to an existing, supported image.
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return bool
	 */
	public function is_valid_image_attachment( $attachment_id ) {
		$attachment_id = absint( $attachment_id );
		if ( ! $attachment_id ) {
			return false;
		}

		$post = get_post( $attachment_id );
		if ( ! $post || 'attachment' !== $post->post_type ) {
			return false;
		}

		$mime = get_post_mime_type( $attachment_id );
		if ( ! $mime ) {
			return false;
		}

		return in_array( strtolower( $mime ), self::ALLOWED_IMAGE_MIMES, true );
	}

	/**
	 * Check whether an attachment ID refers to an existing, supported video.
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return bool
	 */
	public function is_valid_video_attachment( $attachment_id ) {
		$attachment_id = absint( $attachment_id );
		if ( ! $attachment_id ) {
			return false;
		}

		$post = get_post( $attachment_id );
		if ( ! $post || 'attachment' !== $post->post_type ) {
			return false;
		}

		$mime = get_post_mime_type( $attachment_id );
		return $this->video_handler->is_allowed_video_mime( (string) $mime );
	}

	/**
	 * Hydrate a list of structured media records into frontend-ready view models.
	 *
	 * Skips deleted attachments, invalid videos, and videos when video support is disabled.
	 *
	 * @param array $items Raw structured media records.
	 * @return array Hydrated media items.
	 */
	public function hydrate_media_list( array $items ) {
		$video_enabled = $this->settings->is_enabled( 'enable_video_support' );
		$hydrated      = array();

		foreach ( $items as $item ) {
			if ( ! is_array( $item ) || empty( $item['media_type'] ) ) {
				continue;
			}

			if ( ! $video_enabled && 'image' !== $item['media_type'] ) {
				continue;
			}

			$view = $this->hydrate_single_item( $item );
			if ( $view ) {
				$hydrated[] = $view;
			}
		}

		return $hydrated;
	}

	/**
	 * Hydrate a single media record with request-level caching.
	 *
	 * @param array $item Structured media record.
	 * @return array|null
	 */
	public function hydrate_single_item( array $item ) {
		$cache_key = md5( wp_json_encode( $item ) );
		if ( array_key_exists( $cache_key, $this->hydration_cache ) ) {
			return $this->hydration_cache[ $cache_key ];
		}

		$type   = $item['media_type'];
		$result = null;

		if ( 'image' === $type ) {
			$result = $this->hydrate_image_item( absint( $item['attachment_id'] ?? 0 ) );
		} elseif ( 'video' === $type ) {
			$result = $this->hydrate_self_hosted_video( $item );
		} elseif ( 'external_video' === $type ) {
			$result = $this->hydrate_external_video( $item );
		}

		$this->hydration_cache[ $cache_key ] = $result;
		return $result;
	}

	/**
	 * Hydrate an image attachment into responsive URLs, srcset, sizes, and metadata.
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return array|null
	 */
	public function hydrate_image_item( $attachment_id ) {
		if ( ! $this->is_valid_image_attachment( $attachment_id ) ) {
			return null;
		}

		$full_src  = wp_get_attachment_image_src( $attachment_id, 'full' );
		$main_src  = wp_get_attachment_image_src( $attachment_id, 'woocommerce_single' );
		$thumb_src = wp_get_attachment_image_src( $attachment_id, 'woocommerce_gallery_thumbnail' );

		if ( ! $full_src ) {
			return null;
		}

		if ( ! $main_src ) {
			$main_src = $full_src;
		}
		if ( ! $thumb_src ) {
			$thumb_src = $main_src;
		}

		$alt     = trim( (string) get_post_meta( $attachment_id, '_wp_attachment_image_alt', true ) );
		$title   = get_the_title( $attachment_id );
		$caption = wp_get_attachment_caption( $attachment_id );
		$srcset  = wp_get_attachment_image_srcset( $attachment_id, 'woocommerce_single' );
		$sizes   = wp_get_attachment_image_sizes( $attachment_id, 'woocommerce_single' );

		return array(
			'media_type'    => 'image',
			'attachment_id' => $attachment_id,
			'src'           => $main_src[0],
			'src_w'         => (int) $main_src[1],
			'src_h'         => (int) $main_src[2],
			'full_src'      => $full_src[0],
			'full_src_w'    => (int) $full_src[1],
			'full_src_h'    => (int) $full_src[2],
			'thumb_src'     => $thumb_src[0],
			'srcset'        => is_string( $srcset ) ? $srcset : '',
			'sizes'         => is_string( $sizes ) ? $sizes : '',
			'alt'           => $alt ? $alt : $title,
			'title'         => $title,
			'caption'       => is_string( $caption ) ? $caption : '',
		);
	}

	/**
	 * Hydrate a self-hosted HTML5 video attachment.
	 *
	 * @param array $item Structured media record.
	 * @return array|null
	 */
	private function hydrate_self_hosted_video( array $item ) {
		$attachment_id = absint( $item['attachment_id'] ?? 0 );
		if ( ! $this->is_valid_video_attachment( $attachment_id ) ) {
			return null;
		}

		$video_url = wp_get_attachment_url( $attachment_id );
		if ( ! $video_url ) {
			return null;
		}

		$poster_id  = absint( $item['poster_attachment_id'] ?? 0 );
		$poster_url = '';
		$thumb_url  = '';

		if ( $poster_id > 0 && $this->is_valid_image_attachment( $poster_id ) ) {
			$poster_src = wp_get_attachment_image_src( $poster_id, 'woocommerce_single' );
			$thumb_src  = wp_get_attachment_image_src( $poster_id, 'woocommerce_gallery_thumbnail' );
			$poster_url = $poster_src ? $poster_src[0] : '';
			$thumb_url  = $thumb_src ? $thumb_src[0] : $poster_url;
		}

		if ( '' === $thumb_url ) {
			$thumb_url = function_exists( 'wc_placeholder_img_src' ) ? wc_placeholder_img_src( 'woocommerce_gallery_thumbnail' ) : '';
		}

		$title = get_the_title( $attachment_id );

		return array(
			'media_type'           => 'video',
			'attachment_id'        => $attachment_id,
			'video_url'            => $video_url,
			'mime_type'            => (string) get_post_mime_type( $attachment_id ),
			'poster_attachment_id' => $poster_id,
			'poster_url'           => $poster_url,
			'thumb_src'            => $thumb_url,
			'title'                => $title,
			'alt'                  => $title,
			'playback'             => $this->video_handler->get_playback_options( $item ),
		);
	}

	/**
	 * Hydrate an allowlisted external video (YouTube/Vimeo).
	 *
	 * @param array $item Structured media record.
	 * @return array|null
	 */
	private function hydrate_external_video( array $item ) {
		$parsed = $this->video_handler->parse_external_video_url( (string) ( $item['external_video_url'] ?? '' ) );
		if ( ! $parsed ) {
			return null;
		}

		$poster_id  = absint( $item['poster_attachment_id'] ?? 0 );
		$poster_url = $parsed['poster_url'];
		$thumb_url  = $parsed['poster_url'];

		if ( $poster_id > 0 && $this->is_valid_image_attachment( $poster_id ) ) {
			$poster_src = wp_get_attachment_image_src( $poster_id, 'woocommerce_single' );
			$thumb_src  = wp_get_attachment_image_src( $poster_id, 'woocommerce_gallery_thumbnail' );
			$poster_url = $poster_src ? $poster_src[0] : $poster_url;
			$thumb_url  = $thumb_src ? $thumb_src[0] : $poster_url;
		}

		if ( '' === $thumb_url ) {
			$thumb_url = function_exists( 'wc_placeholder_img_src' ) ? wc_placeholder_img_src( 'woocommerce_gallery_thumbnail' ) : '';
		}

		$playback  = $this->video_handler->get_playback_options( $item );
		$embed_url = $this->video_handler->build_embed_url( $parsed, $playback );

		return array(
			'media_type'           => 'external_video',
			'provider'             => $parsed['provider'],
			'video_id'             => $parsed['video_id'],
			'external_video_url'   => $parsed['canonical_url'],
			'embed_url'            => $embed_url,
			'poster_attachment_id' => $poster_id,
			'poster_url'           => $poster_url,
			'thumb_src'            => $thumb_url,
			'title'                => sprintf(
				/* translators: %s: Video provider name (YouTube or Vimeo). */
				__( '%s Video', 'avgv' ),
				ucfirst( $parsed['provider'] )
			),
			'alt'                  => sprintf(
				/* translators: %s: Video provider name (YouTube or Vimeo). */
				__( '%s Video', 'avgv' ),
				ucfirst( $parsed['provider'] )
			),
			'playback'             => $playback,
		);
	}

	/**
	 * Build structured image records for a parent product's native featured image + gallery.
	 *
	 * @param \WC_Product $product Product object.
	 * @return array List of structured image records.
	 */
	public function get_parent_product_native_media( $product ) {
		if ( ! $product || ! is_object( $product ) ) {
			return array();
		}

		$ids         = array();
		$featured_id = absint( $product->get_image_id() );
		if ( $featured_id > 0 ) {
			$ids[] = $featured_id;
		}

		$gallery_ids = $product->get_gallery_image_ids();
		if ( is_array( $gallery_ids ) ) {
			foreach ( $gallery_ids as $gid ) {
				$gid = absint( $gid );
				if ( $gid > 0 && ! in_array( $gid, $ids, true ) ) {
					$ids[] = $gid;
				}
			}
		}

		$items = array();
		foreach ( $ids as $index => $att_id ) {
			if ( $this->is_valid_image_attachment( $att_id ) ) {
				$items[] = array(
					'media_type'           => 'image',
					'attachment_id'        => $att_id,
					'external_video_url'   => '',
					'poster_attachment_id' => 0,
					'sort_order'           => $index,
				);
			}
		}

		return $items;
	}

	/**
	 * Return a hydrated WooCommerce placeholder image item.
	 *
	 * @return array
	 */
	public function get_placeholder_item() {
		$src = function_exists( 'wc_placeholder_img_src' ) ? wc_placeholder_img_src( 'woocommerce_single' ) : '';
		return array(
			'media_type'    => 'image',
			'attachment_id' => 0,
			'src'           => $src,
			'src_w'         => 600,
			'src_h'         => 600,
			'full_src'      => $src,
			'full_src_w'    => 600,
			'full_src_h'    => 600,
			'thumb_src'     => $src,
			'srcset'        => '',
			'sizes'         => '',
			'alt'           => __( 'Awaiting product image', 'avgv' ),
			'title'         => __( 'Awaiting product image', 'avgv' ),
			'caption'       => '',
			'is_placeholder'=> true,
		);
	}
}
