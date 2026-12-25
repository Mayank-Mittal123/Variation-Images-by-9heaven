<?php
/**
 * Video Handler for self-hosted HTML5 videos and allowlisted external providers.
 *
 * @package AVGV
 */

namespace AVGV;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Video_Handler
 *
 * Validates YouTube/Vimeo URLs using a strict provider allowlist and
 * prepares safe embed/HTML5 video descriptors.
 */
class Video_Handler {

	/**
	 * Supported self-hosted video MIME types.
	 *
	 * @var array
	 */
	const ALLOWED_VIDEO_MIMES = array(
		'video/mp4',
		'video/webm',
		'video/ogg',
	);

	/**
	 * Supported self-hosted video extensions.
	 *
	 * @var array
	 */
	const ALLOWED_VIDEO_EXTENSIONS = array(
		'mp4',
		'webm',
		'ogv',
		'ogg',
	);

	/**
	 * Settings instance.
	 *
	 * @var Settings
	 */
	private $settings;

	/**
	 * Constructor.
	 *
	 * @param Settings $settings Settings instance.
	 */
	public function __construct( Settings $settings ) {
		$this->settings = $settings;
	}

	/**
	 * Check if a MIME type is a supported self-hosted video format.
	 *
	 * @param string $mime_type MIME type string.
	 * @return bool
	 */
	public function is_allowed_video_mime( $mime_type ) {
		return in_array( strtolower( (string) $mime_type ), self::ALLOWED_VIDEO_MIMES, true );
	}

	/**
	 * Parse and validate an external video URL against the strict YouTube/Vimeo allowlist.
	 *
	 * Rejects arbitrary HTML, iframe snippets, javascript: URLs, and non-allowlisted hosts.
	 *
	 * @param string $raw_url Raw URL string.
	 * @return array|false Associative array with provider, video_id, canonical_url, embed_url, poster_url, or false if invalid.
	 */
	public function parse_external_video_url( $raw_url ) {
		if ( ! is_string( $raw_url ) ) {
			return false;
		}

		$raw_url = trim( $raw_url );
		if ( '' === $raw_url ) {
			return false;
		}

		// Reject any HTML tags, angle brackets, or whitespace.
		if ( preg_match( '/[<>"\'\s]/', $raw_url ) ) {
			return false;
		}

		$parsed = wp_parse_url( $raw_url );
		if ( ! is_array( $parsed ) || empty( $parsed['scheme'] ) || empty( $parsed['host'] ) ) {
			return false;
		}

		$scheme = strtolower( $parsed['scheme'] );
		if ( ! in_array( $scheme, array( 'https', 'http' ), true ) ) {
			return false;
		}

		$host = strtolower( $parsed['host'] );
		$path = isset( $parsed['path'] ) ? $parsed['path'] : '';

		// YouTube allowlist.
		$youtube_hosts = array(
			'youtube.com',
			'www.youtube.com',
			'm.youtube.com',
			'youtu.be',
			'www.youtube-nocookie.com',
			'youtube-nocookie.com',
		);

		if ( in_array( $host, $youtube_hosts, true ) ) {
			$video_id = $this->extract_youtube_id( $host, $path, isset( $parsed['query'] ) ? $parsed['query'] : '' );
			if ( ! $video_id ) {
				return false;
			}

			return array(
				'provider'      => 'youtube',
				'video_id'      => $video_id,
				'canonical_url' => 'https://www.youtube.com/watch?v=' . $video_id,
				'embed_url'     => 'https://www.youtube-nocookie.com/embed/' . $video_id,
				'poster_url'    => 'https://i.ytimg.com/vi/' . $video_id . '/hqdefault.jpg',
			);
		}

		// Vimeo allowlist.
		$vimeo_hosts = array(
			'vimeo.com',
			'www.vimeo.com',
			'player.vimeo.com',
		);

		if ( in_array( $host, $vimeo_hosts, true ) ) {
			$vimeo = $this->extract_vimeo_parts( $path, isset( $parsed['query'] ) ? $parsed['query'] : '' );
			if ( ! $vimeo ) {
				return false;
			}

			$video_id      = $vimeo['id'];
			$hash          = $vimeo['hash'];
			$canonical_url = 'https://vimeo.com/' . $video_id . ( '' !== $hash ? '/' . $hash : '' );
			$embed_url     = 'https://player.vimeo.com/video/' . $video_id . ( '' !== $hash ? '?h=' . $hash : '' );

			return array(
				'provider'      => 'vimeo',
				'video_id'      => $video_id,
				'canonical_url' => $canonical_url,
				'embed_url'     => $embed_url,
				'poster_url'    => '',
			);
		}

		return false;
	}

	/**
	 * Extract a valid 11-character YouTube video ID.
	 *
	 * @param string $host  Lowercase hostname.
	 * @param string $path  URL path.
	 * @param string $query URL query string.
	 * @return string|false
	 */
	private function extract_youtube_id( $host, $path, $query ) {
		$video_id = '';

		if ( 'youtu.be' === $host ) {
			$segments = explode( '/', trim( $path, '/' ) );
			$video_id = isset( $segments[0] ) ? $segments[0] : '';
		} elseif ( preg_match( '#^/(?:embed|shorts|live|v)/([A-Za-z0-9_-]{11})(?:/|$)#', $path, $matches ) ) {
			$video_id = $matches[1];
		} else {
			parse_str( $query, $query_vars );
			if ( ! empty( $query_vars['v'] ) && is_string( $query_vars['v'] ) ) {
				$video_id = $query_vars['v'];
			}
		}

		if ( preg_match( '/^[A-Za-z0-9_-]{11}$/', $video_id ) ) {
			return $video_id;
		}

		return false;
	}

	/**
	 * Extract a valid numeric Vimeo video ID and optional unlisted privacy hash.
	 *
	 * @param string $path  URL path.
	 * @param string $query URL query string.
	 * @return array|false Array with 'id' and 'hash', or false if invalid.
	 */
	private function extract_vimeo_parts( $path, $query = '' ) {
		if ( preg_match( '#^/(?:video/|channels/[^/]+/|groups/[^/]+/videos/)?([0-9]{4,15})(?:/([a-fA-F0-9]{6,32}))?(?:/|$)#', $path, $matches ) ) {
			$hash = isset( $matches[2] ) ? $matches[2] : '';
			if ( '' === $hash && '' !== $query ) {
				parse_str( $query, $query_vars );
				if ( ! empty( $query_vars['h'] ) && is_string( $query_vars['h'] ) && preg_match( '/^[a-fA-F0-9]{6,32}$/', $query_vars['h'] ) ) {
					$hash = $query_vars['h'];
				}
			}
			return array(
				'id'   => $matches[1],
				'hash' => $hash,
			);
		}

		return false;
	}

	/**
	 * Validate an external video URL and return its canonical URL, or empty string if invalid.
	 *
	 * @param string $raw_url Raw URL.
	 * @return string
	 */
	public function sanitize_external_video_url( $raw_url ) {
		$parsed = $this->parse_external_video_url( $raw_url );
		return $parsed ? $parsed['canonical_url'] : '';
	}

	/**
	 * Build playback options for a video item combining global defaults and item overrides.
	 *
	 * @param array $item Structured media record.
	 * @return array
	 */
	public function get_playback_options( array $item ) {
		$resolve = function ( $item_key, $setting_key ) use ( $item ) {
			if ( isset( $item[ $item_key ] ) && in_array( $item[ $item_key ], array( 'yes', 'no' ), true ) ) {
				return 'yes' === $item[ $item_key ];
			}
			return $this->settings->is_enabled( $setting_key );
		};

		return array(
			'autoplay'    => $resolve( 'autoplay', 'video_autoplay' ),
			'mute'        => $resolve( 'mute', 'video_mute' ),
			'loop'        => $resolve( 'loop', 'video_loop' ),
			'controls'    => $resolve( 'controls', 'video_controls' ),
			'lazy_load'   => $this->settings->is_enabled( 'video_lazy_load' ),
			'playsinline' => $this->settings->is_enabled( 'video_playsinline' ),
		);
	}

	/**
	 * Build an embed URL with safe playback query parameters for YouTube/Vimeo.
	 *
	 * @param array $parsed   Parsed provider metadata from parse_external_video_url().
	 * @param array $playback Playback options from get_playback_options().
	 * @return string
	 */
	public function build_embed_url( array $parsed, array $playback ) {
		$params = array();

		if ( 'youtube' === $parsed['provider'] ) {
			$params['rel']            = '0';
			$params['modestbranding'] = '1';
			$params['enablejsapi']    = '1';
			$params['playsinline']    = ! empty( $playback['playsinline'] ) ? '1' : '0';
			$params['controls']       = ! empty( $playback['controls'] ) ? '1' : '0';
			$params['mute']           = ! empty( $playback['mute'] ) ? '1' : '0';
			if ( ! empty( $playback['loop'] ) ) {
				$params['loop']     = '1';
				$params['playlist'] = $parsed['video_id'];
			}
		} elseif ( 'vimeo' === $parsed['provider'] ) {
			$params['dnt']         = '1';
			$params['playsinline'] = ! empty( $playback['playsinline'] ) ? '1' : '0';
			$params['controls']    = ! empty( $playback['controls'] ) ? '1' : '0';
			$params['muted']       = ! empty( $playback['mute'] ) ? '1' : '0';
			$params['loop']        = ! empty( $playback['loop'] ) ? '1' : '0';
		}

		return add_query_arg( $params, $parsed['embed_url'] );
	}
}
