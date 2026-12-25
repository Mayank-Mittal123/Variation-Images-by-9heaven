<?php
/**
 * Elementor Widget: Advanced Variation Gallery.
 *
 * Provides visual Elementor controls for choosing between multiple product gallery
 * layouts (Slider Bottom/Left/Right, 2-Column Grid, 3-Column Grid, Vertical Stack,
 * Modern Hero) plus aspect ratios, thumbnail sizing, arrows, zoom, and lightbox styling.
 *
 * @package AVGV
 */

namespace AVGV;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Elementor_Widget
 */
class Elementor_Widget extends \Elementor\Widget_Base {

	/**
	 * Widget slug.
	 *
	 * @return string
	 */
	public function get_name() {
		return 'avgv_product_gallery';
	}

	/**
	 * Widget display title.
	 *
	 * @return string
	 */
	public function get_title() {
		return __( 'Smart Variation Gallery', 'avgv' );
	}

	/**
	 * Widget icon.
	 *
	 * @return string
	 */
	public function get_icon() {
		return 'eicon-product-images';
	}

	/**
	 * Widget categories.
	 *
	 * Places 'general' first so the widget is always visible in Elementor Free,
	 * Elementor Pro, and Crocoblock JetWooBuilder templates.
	 *
	 * @return array
	 */
	public function get_categories() {
		return array( 'general', 'woocommerce-elements-single' );
	}

	/**
	 * Search keywords in Elementor panel.
	 *
	 * @return array
	 */
	public function get_keywords() {
		return array( 'smart', 'advance', 'advanced', 'woocommerce', 'product', 'gallery', 'variation', 'video', 'images', 'slider', 'grid', 'avgv' );
	}

	/**
	 * Styles required by this widget.
	 *
	 * @return array
	 */
	public function get_style_depends() {
		return array( 'avgv-frontend' );
	}

	/**
	 * Scripts required by this widget.
	 *
	 * @return array
	 */
	public function get_script_depends() {
		return array( 'avgv-frontend' );
	}

	/**
	 * Register Elementor Content and Style controls.
	 *
	 * @return void
	 */
	protected function register_controls() {
		$controls_manager = '\Elementor\Controls_Manager';

		// =====================================================================
		// CONTENT TAB: Gallery Layout
		// =====================================================================
		$this->start_controls_section(
			'avgv_section_layout',
			array(
				'label' => __( 'Gallery Layout', 'avgv' ),
				'tab'   => $controls_manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'gallery_layout',
			array(
				'label'   => __( 'Desktop Layout', 'avgv' ),
				'type'    => $controls_manager::SELECT,
				'default' => 'slider-bottom',
				'options' => array(
					'slider-bottom' => __( 'Slider + Bottom Thumbnails', 'avgv' ),
					'slider-left'   => __( 'Slider + Left Vertical Thumbnails', 'avgv' ),
					'slider-right'  => __( 'Slider + Right Vertical Thumbnails', 'avgv' ),
					'grid-2'        => __( '2-Column Grid', 'avgv' ),
					'grid-3'        => __( '3-Column Grid', 'avgv' ),
					'stacked'       => __( 'Vertical Stacked List', 'avgv' ),
					'modern-hero'   => __( 'Modern Hero (1 Large + 2-Col Below)', 'avgv' ),
				),
			)
		);

		$this->add_control(
			'mobile_layout',
			array(
				'label'   => __( 'Mobile Layout', 'avgv' ),
				'type'    => $controls_manager::SELECT,
				'default' => 'slider-bottom',
				'options' => array(
					'slider-bottom' => __( 'Slider + Bottom Thumbnails', 'avgv' ),
					'slider-left'   => __( 'Slider + Left Thumbnails', 'avgv' ),
					'slider-right'  => __( 'Slider + Right Thumbnails', 'avgv' ),
					'stacked'       => __( 'Vertical Stacked List', 'avgv' ),
					'grid-2'        => __( '2-Column Grid', 'avgv' ),
				),
			)
		);

		$this->add_control(
			'transition_effect',
			array(
				'label'     => __( 'Transition Effect', 'avgv' ),
				'type'      => $controls_manager::SELECT,
				'default'   => 'fade',
				'options'   => array(
					'fade'  => __( 'Fade', 'avgv' ),
					'slide' => __( 'Slide', 'avgv' ),
					'none'  => __( 'None', 'avgv' ),
				),
				'condition' => array(
					'gallery_layout' => array( 'slider-bottom', 'slider-left', 'slider-right' ),
				),
			)
		);

		$this->add_control(
			'image_aspect_ratio',
			array(
				'label'   => __( 'Image Aspect Ratio', 'avgv' ),
				'type'    => $controls_manager::SELECT,
				'default' => 'auto',
				'options' => array(
					'auto' => __( 'Natural (Auto)', 'avgv' ),
					'1-1'  => __( 'Square (1:1)', 'avgv' ),
					'3-4'  => __( 'Portrait (3:4)', 'avgv' ),
					'2-3'  => __( 'Tall Portrait (2:3)', 'avgv' ),
					'4-3'  => __( 'Landscape (4:3)', 'avgv' ),
					'16-9' => __( 'Widescreen (16:9)', 'avgv' ),
				),
			)
		);

		$this->add_control(
			'image_fit',
			array(
				'label'     => __( 'Image Fit', 'avgv' ),
				'type'      => $controls_manager::SELECT,
				'default'   => 'cover',
				'options'   => array(
					'cover'   => __( 'Cover (Fill Frame)', 'avgv' ),
					'contain' => __( 'Contain (No Cropping)', 'avgv' ),
				),
				'condition' => array(
					'image_aspect_ratio!' => 'auto',
				),
			)
		);

		$this->end_controls_section();

		// =====================================================================
		// CONTENT TAB: Gallery Features
		// =====================================================================
		$this->start_controls_section(
			'avgv_section_features',
			array(
				'label' => __( 'Gallery Features', 'avgv' ),
				'tab'   => $controls_manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'display_mode',
			array(
				'label'   => __( 'Variation Display Mode', 'avgv' ),
				'type'    => $controls_manager::SELECT,
				'default' => 'inherit',
				'options' => array(
					'inherit' => __( 'Use Product / Global Setting', 'avgv' ),
					'replace' => __( 'Replace Product Gallery', 'avgv' ),
					'append'  => __( 'Append Original Product Gallery', 'avgv' ),
				),
			)
		);

		$this->add_control(
			'enable_zoom',
			array(
				'label'        => __( 'Enable Image Zoom', 'avgv' ),
				'type'         => $controls_manager::SWITCHER,
				'label_on'     => __( 'Yes', 'avgv' ),
				'label_off'    => __( 'No', 'avgv' ),
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'enable_lightbox',
			array(
				'label'        => __( 'Enable Fullscreen Lightbox', 'avgv' ),
				'type'         => $controls_manager::SWITCHER,
				'label_on'     => __( 'Yes', 'avgv' ),
				'label_off'    => __( 'No', 'avgv' ),
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'enable_arrows',
			array(
				'label'        => __( 'Navigation Arrows', 'avgv' ),
				'type'         => $controls_manager::SWITCHER,
				'label_on'     => __( 'Show', 'avgv' ),
				'label_off'    => __( 'Hide', 'avgv' ),
				'return_value' => 'yes',
				'default'      => 'yes',
				'condition'    => array(
					'gallery_layout' => array( 'slider-bottom', 'slider-left', 'slider-right' ),
				),
			)
		);

		$this->add_control(
			'enable_thumbnails',
			array(
				'label'        => __( 'Thumbnail Strip', 'avgv' ),
				'type'         => $controls_manager::SWITCHER,
				'label_on'     => __( 'Show', 'avgv' ),
				'label_off'    => __( 'Hide', 'avgv' ),
				'return_value' => 'yes',
				'default'      => 'yes',
				'condition'    => array(
					'gallery_layout' => array( 'slider-bottom', 'slider-left', 'slider-right' ),
				),
			)
		);

		$this->add_control(
			'visible_thumbs_desktop',
			array(
				'label'       => __( 'Visible Thumbnails (Desktop)', 'avgv' ),
				'description' => __( 'Minimum number of thumbnails shown on desktop. Navigation arrows appear automatically when there are more images.', 'avgv' ),
				'type'        => $controls_manager::NUMBER,
				'min'         => 1,
				'max'         => 10,
				'default'     => 3,
				'condition'   => array(
					'gallery_layout'    => array( 'slider-bottom', 'slider-left', 'slider-right' ),
					'enable_thumbnails' => 'yes',
				),
			)
		);

		$this->add_control(
			'visible_thumbs_mobile',
			array(
				'label'       => __( 'Visible Thumbnails (Mobile)', 'avgv' ),
				'description' => __( 'Number of thumbnails shown at once on mobile. Navigation arrows appear automatically when there are more images.', 'avgv' ),
				'type'        => $controls_manager::NUMBER,
				'min'         => 1,
				'max'         => 8,
				'default'     => 3,
				'condition'   => array(
					'gallery_layout'    => array( 'slider-bottom', 'slider-left', 'slider-right' ),
					'enable_thumbnails' => 'yes',
				),
			)
		);

		$this->add_control(
			'enable_thumb_arrows',
			array(
				'label'        => __( 'Thumbnail Navigation Arrows', 'avgv' ),
				'description'  => __( 'Show previous/next arrows on the thumbnail strip when total images exceed the visible thumbnail count.', 'avgv' ),
				'type'         => $controls_manager::SWITCHER,
				'label_on'     => __( 'Show', 'avgv' ),
				'label_off'    => __( 'Hide', 'avgv' ),
				'return_value' => 'yes',
				'default'      => 'yes',
				'condition'    => array(
					'gallery_layout'    => array( 'slider-bottom', 'slider-left', 'slider-right' ),
					'enable_thumbnails' => 'yes',
				),
			)
		);

		$this->add_control(
			'thumb_arrow_position',
			array(
				'label'     => __( 'Thumbnail Arrows Position', 'avgv' ),
				'type'      => $controls_manager::SELECT,
				'default'   => 'sides',
				'options'   => array(
					'sides' => __( 'Left & Right Sides (← →)', 'avgv' ),
					'ends'  => __( 'Strip Ends (Top/Bottom or Left/Right)', 'avgv' ),
				),
				'condition' => array(
					'gallery_layout'      => array( 'slider-bottom', 'slider-left', 'slider-right' ),
					'enable_thumbnails'   => 'yes',
					'enable_thumb_arrows' => 'yes',
				),
			)
		);

		$this->add_control(
			'thumb_arrow_icon_style',
			array(
				'label'     => __( 'Thumbnail Arrow Icon', 'avgv' ),
				'type'      => $controls_manager::SELECT,
				'default'   => 'arrow',
				'options'   => array(
					'arrow'   => __( 'Arrow (← → / ↑ ↓)', 'avgv' ),
					'chevron' => __( 'Chevron (‹ › / ∧ ∨)', 'avgv' ),
					'angle'   => __( 'Bold Angle (❮ ❯)', 'avgv' ),
					'caret'   => __( 'Caret / Triangle (◀ ▶ / ▲ ▼)', 'avgv' ),
					'custom'  => __( 'Custom Icon', 'avgv' ),
				),
				'condition' => array(
					'gallery_layout'      => array( 'slider-bottom', 'slider-left', 'slider-right' ),
					'enable_thumbnails'   => 'yes',
					'enable_thumb_arrows' => 'yes',
				),
			)
		);

		$this->add_control(
			'thumb_prev_icon',
			array(
				'label'     => __( 'Thumbnail Previous Icon', 'avgv' ),
				'type'      => $controls_manager::ICONS,
				'default'   => array(
					'value'   => 'fas fa-chevron-up',
					'library' => 'fa-solid',
				),
				'condition' => array(
					'gallery_layout'         => array( 'slider-bottom', 'slider-left', 'slider-right' ),
					'enable_thumbnails'      => 'yes',
					'enable_thumb_arrows'    => 'yes',
					'thumb_arrow_icon_style' => 'custom',
				),
			)
		);

		$this->add_control(
			'thumb_next_icon',
			array(
				'label'     => __( 'Thumbnail Next Icon', 'avgv' ),
				'type'      => $controls_manager::ICONS,
				'default'   => array(
					'value'   => 'fas fa-chevron-down',
					'library' => 'fa-solid',
				),
				'condition' => array(
					'gallery_layout'         => array( 'slider-bottom', 'slider-left', 'slider-right' ),
					'enable_thumbnails'      => 'yes',
					'enable_thumb_arrows'    => 'yes',
					'thumb_arrow_icon_style' => 'custom',
				),
			)
		);

		$this->add_control(
			'thumb_aspect_ratio',
			array(
				'label'     => __( 'Thumbnail Aspect Ratio', 'avgv' ),
				'type'      => $controls_manager::SELECT,
				'default'   => '3-4',
				'options'   => array(
					'3-4'  => __( 'Portrait (3:4)', 'avgv' ),
					'2-3'  => __( 'Tall Portrait (2:3)', 'avgv' ),
					'1-1'  => __( 'Square (1:1)', 'avgv' ),
					'auto' => __( 'Natural (Auto)', 'avgv' ),
				),
				'condition' => array(
					'gallery_layout'    => array( 'slider-bottom', 'slider-left', 'slider-right' ),
					'enable_thumbnails' => 'yes',
				),
			)
		);

		$this->end_controls_section();

		// =====================================================================
		// STYLE TAB: Main Image & Grid
		// =====================================================================
		$this->start_controls_section(
			'avgv_section_style_main',
			array(
				'label' => __( 'Main Image & Grid', 'avgv' ),
				'tab'   => $controls_manager::TAB_STYLE,
			)
		);

		$this->add_responsive_control(
			'gallery_gap',
			array(
				'label'      => __( 'Image / Grid Gap', 'avgv' ),
				'type'       => $controls_manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 0,
						'max' => 48,
					),
				),
				'default'    => array(
					'unit' => 'px',
					'size' => 12,
				),
				'selectors'  => array(
					'{{WRAPPER}} .avgv-gallery' => '--avgv-grid-gap: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_responsive_control(
			'gallery_layout_gap',
			array(
				'label'      => __( 'Main Image to Thumbnails Gap', 'avgv' ),
				'type'       => $controls_manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 0,
						'max' => 48,
					),
				),
				'selectors'  => array(
					'{{WRAPPER}} .avgv-gallery-layout' => 'gap: {{SIZE}}{{UNIT}};',
				),
				'condition'  => array(
					'gallery_layout'    => array( 'slider-bottom', 'slider-left', 'slider-right' ),
					'enable_thumbnails' => 'yes',
				),
			)
		);

		$this->add_responsive_control(
			'main_border_radius',
			array(
				'label'      => __( 'Border Radius', 'avgv' ),
				'type'       => $controls_manager::DIMENSIONS,
				'size_units' => array( 'px', '%' ),
				'selectors'  => array(
					'{{WRAPPER}} .avgv-main-stage, {{WRAPPER}} .avgv-grid-item' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			)
		);

		$this->add_responsive_control(
			'main_padding',
			array(
				'label'      => __( 'Padding', 'avgv' ),
				'type'       => $controls_manager::DIMENSIONS,
				'size_units' => array( 'px', '%' ),
				'selectors'  => array(
					'{{WRAPPER}} .avgv-main-stage, {{WRAPPER}} .avgv-grid-item' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			)
		);

		$this->add_control(
			'main_bg_color',
			array(
				'label'     => __( 'Background Color', 'avgv' ),
				'type'      => $controls_manager::COLOR,
				'default'   => '#f8f8f8',
				'selectors' => array(
					'{{WRAPPER}} .avgv-main-stage, {{WRAPPER}} .avgv-grid-item' => 'background-color: {{VALUE}};',
				),
			)
		);

		if ( class_exists( '\Elementor\Group_Control_Border' ) ) {
			$this->add_group_control(
				\Elementor\Group_Control_Border::get_type(),
				array(
					'name'     => 'main_border',
					'selector' => '{{WRAPPER}} .avgv-main-stage, {{WRAPPER}} .avgv-grid-item',
				)
			);
		}

		if ( class_exists( '\Elementor\Group_Control_Box_Shadow' ) ) {
			$this->add_group_control(
				\Elementor\Group_Control_Box_Shadow::get_type(),
				array(
					'name'     => 'main_box_shadow',
					'selector' => '{{WRAPPER}} .avgv-main-stage, {{WRAPPER}} .avgv-grid-item',
				)
			);
		}

		$this->end_controls_section();

		// =====================================================================
		// STYLE TAB: Thumbnails
		// =====================================================================
		$this->start_controls_section(
			'avgv_section_style_thumbs',
			array(
				'label'     => __( 'Thumbnails', 'avgv' ),
				'tab'       => $controls_manager::TAB_STYLE,
				'condition' => array(
					'gallery_layout'    => array( 'slider-bottom', 'slider-left', 'slider-right' ),
					'enable_thumbnails' => 'yes',
				),
			)
		);

		$this->add_control(
			'thumb_width',
			array(
				'label'      => __( 'Thumbnail Column Width (Left/Right)', 'avgv' ),
				'type'       => $controls_manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 48,
						'max' => 240,
					),
				),
				'default'    => array(
					'unit' => 'px',
					'size' => 86,
				),
				'selectors'  => array(
					'{{WRAPPER}} .avgv-gallery' => '--avgv-thumb-width: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_control(
			'thumb_spacing',
			array(
				'label'      => __( 'Thumbnail Spacing', 'avgv' ),
				'type'       => $controls_manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 0,
						'max' => 36,
					),
				),
				'default'    => array(
					'unit' => 'px',
					'size' => 10,
				),
				'selectors'  => array(
					'{{WRAPPER}} .avgv-gallery' => '--avgv-thumb-spacing: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_control(
			'thumb_bg_color',
			array(
				'label'     => __( 'Thumbnail Background Color', 'avgv' ),
				'type'      => $controls_manager::COLOR,
				'default'   => '#f0f0f1',
				'selectors' => array(
					'{{WRAPPER}} .avgv-gallery .avgv-thumb-btn, {{WRAPPER}} button.avgv-thumb-btn' => 'background-color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'thumb_border_radius',
			array(
				'label'      => __( 'Thumbnail Border Radius', 'avgv' ),
				'type'       => $controls_manager::DIMENSIONS,
				'size_units' => array( 'px', '%' ),
				'selectors'  => array(
					'{{WRAPPER}} .avgv-thumb-btn' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			)
		);

		$this->add_control(
			'thumb_border_style',
			array(
				'label'     => __( 'Thumbnail Border Style', 'avgv' ),
				'type'      => $controls_manager::SELECT,
				'default'   => 'solid',
				'options'   => array(
					'solid'  => __( 'Solid', 'avgv' ),
					'dashed' => __( 'Dashed', 'avgv' ),
					'dotted' => __( 'Dotted', 'avgv' ),
					'double' => __( 'Double', 'avgv' ),
					'none'   => __( 'None', 'avgv' ),
				),
				'selectors' => array(
					'{{WRAPPER}} .avgv-gallery' => '--avgv-thumb-border-style: {{VALUE}} !important;',
					'{{WRAPPER}} .avgv-gallery .avgv-thumb-btn, {{WRAPPER}} button.avgv-thumb-btn' => 'border-style: {{VALUE}} !important;',
				),
			)
		);

		$this->add_control(
			'thumb_border_width',
			array(
				'label'      => __( 'Thumbnail Border Width', 'avgv' ),
				'type'       => $controls_manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 0,
						'max' => 10,
					),
				),
				'default'    => array(
					'unit' => 'px',
					'size' => 2,
				),
				'selectors'  => array(
					'{{WRAPPER}} .avgv-gallery' => '--avgv-thumb-border-width: {{SIZE}}{{UNIT}} !important;',
					'{{WRAPPER}} .avgv-gallery .avgv-thumb-btn, {{WRAPPER}} button.avgv-thumb-btn' => 'border-width: {{SIZE}}{{UNIT}} !important;',
				),
			)
		);

		$this->add_control(
			'thumb_border_color',
			array(
				'label'     => __( 'Thumbnail Border Color', 'avgv' ),
				'type'      => $controls_manager::COLOR,
				'default'   => '',
				'selectors' => array(
					'{{WRAPPER}} .avgv-gallery' => '--avgv-thumb-border-color: {{VALUE}} !important;',
					'{{WRAPPER}} .avgv-gallery .avgv-thumb-btn, {{WRAPPER}} button.avgv-thumb-btn' => 'border-color: {{VALUE}} !important;',
				),
			)
		);

		$this->add_control(
			'thumb_hover_border_color',
			array(
				'label'     => __( 'Hover Thumbnail Border Color', 'avgv' ),
				'type'      => $controls_manager::COLOR,
				'default'   => '',
				'selectors' => array(
					'{{WRAPPER}} .avgv-gallery' => '--avgv-thumb-hover-border-color: {{VALUE}} !important;',
					'{{WRAPPER}} .avgv-gallery .avgv-thumb-btn:hover, {{WRAPPER}} button.avgv-thumb-btn:hover' => 'border-color: {{VALUE}} !important;',
				),
			)
		);

		$this->add_control(
			'thumb_active_border_color',
			array(
				'label'     => __( 'Active Thumbnail Border Color', 'avgv' ),
				'type'      => $controls_manager::COLOR,
				'default'   => '#111111',
				'selectors' => array(
					'{{WRAPPER}} .avgv-gallery' => '--avgv-thumb-active-border-color: {{VALUE}} !important;',
					'{{WRAPPER}} .avgv-gallery .avgv-thumb-item.is-active .avgv-thumb-btn, {{WRAPPER}} .avgv-gallery .avgv-thumb-item.is-active button.avgv-thumb-btn, {{WRAPPER}} .avgv-gallery .avgv-thumb-item.is-active button.avgv-thumb-btn:hover, {{WRAPPER}} .avgv-gallery .avgv-thumb-item.is-active button.avgv-thumb-btn:focus' => 'border-color: {{VALUE}} !important;',
				),
			)
		);

		$this->add_control(
			'thumb_active_border_width',
			array(
				'label'      => __( 'Active Thumbnail Border Width', 'avgv' ),
				'type'       => $controls_manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 0,
						'max' => 10,
					),
				),
				'default'    => array(
					'unit' => 'px',
					'size' => 2,
				),
				'selectors'  => array(
					'{{WRAPPER}} .avgv-gallery' => '--avgv-thumb-active-border-width: {{SIZE}}{{UNIT}} !important;',
					'{{WRAPPER}} .avgv-gallery .avgv-thumb-item.is-active .avgv-thumb-btn, {{WRAPPER}} .avgv-gallery .avgv-thumb-item.is-active button.avgv-thumb-btn, {{WRAPPER}} .avgv-gallery .avgv-thumb-item.is-active button.avgv-thumb-btn:hover, {{WRAPPER}} .avgv-gallery .avgv-thumb-item.is-active button.avgv-thumb-btn:focus' => 'border-width: {{SIZE}}{{UNIT}} !important;',
				),
			)
		);

		$this->add_control(
			'thumb_opacity',
			array(
				'label'     => __( 'Thumbnail Opacity', 'avgv' ),
				'type'      => $controls_manager::SLIDER,
				'range'     => array(
					'px' => array(
						'min'  => 0.1,
						'max'  => 1,
						'step' => 0.05,
					),
				),
				'default'   => array(
					'size' => 0.78,
				),
				'selectors' => array(
					'{{WRAPPER}} .avgv-gallery' => '--avgv-thumb-opacity: {{SIZE}} !important;',
				),
			)
		);

		$this->add_control(
			'thumb_hover_opacity',
			array(
				'label'     => __( 'Hover Thumbnail Opacity', 'avgv' ),
				'type'      => $controls_manager::SLIDER,
				'range'     => array(
					'px' => array(
						'min'  => 0.1,
						'max'  => 1,
						'step' => 0.05,
					),
				),
				'default'   => array(
					'size' => 1,
				),
				'selectors' => array(
					'{{WRAPPER}} .avgv-gallery' => '--avgv-thumb-hover-opacity: {{SIZE}} !important;',
				),
			)
		);

		$this->add_control(
			'thumb_active_opacity',
			array(
				'label'     => __( 'Active Thumbnail Opacity', 'avgv' ),
				'type'      => $controls_manager::SLIDER,
				'range'     => array(
					'px' => array(
						'min'  => 0.1,
						'max'  => 1,
						'step' => 0.05,
					),
				),
				'default'   => array(
					'size' => 1,
				),
				'selectors' => array(
					'{{WRAPPER}} .avgv-gallery' => '--avgv-thumb-active-opacity: {{SIZE}} !important;',
				),
			)
		);

		if ( class_exists( '\Elementor\Group_Control_Box_Shadow' ) ) {
			$this->add_group_control(
				\Elementor\Group_Control_Box_Shadow::get_type(),
				array(
					'name'     => 'thumb_box_shadow',
					'label'    => __( 'Thumbnail Box Shadow', 'avgv' ),
					'selector' => '{{WRAPPER}} .avgv-thumb-btn',
				)
			);

			$this->add_group_control(
				\Elementor\Group_Control_Box_Shadow::get_type(),
				array(
					'name'     => 'thumb_active_box_shadow',
					'label'    => __( 'Active Thumbnail Box Shadow', 'avgv' ),
					'selector' => '{{WRAPPER}} .avgv-thumb-item.is-active .avgv-thumb-btn',
				)
			);
		}

		$this->add_control(
			'thumb_arrows_style_heading',
			array(
				'label'     => __( 'Thumbnail Navigation Arrows', 'avgv' ),
				'type'      => $controls_manager::HEADING,
				'separator' => 'before',
				'condition' => array(
					'enable_thumb_arrows' => 'yes',
				),
			)
		);

		$this->add_control(
			'thumb_arrow_color',
			array(
				'label'     => __( 'Thumbnail Arrow Color', 'avgv' ),
				'type'      => $controls_manager::COLOR,
				'default'   => '#1d2340',
				'selectors' => array(
					'{{WRAPPER}} .avgv-thumb-nav' => 'color: {{VALUE}};',
				),
				'condition' => array(
					'enable_thumb_arrows' => 'yes',
				),
			)
		);

		$this->add_control(
			'thumb_arrow_hover_color',
			array(
				'label'     => __( 'Thumbnail Arrow Hover Color', 'avgv' ),
				'type'      => $controls_manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .avgv-thumb-nav:hover:not(:disabled)' => 'color: {{VALUE}}; opacity: 1;',
				),
				'condition' => array(
					'enable_thumb_arrows' => 'yes',
				),
			)
		);

		$this->add_control(
			'thumb_arrow_bg_color',
			array(
				'label'     => __( 'Thumbnail Arrow Background', 'avgv' ),
				'type'      => $controls_manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .avgv-thumb-nav' => 'background-color: {{VALUE}};',
				),
				'condition' => array(
					'enable_thumb_arrows' => 'yes',
				),
			)
		);

		$this->add_control(
			'thumb_arrow_hover_bg_color',
			array(
				'label'     => __( 'Thumbnail Arrow Hover Background', 'avgv' ),
				'type'      => $controls_manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .avgv-thumb-nav:hover:not(:disabled)' => 'background-color: {{VALUE}};',
				),
				'condition' => array(
					'enable_thumb_arrows' => 'yes',
				),
			)
		);

		$this->add_control(
			'thumb_arrow_size',
			array(
				'label'      => __( 'Thumbnail Arrow Size', 'avgv' ),
				'type'       => $controls_manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 14,
						'max' => 36,
					),
				),
				'default'    => array(
					'unit' => 'px',
					'size' => 20,
				),
				'selectors'  => array(
					'{{WRAPPER}} .avgv-thumb-nav' => 'font-size: {{SIZE}}{{UNIT}};',
				),
				'condition'  => array(
					'enable_thumb_arrows' => 'yes',
				),
			)
		);

		$this->add_control(
			'thumb_arrow_btn_size',
			array(
				'label'      => __( 'Thumbnail Arrow Button Box Size', 'avgv' ),
				'type'       => $controls_manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 20,
						'max' => 48,
					),
				),
				'default'    => array(
					'unit' => 'px',
					'size' => 28,
				),
				'selectors'  => array(
					'{{WRAPPER}} .avgv-thumb-nav' => 'width: {{SIZE}}{{UNIT}}; height: {{SIZE}}{{UNIT}};',
				),
				'condition'  => array(
					'enable_thumb_arrows' => 'yes',
				),
			)
		);

		$this->add_control(
			'thumb_arrow_border_radius',
			array(
				'label'      => __( 'Thumbnail Arrow Border Radius', 'avgv' ),
				'type'       => $controls_manager::DIMENSIONS,
				'size_units' => array( 'px', '%' ),
				'selectors'  => array(
					'{{WRAPPER}} .avgv-thumb-nav' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
				'condition'  => array(
					'enable_thumb_arrows' => 'yes',
				),
			)
		);

		$this->add_control(
			'thumb_arrow_gap',
			array(
				'label'      => __( 'Thumbnail Arrow Gap', 'avgv' ),
				'type'       => $controls_manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 0,
						'max' => 24,
					),
				),
				'selectors'  => array(
					'{{WRAPPER}} .avgv-thumbnails-wrap' => 'gap: {{SIZE}}{{UNIT}};',
				),
				'condition'  => array(
					'enable_thumb_arrows' => 'yes',
				),
			)
		);

		$this->end_controls_section();

		// =====================================================================
		// STYLE TAB: Navigation Arrows & Lightbox Trigger
		// =====================================================================
		$this->start_controls_section(
			'avgv_section_style_arrows',
			array(
				'label' => __( 'Arrows & Lightbox Button', 'avgv' ),
				'tab'   => $controls_manager::TAB_STYLE,
			)
		);

		$this->add_control(
			'main_arrow_icon_style',
			array(
				'label'     => __( 'Main Arrow Icon', 'avgv' ),
				'type'      => $controls_manager::SELECT,
				'default'   => 'angle',
				'options'   => array(
					'angle'   => __( 'Bold Angle (❮ ❯)', 'avgv' ),
					'chevron' => __( 'Chevron (‹ ›)', 'avgv' ),
					'arrow'   => __( 'Arrow (← →)', 'avgv' ),
					'caret'   => __( 'Caret / Triangle (◀ ▶)', 'avgv' ),
					'custom'  => __( 'Custom Icon', 'avgv' ),
				),
				'condition' => array(
					'enable_arrows' => 'yes',
				),
			)
		);

		$this->add_control(
			'main_prev_icon',
			array(
				'label'     => __( 'Previous Arrow Icon', 'avgv' ),
				'type'      => $controls_manager::ICONS,
				'default'   => array(
					'value'   => 'fas fa-chevron-left',
					'library' => 'fa-solid',
				),
				'condition' => array(
					'enable_arrows'         => 'yes',
					'main_arrow_icon_style' => 'custom',
				),
			)
		);

		$this->add_control(
			'main_next_icon',
			array(
				'label'     => __( 'Next Arrow Icon', 'avgv' ),
				'type'      => $controls_manager::ICONS,
				'default'   => array(
					'value'   => 'fas fa-chevron-right',
					'library' => 'fa-solid',
				),
				'condition' => array(
					'enable_arrows'         => 'yes',
					'main_arrow_icon_style' => 'custom',
				),
			)
		);

		$this->add_control(
			'arrow_bg_color',
			array(
				'label'     => __( 'Button Background', 'avgv' ),
				'type'      => $controls_manager::COLOR,
				'default'   => 'rgba(255,255,255,0.88)',
				'selectors' => array(
					'{{WRAPPER}} .avgv-nav-btn, {{WRAPPER}} .avgv-lightbox-trigger' => 'background-color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'arrow_hover_bg_color',
			array(
				'label'     => __( 'Button Hover Background', 'avgv' ),
				'type'      => $controls_manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .avgv-nav-btn:hover, {{WRAPPER}} .avgv-lightbox-trigger:hover' => 'background-color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'arrow_color',
			array(
				'label'     => __( 'Icon Color', 'avgv' ),
				'type'      => $controls_manager::COLOR,
				'default'   => '#111111',
				'selectors' => array(
					'{{WRAPPER}} .avgv-nav-btn, {{WRAPPER}} .avgv-lightbox-trigger' => 'color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'arrow_hover_color',
			array(
				'label'     => __( 'Icon Hover Color', 'avgv' ),
				'type'      => $controls_manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .avgv-nav-btn:hover, {{WRAPPER}} .avgv-lightbox-trigger:hover' => 'color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'arrow_size',
			array(
				'label'      => __( 'Button Size', 'avgv' ),
				'type'       => $controls_manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 28,
						'max' => 56,
					),
				),
				'default'    => array(
					'unit' => 'px',
					'size' => 38,
				),
				'selectors'  => array(
					'{{WRAPPER}} .avgv-nav-btn, {{WRAPPER}} .avgv-lightbox-trigger' => 'width: {{SIZE}}{{UNIT}}; height: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_control(
			'arrow_icon_size',
			array(
				'label'      => __( 'Icon Size', 'avgv' ),
				'type'       => $controls_manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 10,
						'max' => 32,
					),
				),
				'selectors'  => array(
					'{{WRAPPER}} .avgv-nav-btn, {{WRAPPER}} .avgv-lightbox-trigger' => 'font-size: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_control(
			'arrow_border_radius',
			array(
				'label'      => __( 'Button Border Radius', 'avgv' ),
				'type'       => $controls_manager::DIMENSIONS,
				'size_units' => array( 'px', '%' ),
				'selectors'  => array(
					'{{WRAPPER}} .avgv-nav-btn, {{WRAPPER}} .avgv-lightbox-trigger' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			)
		);

		$this->add_control(
			'arrow_edge_offset',
			array(
				'label'      => __( 'Arrow Edge Offset', 'avgv' ),
				'type'       => $controls_manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 0,
						'max' => 40,
					),
				),
				'default'    => array(
					'unit' => 'px',
					'size' => 10,
				),
				'selectors'  => array(
					'{{WRAPPER}} .avgv-nav-prev' => 'left: {{SIZE}}{{UNIT}};',
					'{{WRAPPER}} .avgv-nav-next' => 'right: {{SIZE}}{{UNIT}};',
				),
				'condition'  => array(
					'enable_arrows' => 'yes',
				),
			)
		);

		if ( class_exists( '\Elementor\Group_Control_Border' ) ) {
			$this->add_group_control(
				\Elementor\Group_Control_Border::get_type(),
				array(
					'name'     => 'arrow_border',
					'selector' => '{{WRAPPER}} .avgv-nav-btn, {{WRAPPER}} .avgv-lightbox-trigger',
				)
			);
		}

		if ( class_exists( '\Elementor\Group_Control_Box_Shadow' ) ) {
			$this->add_group_control(
				\Elementor\Group_Control_Box_Shadow::get_type(),
				array(
					'name'     => 'arrow_box_shadow',
					'selector' => '{{WRAPPER}} .avgv-nav-btn, {{WRAPPER}} .avgv-lightbox-trigger',
				)
			);
		}

		$this->add_control(
			'lightbox_trigger_heading',
			array(
				'label'     => __( 'Lightbox Trigger Overrides', 'avgv' ),
				'type'      => $controls_manager::HEADING,
				'separator' => 'before',
				'condition' => array(
					'enable_lightbox' => 'yes',
				),
			)
		);

		$this->add_control(
			'lightbox_trigger_bg_color',
			array(
				'label'     => __( 'Lightbox Button Background', 'avgv' ),
				'type'      => $controls_manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .avgv-lightbox-trigger' => 'background-color: {{VALUE}};',
				),
				'condition' => array(
					'enable_lightbox' => 'yes',
				),
			)
		);

		$this->add_control(
			'lightbox_trigger_color',
			array(
				'label'     => __( 'Lightbox Icon Color', 'avgv' ),
				'type'      => $controls_manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .avgv-lightbox-trigger' => 'color: {{VALUE}};',
				),
				'condition' => array(
					'enable_lightbox' => 'yes',
				),
			)
		);

		$this->add_control(
			'lightbox_trigger_offset',
			array(
				'label'      => __( 'Lightbox Button Offset', 'avgv' ),
				'type'       => $controls_manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 0,
						'max' => 40,
					),
				),
				'default'    => array(
					'unit' => 'px',
					'size' => 10,
				),
				'selectors'  => array(
					'{{WRAPPER}} .avgv-lightbox-trigger' => 'top: {{SIZE}}{{UNIT}}; right: {{SIZE}}{{UNIT}};',
				),
				'condition'  => array(
					'enable_lightbox' => 'yes',
				),
			)
		);

		$this->end_controls_section();

		// =====================================================================
		// STYLE TAB: Video Play Button & Badge
		// =====================================================================
		$this->start_controls_section(
			'avgv_section_style_video',
			array(
				'label' => __( 'Video Play Button & Badge', 'avgv' ),
				'tab'   => $controls_manager::TAB_STYLE,
			)
		);

		$this->add_control(
			'video_play_bg_color',
			array(
				'label'     => __( 'Play Button Background', 'avgv' ),
				'type'      => $controls_manager::COLOR,
				'default'   => 'rgba(0,0,0,0.72)',
				'selectors' => array(
					'{{WRAPPER}} .avgv-video-play-trigger' => 'background-color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'video_play_hover_bg_color',
			array(
				'label'     => __( 'Play Button Hover Background', 'avgv' ),
				'type'      => $controls_manager::COLOR,
				'default'   => 'rgba(0,0,0,0.9)',
				'selectors' => array(
					'{{WRAPPER}} .avgv-video-play-trigger:hover' => 'background-color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'video_play_icon_color',
			array(
				'label'     => __( 'Play Icon Color', 'avgv' ),
				'type'      => $controls_manager::COLOR,
				'default'   => '#ffffff',
				'selectors' => array(
					'{{WRAPPER}} .avgv-play-icon' => 'border-left-color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'video_play_size',
			array(
				'label'      => __( 'Play Button Size', 'avgv' ),
				'type'       => $controls_manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 40,
						'max' => 96,
					),
				),
				'default'    => array(
					'unit' => 'px',
					'size' => 64,
				),
				'selectors'  => array(
					'{{WRAPPER}} .avgv-video-play-trigger' => 'width: {{SIZE}}{{UNIT}}; height: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_control(
			'thumb_video_badge_bg',
			array(
				'label'     => __( 'Thumbnail Video Badge Background', 'avgv' ),
				'type'      => $controls_manager::COLOR,
				'default'   => 'rgba(0,0,0,0.75)',
				'selectors' => array(
					'{{WRAPPER}} .avgv-thumb-play-badge' => 'background-color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'thumb_video_badge_color',
			array(
				'label'     => __( 'Thumbnail Video Badge Icon Color', 'avgv' ),
				'type'      => $controls_manager::COLOR,
				'default'   => '#ffffff',
				'selectors' => array(
					'{{WRAPPER}} .avgv-thumb-play-badge' => 'color: {{VALUE}};',
				),
			)
		);

		$this->end_controls_section();

		// =====================================================================
		// STYLE TAB: Fullscreen Lightbox
		// =====================================================================
		$this->start_controls_section(
			'avgv_section_style_lightbox',
			array(
				'label'     => __( 'Fullscreen Lightbox', 'avgv' ),
				'tab'       => $controls_manager::TAB_STYLE,
				'condition' => array(
					'enable_lightbox' => 'yes',
				),
			)
		);

		$this->add_control(
			'lightbox_backdrop_color',
			array(
				'label'     => __( 'Backdrop Color', 'avgv' ),
				'type'      => $controls_manager::COLOR,
				'default'   => 'rgba(0,0,0,0.9)',
				'selectors' => array(
					'{{WRAPPER}} .avgv-lightbox-backdrop' => 'background-color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'lightbox_nav_bg_color',
			array(
				'label'     => __( 'Controls Background', 'avgv' ),
				'type'      => $controls_manager::COLOR,
				'default'   => 'rgba(255,255,255,0.16)',
				'selectors' => array(
					'{{WRAPPER}} .avgv-lightbox-close, {{WRAPPER}} .avgv-lightbox-prev, {{WRAPPER}} .avgv-lightbox-next' => 'background-color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'lightbox_nav_color',
			array(
				'label'     => __( 'Controls Icon Color', 'avgv' ),
				'type'      => $controls_manager::COLOR,
				'default'   => '#ffffff',
				'selectors' => array(
					'{{WRAPPER}} .avgv-lightbox-close, {{WRAPPER}} .avgv-lightbox-prev, {{WRAPPER}} .avgv-lightbox-next' => 'color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'lightbox_counter_color',
			array(
				'label'     => __( 'Counter Text Color', 'avgv' ),
				'type'      => $controls_manager::COLOR,
				'default'   => '#ffffff',
				'selectors' => array(
					'{{WRAPPER}} .avgv-lightbox-counter' => 'color: {{VALUE}};',
				),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Resolve current WooCommerce product for live page or Elementor editor preview.
	 *
	 * @return \WC_Product|null
	 */
	private function get_current_product() {
		global $product, $post;

		if ( $product && is_object( $product ) && method_exists( $product, 'get_id' ) ) {
			return $product;
		}

		if ( function_exists( 'wc_get_product' ) ) {
			$queried_id = function_exists( 'get_queried_object_id' ) ? absint( get_queried_object_id() ) : 0;
			if ( $queried_id ) {
				$maybe = wc_get_product( $queried_id );
				if ( $maybe ) {
					return $maybe;
				}
			}

			if ( $post && isset( $post->ID ) ) {
				$maybe = wc_get_product( absint( $post->ID ) );
				if ( $maybe ) {
					return $maybe;
				}
			}

			// In Elementor editor preview, pick the most recent variable product for a realistic preview.
			if ( class_exists( '\Elementor\Plugin' ) && \Elementor\Plugin::$instance->editor->is_edit_mode() ) {
				$sample_ids = wc_get_products(
					array(
						'type'   => 'variable',
						'limit'  => 1,
						'status' => 'publish',
						'return' => 'ids',
					)
				);
				if ( ! empty( $sample_ids ) ) {
					return wc_get_product( absint( $sample_ids[0] ) );
				}
			}
		}

		return null;
	}

	/**
	 * Render the Elementor gallery widget on the frontend and editor preview.
	 *
	 * @return void
	 */
	protected function render() {
		$product = $this->get_current_product();
		$plugin  = Plugin::instance();

		if ( ! $product ) {
			if ( class_exists( '\Elementor\Plugin' ) && \Elementor\Plugin::$instance->editor->is_edit_mode() ) {
				echo '<div class="avgv-elementor-placeholder" style="padding:32px;text-align:center;border:1px dashed #c3c4c7;background:#f8f8f8;">'
					. esc_html__( 'Smart Variation Gallery: Preview appears on variable product templates.', 'avgv' )
					. '</div>';
			}
			return;
		}

		$is_edit_mode = class_exists( '\Elementor\Plugin' ) && \Elementor\Plugin::$instance->editor->is_edit_mode();
		if ( ! $is_edit_mode && function_exists( 'post_password_required' ) && post_password_required( $product->get_id() ) ) {
			return;
		}

		// Ensure frontend assets + config payload are enqueued even on custom Elementor templates.
		if ( $plugin->frontend ) {
			$plugin->frontend->enqueue_assets_for_product( $product, true );
		}

		$w                    = $this->get_settings_for_display();
		$desktop_layout       = sanitize_key( $w['gallery_layout'] ?? 'slider-bottom' );
		$mobile_layout        = sanitize_key( $w['mobile_layout'] ?? 'slider-bottom' );
		$transition           = sanitize_key( $w['transition_effect'] ?? 'fade' );
		$aspect_ratio         = sanitize_key( $w['image_aspect_ratio'] ?? 'auto' );
		$thumb_aspect_ratio   = sanitize_key( $w['thumb_aspect_ratio'] ?? '3-4' );
		$image_fit            = sanitize_key( $w['image_fit'] ?? 'cover' );
		$display_mode         = sanitize_key( $w['display_mode'] ?? 'inherit' );
		$enable_zoom          = 'yes' === ( $w['enable_zoom'] ?? 'yes' );
		$enable_lightbox      = 'yes' === ( $w['enable_lightbox'] ?? 'yes' );
		$enable_arrows        = 'yes' === ( $w['enable_arrows'] ?? 'yes' );
		$enable_thumbnails    = 'yes' === ( $w['enable_thumbnails'] ?? 'yes' );
		$enable_thumb_arrows  = 'yes' === ( $w['enable_thumb_arrows'] ?? 'yes' );
		$thumb_arrow_position = sanitize_key( $w['thumb_arrow_position'] ?? 'sides' );
		$visible_desktop      = max( 1, min( 10, absint( $w['visible_thumbs_desktop'] ?? 3 ) ) );
		$visible_mobile       = max( 1, min( 8, absint( $w['visible_thumbs_mobile'] ?? 3 ) ) );

		$is_slider_desktop = in_array( $desktop_layout, array( 'slider-bottom', 'slider-left', 'slider-right' ), true );
		$thumb_pos_desktop = $is_slider_desktop ? str_replace( 'slider-', '', $desktop_layout ) : 'bottom';
		$is_slider_mobile  = in_array( $mobile_layout, array( 'slider-bottom', 'slider-left', 'slider-right' ), true );
		$thumb_pos_mobile  = $is_slider_mobile ? str_replace( 'slider-', '', $mobile_layout ) : 'bottom';

		$default_attrs = method_exists( $product, 'get_default_attributes' ) ? (array) $product->get_default_attributes() : array();
		$initial       = $plugin->gallery_resolver->resolve( $product, 0, $default_attrs );
		$items         = ! empty( $initial['items'] ) ? $initial['items'] : array( $plugin->media_manager->get_placeholder_item() );

		$wrapper_classes = array(
			'woocommerce-product-gallery',
			'avgv-gallery',
			'avgv-elementor-widget-gallery',
			'avgv-layout-' . $desktop_layout,
			'avgv-mobile-layout-' . $mobile_layout,
			'avgv-thumb-pos-desktop-' . $thumb_pos_desktop,
			'avgv-thumb-pos-mobile-' . $thumb_pos_mobile,
			'avgv-transition-' . $transition,
			'avgv-ratio-' . $aspect_ratio,
			'avgv-thumb-ratio-' . $thumb_aspect_ratio,
			'avgv-fit-' . $image_fit,
			$enable_zoom ? 'avgv-zoom-enabled' : 'avgv-zoom-disabled',
		);

		$widget_overrides = array(
			'layout'               => $desktop_layout,
			'mobileLayout'         => $mobile_layout,
			'enableZoom'           => $enable_zoom,
			'enableLightbox'       => $enable_lightbox,
			'enableArrows'         => $enable_arrows && $is_slider_desktop,
			'enableThumbnails'     => $enable_thumbnails && $is_slider_desktop,
			'enableThumbArrows'    => $enable_thumb_arrows && $is_slider_desktop,
			'thumbArrowPosition'   => $thumb_arrow_position,
			'desktopThumbPosition' => $thumb_pos_desktop,
			'mobileThumbPosition'  => $thumb_pos_mobile,
			'desktopVisibleThumbs' => $visible_desktop,
			'mobileVisibleThumbs'  => $visible_mobile,
		);
		if ( in_array( $display_mode, array( 'replace', 'append' ), true ) ) {
			$widget_overrides['displayMode'] = $display_mode;
		}

		$inline_vars = sprintf(
			'--avgv-visible-desktop:%d;--avgv-visible-mobile:%d;',
			$visible_desktop,
			$visible_mobile
		);

		$resolve_color = static function ( $key ) use ( $w ) {
			$val = '';
			if ( ! empty( $w[ $key ] ) && is_string( $w[ $key ] ) ) {
				$val = trim( $w[ $key ] );
			} elseif ( ! empty( $w['__globals__'][ $key ] ) && is_string( $w['__globals__'][ $key ] ) ) {
				if ( preg_match( '/id=([a-zA-Z0-9_-]+)/', $w['__globals__'][ $key ], $m ) ) {
					$val = 'var(--e-global-color-' . $m[1] . ')';
				}
			}
			if ( '' === $val ) {
				return '';
			}
			if (
				'transparent' === strtolower( $val ) ||
				preg_match( '/^#[0-9a-fA-F]{3,8}$/', $val ) ||
				preg_match( '/^(?:rgba?|hsla?)\(\s*[0-9.%\s,\/]+\s*\)$/i', $val ) ||
				preg_match( '/^var\(--e-global-color-[a-zA-Z0-9_-]+\)$/', $val )
			) {
				return $val;
			}
			return '';
		};

		$color_var_map = array(
			'thumb_border_color'        => '--avgv-thumb-border-color',
			'thumb_hover_border_color'  => '--avgv-thumb-hover-border-color',
			'thumb_active_border_color' => '--avgv-thumb-active-border-color',
		);
		foreach ( $color_var_map as $setting_key => $css_var ) {
			$val = $resolve_color( $setting_key );
			if ( '' !== $val ) {
				$inline_vars .= $css_var . ':' . $val . ';';
			}
		}

		if ( ! empty( $w['thumb_border_style'] ) && is_string( $w['thumb_border_style'] ) ) {
			$inline_vars .= '--avgv-thumb-border-style:' . sanitize_key( $w['thumb_border_style'] ) . ';';
		}

		if ( isset( $w['thumb_border_width']['size'] ) && '' !== $w['thumb_border_width']['size'] ) {
			$bw_unit      = ! empty( $w['thumb_border_width']['unit'] ) ? sanitize_key( $w['thumb_border_width']['unit'] ) : 'px';
			$inline_vars .= '--avgv-thumb-border-width:' . floatval( $w['thumb_border_width']['size'] ) . $bw_unit . ';';
		}

		if ( isset( $w['thumb_active_border_width']['size'] ) && '' !== $w['thumb_active_border_width']['size'] ) {
			$abw_unit     = ! empty( $w['thumb_active_border_width']['unit'] ) ? sanitize_key( $w['thumb_active_border_width']['unit'] ) : 'px';
			$inline_vars .= '--avgv-thumb-active-border-width:' . floatval( $w['thumb_active_border_width']['size'] ) . $abw_unit . ';';
		}

		$opacity_var_map = array(
			'thumb_opacity'        => '--avgv-thumb-opacity',
			'thumb_hover_opacity'  => '--avgv-thumb-hover-opacity',
			'thumb_active_opacity' => '--avgv-thumb-active-opacity',
		);
		foreach ( $opacity_var_map as $setting_key => $css_var ) {
			if ( isset( $w[ $setting_key ]['size'] ) && '' !== $w[ $setting_key ]['size'] ) {
				$inline_vars .= $css_var . ':' . floatval( $w[ $setting_key ]['size'] ) . ';';
			}
		}

		$needs_slider_ui = $is_slider_desktop || $is_slider_mobile;
		?>
		<div class="<?php echo esc_attr( implode( ' ', array_map( 'sanitize_html_class', $wrapper_classes ) ) ); ?>"
			data-product-id="<?php echo esc_attr( (string) $product->get_id() ); ?>"
			data-widget-settings="<?php echo esc_attr( wp_json_encode( $widget_overrides ) ); ?>"
			style="<?php echo esc_attr( $inline_vars ); ?>"
			role="region"
			aria-label="<?php esc_attr_e( 'Product gallery', 'avgv' ); ?>">

			<div class="avgv-gallery-layout">
				<div class="avgv-main-stage">
					<div class="avgv-slides-viewport" tabindex="0">
						<?php
						if ( $is_slider_desktop ) {
							$first_item = $items[0];
							$this->render_media_item( $first_item, 0, true );
						} else {
							foreach ( $items as $idx => $item ) {
								$this->render_media_item( $item, $idx, false );
							}
						}
						?>
					</div>

					<?php
					$main_arrow_style  = sanitize_key( $w['main_arrow_icon_style'] ?? 'angle' );
					$thumb_arrow_style = sanitize_key( $w['thumb_arrow_icon_style'] ?? 'arrow' );
					$main_prev_html    = $this->render_arrow_icon_html( $main_arrow_style, 'prev', $w['main_prev_icon'] ?? array() );
					$main_next_html    = $this->render_arrow_icon_html( $main_arrow_style, 'next', $w['main_next_icon'] ?? array() );
					$thumb_prev_icon_html   = $this->render_arrow_icon_html( $thumb_arrow_style, 'prev', $w['thumb_prev_icon'] ?? array() );
					$thumb_next_icon_html   = $this->render_arrow_icon_html( $thumb_arrow_style, 'next', $w['thumb_next_icon'] ?? array() );
					$thumb_icon_auto_rotate = ( 'custom' !== $thumb_arrow_style );
					?>
					<?php if ( $enable_arrows && $needs_slider_ui ) : ?>
						<button type="button" class="avgv-nav-btn avgv-nav-prev" aria-label="<?php esc_attr_e( 'Previous media', 'avgv' ); ?>" <?php echo ( ! $is_slider_desktop || count( $items ) <= 1 ) ? 'hidden' : ''; ?>>
							<span class="avgv-arrow-icon" aria-hidden="true"><?php echo $main_prev_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
						</button>
						<button type="button" class="avgv-nav-btn avgv-nav-next" aria-label="<?php esc_attr_e( 'Next media', 'avgv' ); ?>" <?php echo ( ! $is_slider_desktop || count( $items ) <= 1 ) ? 'hidden' : ''; ?>>
							<span class="avgv-arrow-icon" aria-hidden="true"><?php echo $main_next_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
						</button>
					<?php endif; ?>
				</div>

				<?php
				if ( $enable_thumbnails && $needs_slider_ui ) {
					include AVGV_PLUGIN_DIR . 'templates/thumbnails.php';
				}
				?>
			</div>

			<?php if ( $enable_lightbox ) : ?>
				<div class="avgv-lightbox" hidden role="dialog" aria-modal="true" aria-label="<?php esc_attr_e( 'Product media viewer', 'avgv' ); ?>">
					<div class="avgv-lightbox-backdrop"></div>
					<div class="avgv-lightbox-dialog">
						<button type="button" class="avgv-lightbox-close" aria-label="<?php esc_attr_e( 'Close fullscreen view', 'avgv' ); ?>">&times;</button>
						<button type="button" class="avgv-lightbox-prev" aria-label="<?php esc_attr_e( 'Previous media', 'avgv' ); ?>">&#10094;</button>
						<div class="avgv-lightbox-content"></div>
						<button type="button" class="avgv-lightbox-next" aria-label="<?php esc_attr_e( 'Next media', 'avgv' ); ?>">&#10095;</button>
						<div class="avgv-lightbox-counter" aria-live="polite"></div>
					</div>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Render preset SVG or custom Elementor icon HTML for gallery navigation arrows.
	 *
	 * @param string $style       Icon style key (angle|chevron|arrow|caret|custom).
	 * @param string $direction   Arrow direction (prev|next).
	 * @param array  $custom_icon Elementor ICONS control value.
	 * @return string Safe HTML markup.
	 */
	private function render_arrow_icon_html( $style, $direction = 'prev', $custom_icon = array() ) {
		if ( 'custom' === $style && ! empty( $custom_icon['value'] ) && class_exists( '\Elementor\Icons_Manager' ) ) {
			ob_start();
			\Elementor\Icons_Manager::render_icon( $custom_icon, array( 'aria-hidden' => 'true' ) );
			$rendered = trim( (string) ob_get_clean() );
			if ( '' !== $rendered ) {
				return $rendered;
			}
		}

		$is_prev = ( 'prev' === $direction );

		switch ( $style ) {
			case 'arrow':
				return $is_prev
					? '<svg class="avgv-icon-svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><line x1="19" y1="12" x2="5" y2="12"/><polyline points="12 19 5 12 12 5"/></svg>'
					: '<svg class="avgv-icon-svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><line x1="5" y1="12" x2="19" y2="12"/><polyline points="12 5 19 12 12 19"/></svg>';

			case 'chevron':
				return $is_prev
					? '<svg class="avgv-icon-svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><polyline points="15 18 9 12 15 6"/></svg>'
					: '<svg class="avgv-icon-svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 18 15 12 9 6"/></svg>';

			case 'caret':
				return $is_prev
					? '<svg class="avgv-icon-svg" viewBox="0 0 24 24" fill="currentColor"><polygon points="15 6 7 12 15 18"/></svg>'
					: '<svg class="avgv-icon-svg" viewBox="0 0 24 24" fill="currentColor"><polygon points="9 6 17 12 9 18"/></svg>';

			case 'angle':
			default:
				return $is_prev
					? '<svg class="avgv-icon-svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><polyline points="15 18 9 12 15 6"/></svg>'
					: '<svg class="avgv-icon-svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 18 15 12 9 6"/></svg>';
		}
	}

	/**
	 * Render a single image or video slide/grid item.
	 *
	 * @param array $item      Hydrated media item.
	 * @param int   $index     Slide index.
	 * @param bool  $is_slider Whether rendering in slider mode.
	 * @return void
	 */
	private function render_media_item( array $item, $index, $is_slider ) {
		$item_class = $is_slider ? 'avgv-slide is-active' : 'avgv-slide avgv-grid-item is-active';

		if ( 'image' === ( $item['media_type'] ?? 'image' ) ) :
			?>
			<div class="<?php echo esc_attr( $item_class ); ?>" data-index="<?php echo esc_attr( (string) $index ); ?>" data-media-type="image">
				<img class="avgv-main-image <?php echo 0 === (int) $index ? 'wp-post-image' : ''; ?>"
					src="<?php echo esc_url( $item['src'] ); ?>"
					<?php if ( ! empty( $item['srcset'] ) ) : ?>
						srcset="<?php echo esc_attr( $item['srcset'] ); ?>"
					<?php endif; ?>
					<?php if ( ! empty( $item['sizes'] ) ) : ?>
						sizes="<?php echo esc_attr( $item['sizes'] ); ?>"
					<?php endif; ?>
					data-full-src="<?php echo esc_url( $item['full_src'] ?? $item['src'] ); ?>"
					alt="<?php echo esc_attr( $item['alt'] ?? '' ); ?>"
					<?php echo $index > 0 ? 'loading="lazy"' : ''; ?>
					decoding="async" />
			</div>
			<?php
		else :
			?>
			<div class="<?php echo esc_attr( $item_class . ' avgv-slide-video' ); ?>" data-index="<?php echo esc_attr( (string) $index ); ?>" data-media-type="<?php echo esc_attr( $item['media_type'] ); ?>">
				<div class="avgv-video-facade">
					<?php if ( ! empty( $item['poster_url'] ) ) : ?>
						<img class="avgv-video-poster" src="<?php echo esc_url( $item['poster_url'] ); ?>" alt="<?php echo esc_attr( $item['alt'] ?? '' ); ?>" />
					<?php endif; ?>
					<button type="button" class="avgv-video-play-trigger" aria-label="<?php esc_attr_e( 'Play video', 'avgv' ); ?>">
						<span class="avgv-play-icon" aria-hidden="true"></span>
					</button>
				</div>
			</div>
			<?php
		endif;
	}
}
