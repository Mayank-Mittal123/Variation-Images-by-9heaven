<?php
/**
 * Plugin settings page and Plugins-list action link for VariaMedia.
 *
 * @package VariaMedia
 */

declare( strict_types=1 );

namespace VariaMedia\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handles the VariaMedia admin settings page using the WordPress Settings API.
 */
final class Settings {

	/**
	 * Option name stored in wp_options.
	 */
	public const OPTION_NAME = 'variamedia_settings';

	/**
	 * Settings page menu slug.
	 */
	public const PAGE_SLUG = 'variamedia-settings';

	/**
	 * Settings group name.
	 */
	private const OPTION_GROUP = 'variamedia_settings_group';

	/**
	 * Register WordPress hooks.
	 */
	public static function init(): void {
		add_action( 'admin_menu', array( __CLASS__, 'register_menu_page' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_filter(
			'plugin_action_links_' . plugin_basename( VARIAMEDIA_FILE ),
			array( __CLASS__, 'add_plugin_action_links' )
		);
	}

	/**
	 * Default settings values.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_defaults(): array {
		return array(
			'enable_variation_gallery' => 1,
			'enable_variation_video'   => 1,
			'gallery_layout'           => 'bottom',
			'thumbnail_size'           => 100,
			'enable_zoom'              => 1,
			'enable_lightbox'          => 1,
			'cleanup_on_uninstall'     => 0,
		);
	}

	/**
	 * Retrieve all settings merged with defaults.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_settings(): array {
		$saved = get_option( self::OPTION_NAME, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}

		return wp_parse_args( $saved, self::get_defaults() );
	}

	/**
	 * Retrieve a single setting value.
	 *
	 * @param string $key     Setting key.
	 * @param mixed  $default Fallback value if key does not exist.
	 * @return mixed
	 */
	public static function get_option( string $key, $default = null ) {
		$settings = self::get_settings();

		return array_key_exists( $key, $settings ) ? $settings[ $key ] : $default;
	}

	/**
	 * Add a "Settings" link to the plugin row on the Plugins screen.
	 *
	 * @param array<int, string> $links Existing action links.
	 * @return array<int, string>
	 */
	public static function add_plugin_action_links( array $links ): array {
		$settings_url = admin_url( 'options-general.php?page=' . self::PAGE_SLUG );
		$settings_link = sprintf(
			'<a href="%s">%s</a>',
			esc_url( $settings_url ),
			esc_html__( 'Settings', 'variamedia' )
		);

		array_unshift( $links, $settings_link );

		return $links;
	}

	/**
	 * Register the Settings -> VariaMedia submenu page.
	 */
	public static function register_menu_page(): void {
		add_options_page(
			__( 'VariaMedia Settings', 'variamedia' ),
			__( 'VariaMedia', 'variamedia' ),
			'manage_options',
			self::PAGE_SLUG,
			array( __CLASS__, 'render_settings_page' )
		);
	}

	/**
	 * Register settings, sections, and fields via the Settings API.
	 */
	public static function register_settings(): void {
		register_setting(
			self::OPTION_GROUP,
			self::OPTION_NAME,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize_settings' ),
				'default'           => self::get_defaults(),
			)
		);

		add_settings_section(
			'variamedia_general_section',
			__( 'General Gallery Settings', 'variamedia' ),
			array( __CLASS__, 'render_general_section_description' ),
			self::PAGE_SLUG
		);

		add_settings_field(
			'enable_variation_gallery',
			__( 'Enable Variation Galleries', 'variamedia' ),
			array( __CLASS__, 'render_checkbox_field' ),
			self::PAGE_SLUG,
			'variamedia_general_section',
			array(
				'key'         => 'enable_variation_gallery',
				'description' => __( 'Enable custom media galleries for WooCommerce product variations.', 'variamedia' ),
			)
		);

		add_settings_field(
			'enable_variation_video',
			__( 'Enable Variation Videos', 'variamedia' ),
			array( __CLASS__, 'render_checkbox_field' ),
			self::PAGE_SLUG,
			'variamedia_general_section',
			array(
				'key'         => 'enable_variation_video',
				'description' => __( 'Allow video items inside variation galleries.', 'variamedia' ),
			)
		);

		add_settings_field(
			'gallery_layout',
			__( 'Thumbnail Layout', 'variamedia' ),
			array( __CLASS__, 'render_select_field' ),
			self::PAGE_SLUG,
			'variamedia_general_section',
			array(
				'key'         => 'gallery_layout',
				'options'     => array(
					'bottom' => __( 'Bottom (Horizontal)', 'variamedia' ),
					'left'   => __( 'Left (Vertical)', 'variamedia' ),
					'right'  => __( 'Right (Vertical)', 'variamedia' ),
				),
				'description' => __( 'Choose where variation gallery thumbnails are displayed.', 'variamedia' ),
			)
		);

		add_settings_field(
			'thumbnail_size',
			__( 'Thumbnail Size (px)', 'variamedia' ),
			array( __CLASS__, 'render_number_field' ),
			self::PAGE_SLUG,
			'variamedia_general_section',
			array(
				'key'         => 'thumbnail_size',
				'min'         => 40,
				'max'         => 300,
				'step'        => 5,
				'description' => __( 'Thumbnail size in pixels (between 40 and 300).', 'variamedia' ),
			)
		);

		add_settings_field(
			'enable_zoom',
			__( 'Enable Image Zoom', 'variamedia' ),
			array( __CLASS__, 'render_checkbox_field' ),
			self::PAGE_SLUG,
			'variamedia_general_section',
			array(
				'key'         => 'enable_zoom',
				'description' => __( 'Enable hover zoom on variation gallery images.', 'variamedia' ),
			)
		);

		add_settings_field(
			'enable_lightbox',
			__( 'Enable Lightbox', 'variamedia' ),
			array( __CLASS__, 'render_checkbox_field' ),
			self::PAGE_SLUG,
			'variamedia_general_section',
			array(
				'key'         => 'enable_lightbox',
				'description' => __( 'Open gallery images in a lightbox modal when clicked.', 'variamedia' ),
			)
		);

		add_settings_section(
			'variamedia_advanced_section',
			__( 'Advanced Settings', 'variamedia' ),
			'__return_false',
			self::PAGE_SLUG
		);

		add_settings_field(
			'cleanup_on_uninstall',
			__( 'Remove Data on Uninstall', 'variamedia' ),
			array( __CLASS__, 'render_checkbox_field' ),
			self::PAGE_SLUG,
			'variamedia_advanced_section',
			array(
				'key'         => 'cleanup_on_uninstall',
				'description' => __( 'Delete VariaMedia settings when the plugin is deleted from WordPress.', 'variamedia' ),
			)
		);
	}

	/**
	 * Sanitize settings before saving to wp_options.
	 *
	 * @param mixed $input Raw submitted form input.
	 * @return array<string, mixed>
	 */
	public static function sanitize_settings( $input ): array {
		$defaults = self::get_defaults();
		$raw      = is_array( $input ) ? $input : array();

		$allowed_layouts = array( 'bottom', 'left', 'right' );
		$layout          = isset( $raw['gallery_layout'] ) ? sanitize_key( (string) $raw['gallery_layout'] ) : $defaults['gallery_layout'];
		if ( ! in_array( $layout, $allowed_layouts, true ) ) {
			$layout = $defaults['gallery_layout'];
		}

		$thumbnail_size = isset( $raw['thumbnail_size'] ) ? absint( $raw['thumbnail_size'] ) : (int) $defaults['thumbnail_size'];
		if ( $thumbnail_size < 40 ) {
			$thumbnail_size = 40;
		} elseif ( $thumbnail_size > 300 ) {
			$thumbnail_size = 300;
		}

		return array(
			'enable_variation_gallery' => empty( $raw['enable_variation_gallery'] ) ? 0 : 1,
			'enable_variation_video'   => empty( $raw['enable_variation_video'] ) ? 0 : 1,
			'gallery_layout'           => $layout,
			'thumbnail_size'           => $thumbnail_size,
			'enable_zoom'              => empty( $raw['enable_zoom'] ) ? 0 : 1,
			'enable_lightbox'          => empty( $raw['enable_lightbox'] ) ? 0 : 1,
			'cleanup_on_uninstall'     => empty( $raw['cleanup_on_uninstall'] ) ? 0 : 1,
		);
	}

	/**
	 * Render general section description.
	 */
	public static function render_general_section_description(): void {
		echo '<p>' . esc_html__( 'Configure default display and media behavior for WooCommerce variation galleries.', 'variamedia' ) . '</p>';
	}

	/**
	 * Render a checkbox field.
	 *
	 * @param array<string, mixed> $args Field arguments.
	 */
	public static function render_checkbox_field( array $args ): void {
		$key         = (string) $args['key'];
		$description = isset( $args['description'] ) ? (string) $args['description'] : '';
		$value       = (int) self::get_option( $key, 0 );
		$id          = 'variamedia_' . $key;
		$name        = self::OPTION_NAME . '[' . $key . ']';
		?>
		<label for="<?php echo esc_attr( $id ); ?>">
			<input
				type="checkbox"
				id="<?php echo esc_attr( $id ); ?>"
				name="<?php echo esc_attr( $name ); ?>"
				value="1"
				<?php checked( $value, 1 ); ?>
			/>
			<?php echo esc_html( $description ); ?>
		</label>
		<?php
	}

	/**
	 * Render a select dropdown field.
	 *
	 * @param array<string, mixed> $args Field arguments.
	 */
	public static function render_select_field( array $args ): void {
		$key         = (string) $args['key'];
		$options     = isset( $args['options'] ) && is_array( $args['options'] ) ? $args['options'] : array();
		$description = isset( $args['description'] ) ? (string) $args['description'] : '';
		$current     = (string) self::get_option( $key, '' );
		$id          = 'variamedia_' . $key;
		$name        = self::OPTION_NAME . '[' . $key . ']';
		?>
		<select id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>">
			<?php foreach ( $options as $option_value => $option_label ) : ?>
				<option value="<?php echo esc_attr( (string) $option_value ); ?>" <?php selected( $current, (string) $option_value ); ?>>
					<?php echo esc_html( (string) $option_label ); ?>
				</option>
			<?php endforeach; ?>
		</select>
		<?php if ( '' !== $description ) : ?>
			<p class="description"><?php echo esc_html( $description ); ?></p>
		<?php endif; ?>
		<?php
	}

	/**
	 * Render a number input field.
	 *
	 * @param array<string, mixed> $args Field arguments.
	 */
	public static function render_number_field( array $args ): void {
		$key         = (string) $args['key'];
		$min         = isset( $args['min'] ) ? (int) $args['min'] : 0;
		$max         = isset( $args['max'] ) ? (int) $args['max'] : 1000;
		$step        = isset( $args['step'] ) ? (int) $args['step'] : 1;
		$description = isset( $args['description'] ) ? (string) $args['description'] : '';
		$value       = (int) self::get_option( $key, 0 );
		$id          = 'variamedia_' . $key;
		$name        = self::OPTION_NAME . '[' . $key . ']';
		?>
		<input
			type="number"
			id="<?php echo esc_attr( $id ); ?>"
			name="<?php echo esc_attr( $name ); ?>"
			value="<?php echo esc_attr( (string) $value ); ?>"
			min="<?php echo esc_attr( (string) $min ); ?>"
			max="<?php echo esc_attr( (string) $max ); ?>"
			step="<?php echo esc_attr( (string) $step ); ?>"
			class="small-text"
		/>
		<?php if ( '' !== $description ) : ?>
			<p class="description"><?php echo esc_html( $description ); ?></p>
		<?php endif; ?>
		<?php
	}

	/**
	 * Render the Settings -> VariaMedia admin page.
	 */
	public static function render_settings_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		?>
		<div class="wrap">
			<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>
			<form action="options.php" method="post">
				<?php
				settings_fields( self::OPTION_GROUP );
				do_settings_sections( self::PAGE_SLUG );
				submit_button( __( 'Save Settings', 'variamedia' ) );
				?>
			</form>
		</div>
		<?php
	}
}
