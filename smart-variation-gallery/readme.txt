=== Smart Variation Gallery ===
Contributors: 9heaven
Tags: woocommerce, variation gallery, product video, attribute gallery, wildcard gallery
Requires at least: 5.8
Tested up to: 6.7
Requires PHP: 7.4
WC requires at least: 6.0
WC tested up to: 9.6
Stable tag: 1.3.3
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Lightweight, secure WooCommerce plugin for managing variation images, videos, and product-specific attribute galleries with Any Color and Any Attribute wildcards.

== Description ==

**Smart Variation Gallery** eliminates repetitive variation gallery setup in WooCommerce. Optimized for variable products with approximately 20 variations (with no hard variation limit), it lets store administrators configure reusable, product-specific attribute galleries while preserving full individual variation gallery control.

= Key Features =

* **Individual Variation Galleries:** Assign multiple images and videos to any variation directly inside the WooCommerce variation editor with drag-and-drop sorting.
* **Product-Specific Attribute Galleries:** Dedicated *Attribute Galleries* tab in Product Data. Configure 4 Color galleries once and have them work automatically across all 5 Sizes (20 variations).
* **Any Color & Dynamic Attribute Wildcards:** Dynamically generates `Any Color`, `Any Size`, `Any Material`, etc. Specific values always override wildcards; unselected attributes never trigger wildcard matches.
* **Any Attribute Universal Wildcard:** Product-specific fallback gallery when no higher-priority rule matches.
* **Configurable 7-Tier Priority & Fallback:** Choose *Variation Gallery First* or *Attribute Gallery First*, plus *Replace* or *Append* (auto-deduplicated) display modes.
* **Video Support:** Self-hosted HTML5 (MP4, WebM, Ogg) and allowlisted YouTube/Vimeo videos with custom poster thumbnails, lazy loading, and automatic pause/unload on slide or variation change.
* **Modern Responsive Storefront UI:** Hover zoom, fullscreen lightbox, mobile swipe gestures, mouse drag/wheel thumbnail sliding, keyboard navigation, and Elementor widget with full Style controls.
* **HPOS & Performance Ready:** Zero custom database tables, conditional asset loading, responsive `srcset`/`sizes`, and AJAX race-condition protection for large catalogs.

== Installation ==

1. Download `smart-variation-gallery.zip`.
2. Navigate to **WordPress -> Plugins -> Add New Plugin**.
3. Click **Upload Plugin**.
4. Upload `smart-variation-gallery.zip`.
5. Activate the plugin.
6. Navigate to **WooCommerce -> Variation Gallery**.
7. Configure global settings and click **Save Settings**.
8. Open any variable product in **Products -> Edit**.
9. Configure individual variation galleries under **Variations** or attribute galleries under **Attribute Galleries**.
10. Save/Update the product and verify dynamic gallery switching on the storefront.

== Frequently Asked Questions ==

= Does this plugin require a separate variation swatches plugin? =
No. It works independently with native WooCommerce dropdowns and is designed to coexist with popular swatch plugins that trigger standard WooCommerce variation events.

= Will my data be deleted if I deactivate the plugin? =
No. Deactivating the plugin immediately restores WooCommerce's native product gallery while preserving all saved gallery configurations. Data is removed on uninstallation only if you explicitly enable **Delete Plugin Data on Uninstall** under *WooCommerce -> Variation Gallery -> Advanced*.

= Are arbitrary iframe codes allowed for videos? =
No. For security, only allowlisted YouTube and Vimeo URLs and native HTML5 MP4/WebM/Ogg attachments are accepted.

== Changelog ==

= 1.3.3 =
* Removed floating fullscreen lightbox icon overlay on main product images.
* Fixed JetProductGallery AJAX variation loading on products with > 30 variations (BUG-001).
* Fixed invalid variation combination reset being overwritten by attribute change handler (BUG-002).
* Fixed Elementor mobile slider layout when desktop layout is Grid or Stacked (BUG-003).
* Added per-product `window.avgvFrontendConfigs[productId]` map for multi-gallery pages (BUG-004).
* Fixed double `wp_unslash()` in JSON sanitizers, added `is_string()` POST guards, validated inline CSS colors in Elementor widget, escaped all HTML interpolations in `buildGalleryShell()`, validated admin thumbnail URL schemes, added responsive `srcset`/`sizes` on thumbnails, supported `variable-subscription` products, hardened Multisite uninstall with `try/finally`, and moved `load_plugin_textdomain()` to `init`.

= 1.3.2 =
* Fixed frontend CSS loading in `<head>` before Elementor per-post styles and added WooCommerce `.images` image height overrides.

= 1.3.1 =
* Security: Fixed quote-unsafe HTML attribute escaping in JetProductGallery adapter (XSS), enforced password-protected product checks, restricted public AJAX endpoint to published variable products and published variations, and guarded malformed JSON saves.
* Compatibility: Added PHP-to-JS attribute value map for apostrophes, accented characters, and non-ASCII attribute labels; added WooCommerce `images` class on classic gallery template; allowed Shop Managers to save plugin settings; guarded legacy Elementor hook for Elementor < 3.5; added `Requires Plugins: woocommerce` header.
* Performance & UX: Batched variation meta cache priming, fixed Multisite uninstall for >100 sites, preserved unlisted Vimeo privacy hashes, respected video Mute setting on user click, prevented stale AJAX overwrites, and added lightbox keyboard focus trap & focus restoration.

= 1.3.0 =
* Added full-height aspect-ratio vertical thumbnail columns, mouse drag & wheel sliding on thumbnails, and comprehensive Elementor Style controls.

= 1.0.0 =
* Initial production release.
* Added individual variation image and video galleries inside WooCommerce variation editor.
* Added product-specific Attribute Galleries tab with global and custom attribute detection.
* Added dynamic Any <Attribute> (e.g., Any Color) and Any Attribute wildcard support.
* Added 7-tier gallery priority engine with Variation First / Attribute First and Replace / Append modes.
* Added self-hosted HTML5 (MP4, WebM, Ogg) and allowlisted YouTube/Vimeo video support with lazy loading and auto-pause.
* Added WooCommerce -> Variation Gallery global settings page and product-level overrides.
* Added responsive frontend gallery with hover zoom, fullscreen lightbox, touch swipe, and keyboard accessibility.
* Declared WooCommerce HPOS compatibility.
