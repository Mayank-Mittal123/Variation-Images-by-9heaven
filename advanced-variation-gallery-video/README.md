# Smart Variation Gallery for WooCommerce

**Version:** 1.2.2  
**Author:** [9heaven](https://www.9heaven.in/)  
**Text Domain:** `avgv`  
**License:** GPL v2 or later  
**Requires:** WordPress 5.8+, WooCommerce 6.0+, PHP 7.4+

A lightweight, secure, performance-optimized WooCommerce plugin for managing variation images, videos, and product-specific attribute galleries. Primarily optimized for variable products with approximately 20 variations per product without imposing any hard variation limit.

---

## 1. Installation Instructions

1. Download `advanced-variation-gallery-video.zip`.
2. Navigate to **WordPress → Plugins → Add New Plugin**.
3. Click **Upload Plugin**.
4. Upload `advanced-variation-gallery-video.zip`.
5. Activate the plugin.
6. Navigate to **WooCommerce → Variation Gallery**.
7. Configure global settings (General, Gallery, Desktop, Mobile, Video, Advanced) and click **Save Settings**.
8. Open a variable product in **Products → Edit**.
9. Configure individual variation galleries under **Product Data → Variations**, or reusable product-specific attribute galleries under **Product Data → Attribute Galleries**.
10. Save the product and verify frontend gallery switching, zoom, lightbox, and video playback.

---

## 2. Configuration Guide

### Global Settings (`WooCommerce → Variation Gallery`)

- **General:** Enable/disable the plugin, variation galleries, attribute galleries, wildcard galleries, and video support.
- **Gallery:** Configure Gallery Priority (`Variation Gallery First` or `Attribute Gallery First`), Fallback Behavior, Display Mode (`Replace` or `Append` with automatic deduplication), Transition Effect (`Fade`, `Slide`, `None`), Image Zoom, Lightbox, Navigation Arrows, and Thumbnail Navigation.
- **Desktop:** Configure Thumbnail Position (`Bottom`, `Left`, `Right`), Visible Thumbnails, Thumbnail Width (px), and Thumbnail Spacing (px).
- **Mobile:** Configure Thumbnail Position, Swipe Navigation, Visible Thumbnails, Navigation Arrows, and Mobile Lightbox.
- **Video:** Configure Autoplay (**disabled by default**), Mute, Loop, Playback Controls, Lazy Video Loading, and Inline Mobile Playback.
- **Advanced:** Enable Lazy Loading, Compatibility Mode (non-invasive fallback for themes with custom gallery templates), and opt-in Delete Plugin Data on Uninstall.

### Product-Specific Attribute Galleries

In **Product Data → Attribute Galleries**:
1. Optionally override **Gallery Priority**, **Gallery Display Mode**, or **Desktop Thumbnail Position** for the current product.
2. Choose any product attribute (global `pa_*` or custom product attribute) or **Any Attribute**.
3. Choose a specific value (e.g., `Red`) or its dynamic wildcard (e.g., `Any Color`, `Any Material`).
4. Click **Add Attribute Gallery** and attach images, self-hosted videos, or YouTube/Vimeo URLs.
5. Drag-and-drop media tiles to reorder media, and drag rule headers or adjust numeric **Priority** values (lower = higher priority) to control rule precedence.

---

## 3. Technical Documentation

### Gallery Priority Hierarchy (Default: `variation_first`)

1. Individual Variation Gallery (`_avgv_variation_gallery`)
2. Exact Attribute Value Gallery (e.g., `Color: Red`)
3. Specific Attribute Wildcard Gallery (e.g., `Color: Any Color` — only matches when Color is selected; unselected attributes never trigger a wildcard)
4. Any Attribute Gallery (`__any_attribute__`)
5. Native WooCommerce Variation Featured Image
6. Parent Product Featured Image and Gallery
7. WooCommerce Placeholder Image

When set to `attribute_first`, tiers 2–4 are evaluated before tier 1. Empty galleries, invalid media, and deleted attachments are skipped automatically.

### Database Architecture (No Custom Tables)

- `_avgv_variation_gallery` (variation post meta): ordered array of structured media records (`media_type`, `attachment_id`, `external_video_url`, `poster_attachment_id`, `sort_order`).
- `_avgv_attribute_galleries` (parent product post meta): ordered array of product-specific rule records (`id`, `attribute`, `value`, `priority`, `order`, `media`).
- `_avgv_gallery_priority` (parent product post meta): optional per-product priority override.
- `_avgv_product_settings` (parent product post meta): optional per-product display/UI overrides.
- `avgv_settings` (`wp_options`): single serialized global settings array.

### Developer Hooks

- **Actions:** `avgv_activated`, `avgv_deactivated`, `avgv_init`, `avgv_variation_gallery_saved`, `avgv_attribute_galleries_saved`
- **Filters:** `avgv_settings`, `avgv_product_effective_settings`, `avgv_variation_gallery_items`, `avgv_attribute_gallery_rules`, `avgv_resolved_gallery`, `avgv_product_has_custom_galleries`

---

## 4. Plugin Folder Structure

```text
advanced-variation-gallery-video/
├── advanced-variation-gallery-video.php
├── uninstall.php
├── readme.txt
├── README.md
├── includes/
│   ├── class-plugin.php
│   ├── class-admin.php
│   ├── class-settings.php
│   ├── class-variation-gallery.php
│   ├── class-attribute-gallery.php
│   ├── class-gallery-resolver.php
│   ├── class-media-manager.php
│   ├── class-video-handler.php
│   └── class-frontend.php
├── assets/
│   ├── css/
│   │   ├── admin.css
│   │   └── frontend.css
│   └── js/
│       ├── admin.js
│       └── frontend.js
├── templates/
│   ├── gallery.php
│   └── thumbnails.php
├── languages/
│   └── avgv.pot
└── tests/
    ├── bootstrap.php
    ├── run-php-tests.php
    └── run-js-tests.js
```

---

## 5. Compatibility & Known Limitations

### Verified via Automated Tests (Non-Live Environment)
- PHP 8.3 syntax (`php -l`) and PHP 7.4+ language compatibility.
- JavaScript syntax (`node --check`) and client-side gallery resolver logic.
- Core PHP modules (Settings, Video Handler, Media Manager, Variation Gallery, Attribute Gallery, Gallery Resolver, Frontend AJAX validation, Uninstaller) tested against WordPress/WooCommerce unit shims.

### Intended Compatibility (Requires Live WordPress Verification)
- WordPress 5.8+, WooCommerce 6.0+, WooCommerce HPOS (`custom_order_tables` declared compatible), WordPress Multisite.
- Classic WooCommerce product gallery themes: Storefront, Astra, Flatsome, WoodMart, Blocksy.
- Elementor / Elementor Pro single product templates using the standard WooCommerce Product Images widget.
- Popular variation swatch plugins that dispatch native WooCommerce variation form events (`found_variation`, `show_variation`, `hide_variation`, `reset_data`, `woocommerce_variation_has_changed`).
- Cloudflare, CDNs, and page caching plugins (no user-specific HTML embedded; assets conditionally loaded).

### Known Limitations
- **Block-Based WooCommerce Product Gallery Block:** Full Site Editing (FSE) themes using the experimental WooCommerce Product Gallery Block bypass `single-product/product-image.php`. Use classic Product Image Gallery templates or enable **Compatibility Mode** for graceful fallback.
- **Heavily Customized Theme Galleries & Third-Party Lightboxes:** Themes that completely replace WooCommerce's `product-image.php` via custom hooks or bind their own lightbox scripts may require enabling **Compatibility Mode** or disabling the theme's duplicate lightbox.
- **Third-Party Swatch Plugins:** Swatch plugins that bypass standard WooCommerce `form.variations_form` `<select>` updates or omit standard variation events will not trigger partial attribute switching unless they sync the underlying `<select>` elements.

---

## 6. Changelog

### 1.0.0
- Initial production release implementing individual variation galleries, product-specific attribute galleries, Any Color / Any Attribute wildcards, 7-tier priority and fallback resolution, HTML5 & YouTube/Vimeo video support, global and product-level settings, responsive frontend gallery with zoom/lightbox/swipe/keyboard support, HPOS compatibility, and automated PHP/JS test suites.
