/**
 * Advanced Variation Gallery & Video - Frontend Gallery & Variation Engine
 *
 * Lightweight, zero-dependency (beyond WooCommerce's jQuery) gallery controller
 * supporting dynamic variation switching, partial attribute matching, wildcards,
 * lazy video playback with auto-pause, hover zoom, touch swipe, keyboard
 * accessibility, fullscreen lightbox, and AJAX race-condition protection.
 */
(function (root, factory) {
	if (typeof module === 'object' && module.exports) {
		module.exports = factory(null);
	} else {
		var api = factory(root.jQuery);
		root.AVGVResolver = api.Resolver;
	}
})(typeof window !== 'undefined' ? window : globalThis, function ($) {
	'use strict';

	function escHtml(str) {
		return String(str == null ? '' : str)
			.replace(/&/g, '&amp;')
			.replace(/</g, '&lt;')
			.replace(/>/g, '&gt;')
			.replace(/"/g, '&quot;')
			.replace(/'/g, '&#039;');
	}

	/* =========================================================================
	 * Pure Gallery Resolver (shared by frontend runtime and unit tests)
	 * ========================================================================= */
	var Resolver = {
		normalizeAttrKey: function (key, anyAttrKey) {
			var k = String(key || '').trim();
			try {
				k = decodeURIComponent(k);
			} catch (e) {
				// Keep raw string if not valid URI encoding.
			}
			if (k === anyAttrKey) {
				return anyAttrKey;
			}
			if (k.indexOf('attribute_') === 0) {
				k = k.slice('attribute_'.length);
			}
			return k.toLowerCase().replace(/[^a-z0-9_-]+/g, '-').replace(/^-+|-+$/g, '');
		},

		normalizeAttrVal: function (val, wildcardVal, valueMap) {
			var v = String(val || '').trim();
			try {
				v = decodeURIComponent(v);
			} catch (e) {
				// Keep raw string if not valid URI encoding.
			}
			if (v === wildcardVal) {
				return wildcardVal;
			}
			if (valueMap && typeof valueMap === 'object') {
				if (Object.prototype.hasOwnProperty.call(valueMap, v)) {
					return valueMap[v];
				}
				var lowerV = v.toLowerCase();
				var mapKeys = Object.keys(valueMap);
				for (var i = 0; i < mapKeys.length; i++) {
					if (mapKeys[i].toLowerCase() === lowerV) {
						return valueMap[mapKeys[i]];
					}
				}
			}
			return v.toLowerCase().replace(/[^a-z0-9_-]+/g, '-').replace(/^-+|-+$/g, '');
		},

		normalizeSelectedAttributes: function (rawAttrs, anyAttrKey, wildcardVal, valueMap) {
			var out = {};
			if (!rawAttrs || typeof rawAttrs !== 'object') {
				return out;
			}
			Object.keys(rawAttrs).forEach(function (rawKey) {
				var rawVal = rawAttrs[rawKey];
				if (rawVal == null) {
					return;
				}
				var trimmed = String(rawVal).trim();
				// Unselected attributes MUST NOT be treated as wildcard matches.
				if (!trimmed) {
					return;
				}
				var key = Resolver.normalizeAttrKey(rawKey, anyAttrKey);
				var val = Resolver.normalizeAttrVal(trimmed, wildcardVal, valueMap);
				if (key && val) {
					out[key] = val;
				}
			});
			return out;
		},

		dedupKey: function (item) {
			if (!item) {
				return '';
			}
			if (item.media_type === 'external_video') {
				return 'ext:' + String(item.external_video_url || '').toLowerCase();
			}
			if (item.attachment_id) {
				return 'att:' + String(item.attachment_id);
			}
			return 'src:' + String(item.src || item.video_url || '');
		},

		deduplicate: function (items) {
			var out = [];
			var seen = {};
			(items || []).forEach(function (item) {
				var k = Resolver.dedupKey(item);
				if (!k || seen[k]) {
					return;
				}
				seen[k] = true;
				out.push(item);
			});
			return out;
		},

		gallerySignature: function (items) {
			return (items || [])
				.map(function (item) {
					return Resolver.dedupKey(item);
				})
				.join('|');
		},

		matchAttributeRules: function (rules, selectedAttrs, tier, anyAttrKey, wildcardVal) {
			if (!Array.isArray(rules) || !rules.length) {
				return [];
			}

			for (var i = 0; i < rules.length; i++) {
				var rule = rules[i];
				if (!rule || !Array.isArray(rule.items) || !rule.items.length) {
					continue;
				}
				var rAttr = String(rule.attribute || '');
				var rVal = String(rule.value || '');
				var matched = false;

				if (tier === 'exact') {
					if (rAttr !== anyAttrKey && rVal !== wildcardVal && selectedAttrs[rAttr] === rVal) {
						matched = true;
					}
				} else if (tier === 'wildcard') {
					// Specific attribute wildcard (e.g., Any Color) only matches if that attribute IS selected.
					if (rAttr !== anyAttrKey && rVal === wildcardVal && Boolean(selectedAttrs[rAttr])) {
						matched = true;
					}
				} else if (tier === 'any_attribute') {
					if (rAttr === anyAttrKey) {
						matched = true;
					}
				}

				if (matched) {
					return rule.items.slice();
				}
			}

			return [];
		},

		resolve: function (config, variationData, rawSelectedAttrs) {
			var settings = config.settings || {};
			var anyAttrKey = config.anyAttributeKey || '__any_attribute__';
			var wildcardVal = config.wildcardValue || '__any__';
			var selectedAttrs = Resolver.normalizeSelectedAttributes(
				rawSelectedAttrs,
				anyAttrKey,
				wildcardVal,
				config.attributeValueMap
			);

			var hasVariation = Boolean(variationData && variationData.variation_id);
			var hasSelection = hasVariation || Object.keys(selectedAttrs).length > 0;

			var priorityMode = settings.galleryPriority || 'variation_first';
			var displayMode = settings.displayMode || 'replace';
			var fallbackMode = settings.fallbackBehavior || 'wc_default';

			var tiers =
				priorityMode === 'attribute_first'
					? ['exact_attribute', 'wildcard_attribute', 'any_attribute', 'variation']
					: ['variation', 'exact_attribute', 'wildcard_attribute', 'any_attribute'];

			var winningItems = [];
			var winningSource = '';

			if (hasSelection) {
				for (var t = 0; t < tiers.length; t++) {
					var tier = tiers[t];
					var candidate = [];

					if (
						tier === 'variation' &&
						settings.enableVariationGalleries !== false &&
						variationData &&
						Array.isArray(variationData.avgv_variation_gallery)
					) {
						candidate = variationData.avgv_variation_gallery.slice();
					} else if (
						tier === 'exact_attribute' &&
						settings.enableAttributeGalleries !== false &&
						Object.keys(selectedAttrs).length > 0
					) {
						candidate = Resolver.matchAttributeRules(
							config.attributeRules,
							selectedAttrs,
							'exact',
							anyAttrKey,
							wildcardVal
						);
					} else if (
						tier === 'wildcard_attribute' &&
						settings.enableAttributeGalleries !== false &&
						settings.enableWildcardGalleries !== false &&
						Object.keys(selectedAttrs).length > 0
					) {
						candidate = Resolver.matchAttributeRules(
							config.attributeRules,
							selectedAttrs,
							'wildcard',
							anyAttrKey,
							wildcardVal
						);
					} else if (
						tier === 'any_attribute' &&
						settings.enableAttributeGalleries !== false &&
						settings.enableWildcardGalleries !== false
					) {
						candidate = Resolver.matchAttributeRules(
							config.attributeRules,
							selectedAttrs,
							'any_attribute',
							anyAttrKey,
							wildcardVal
						);
					}

					if (candidate.length > 0) {
						winningItems = candidate;
						winningSource = tier;
						break;
					}
				}
			}

			// Append mode: append default parent gallery and deduplicate.
			if (winningItems.length > 0 && displayMode === 'append') {
				winningItems = Resolver.deduplicate(winningItems.concat(config.defaultGallery || []));
			}

			// Tier 5: Native WooCommerce Variation Featured Image.
			if (!winningItems.length && fallbackMode === 'wc_default' && variationData && variationData.avgv_native_image) {
				winningItems = Resolver.deduplicate(
					[variationData.avgv_native_image].concat(config.defaultGallery || [])
				);
				winningSource = 'native_variation_image';
			}

			// Tier 6: Parent Product Gallery.
			if (!winningItems.length && (fallbackMode === 'wc_default' || fallbackMode === 'parent_gallery')) {
				if (Array.isArray(config.defaultGallery) && config.defaultGallery.length > 0) {
					winningItems = config.defaultGallery.slice();
					winningSource = 'parent_product_gallery';
				}
			}

			// Tier 7: WooCommerce Placeholder.
			if (!winningItems.length && config.placeholderItem) {
				winningItems = [config.placeholderItem];
				winningSource = 'placeholder';
			}

			return {
				source: winningSource,
				items: winningItems
			};
		}
	};

	if (!$) {
		return { Resolver: Resolver };
	}

	/* =========================================================================
	 * Gallery UI Controller
	 * ========================================================================= */
	function AVGVGallery($root, config) {
		this.$root = $root;
		var widgetOverrides = {};
		var rawOverrides = $root.attr('data-widget-settings');
		if (rawOverrides) {
			try {
				widgetOverrides = JSON.parse(rawOverrides) || {};
			} catch (e) {
				widgetOverrides = {};
			}
		}
		this.config = $.extend(true, {}, config, {
			settings: $.extend({}, config.settings || {}, widgetOverrides)
		});
		this.settings = this.config.settings || {};
		this.i18n = this.config.i18n || {};
		this.items = (this.config.defaultGallery || []).slice();
		this.currentIndex = 0;
		this.thumbOffset = 0;
		this.currentSignature = '';
		this.ajaxSeq = 0;
		this.ajaxCache = {};
		this.lightboxOpen = false;
		this.touchStartX = 0;
		this.touchStartY = 0;

		this.$layout = $root.find('.avgv-gallery-layout');
		this.$mainStage = $root.find('.avgv-main-stage');
		this.$viewport = $root.find('.avgv-slides-viewport');
		this.$thumbsWrap = $root.find('.avgv-thumbnails-wrap');
		this.$thumbViewport = $root.find('.avgv-thumbnails-viewport');
		this.$thumbsList = $root.find('.avgv-thumbnails-list');
		this.$thumbPrevBtn = $root.find('.avgv-thumb-prev');
		this.$thumbNextBtn = $root.find('.avgv-thumb-next');
		this.$prevBtn = $root.find('.avgv-nav-prev');
		this.$nextBtn = $root.find('.avgv-nav-next');
		this.$lightbox = $root.find('.avgv-lightbox');
		this.$lightboxContent = $root.find('.avgv-lightbox-content');
		this.$lightboxCounter = $root.find('.avgv-lightbox-counter');

		this.init();
	}

	AVGVGallery.prototype.isMultiItemLayout = function () {
		var layout = this.isMobile()
			? this.settings.mobileLayout || this.settings.layout || 'slider-bottom'
			: this.settings.layout || 'slider-bottom';
		return layout === 'grid-2' || layout === 'grid-3' || layout === 'stacked' || layout === 'modern-hero';
	};

	AVGVGallery.prototype.getVisibleThumbCount = function () {
		var raw = this.isMobile() ? this.settings.mobileVisibleThumbs : this.settings.desktopVisibleThumbs;
		var n = parseInt(raw, 10);
		return !isNaN(n) && n >= 1 ? n : 3;
	};

	AVGVGallery.prototype.isVerticalThumbStrip = function () {
		var pos = this.isMobile()
			? this.settings.mobileThumbPosition || 'bottom'
			: this.settings.desktopThumbPosition || 'bottom';
		return pos === 'left' || pos === 'right';
	};

	AVGVGallery.prototype.init = function () {
		var self = this;
		this.currentSignature = Resolver.gallerySignature(this.items);
		this.lastMultiItemMode = this.isMultiItemLayout();
		this.bindGalleryEvents();
		this.bindVariationEvents();

		// If mobile layout is slider while server rendered desktop grid (or vice versa), render the active mode.
		if (this.items.length) {
			var hasGridItems = this.$viewport.find('.avgv-grid-item').length > 0;
			if (!this.lastMultiItemMode && hasGridItems) {
				this.renderThumbnails();
				this.renderActiveSlide(0);
			} else if (this.lastMultiItemMode && !hasGridItems && this.items.length > 1) {
				this.renderGridItems();
			}
		}

		this.updateMobileArrowVisibility();
		this.updateThumbnailSlider();

		// Re-sync vertical thumbnail column dimensions once main or thumbnail images finish loading or resize.
		this.$viewport.find('img').one('load', function () {
			self.updateThumbnailSlider();
		});
		this.$thumbsList.find('img').first().one('load', function () {
			self.updateThumbnailSlider();
		});
		if (typeof window.ResizeObserver === 'function' && this.$viewport.length) {
			this.resizeObserver = new window.ResizeObserver(function () {
				self.updateThumbnailSlider();
			});
			this.resizeObserver.observe(this.$viewport.get(0));
		}
	};

	AVGVGallery.prototype.isMobile = function () {
		return window.matchMedia && window.matchMedia('(max-width: 768px)').matches;
	};

	AVGVGallery.prototype.updateMobileArrowVisibility = function () {
		if (this.isMultiItemLayout()) {
			this.$prevBtn.prop('hidden', true);
			this.$nextBtn.prop('hidden', true);
			return;
		}
		var multiple = this.items.length > 1;
		var showArrows = this.isMobile()
			? Boolean(this.settings.mobileEnableArrows) && multiple
			: Boolean(this.settings.enableArrows) && multiple;
		this.$prevBtn.prop('hidden', !showArrows);
		this.$nextBtn.prop('hidden', !showArrows);
	};

	AVGVGallery.prototype.updateThumbnailSlider = function () {
		if (!this.$thumbsList.length || this.isMultiItemLayout()) {
			return;
		}

		var total = this.items.length;
		var visible = this.getVisibleThumbCount();
		var maxOffset = Math.max(0, total - visible);
		this.thumbOffset = Math.max(0, Math.min(this.thumbOffset, maxOffset));

		var showThumbNav = this.settings.enableThumbArrows !== false && total > visible;
		this.$thumbPrevBtn.prop('hidden', !showThumbNav).prop('disabled', this.thumbOffset <= 0);
		this.$thumbNextBtn.prop('hidden', !showThumbNav).prop('disabled', this.thumbOffset >= maxOffset);
		this.$thumbViewport.toggleClass('is-draggable', maxOffset > 0);

		var listEl = this.$thumbsList.get(0);
		var $thumbItems = this.$thumbsList.find('.avgv-thumb-item');
		var $firstThumb = $thumbItems.first();
		if (!listEl || !$firstThumb.length) {
			return;
		}

		var computedGap = 10;
		if (window.getComputedStyle) {
			var cs = window.getComputedStyle(listEl);
			var parsedGap = parseFloat(cs.rowGap || cs.gap || cs.columnGap);
			if (!isNaN(parsedGap)) {
				computedGap = parsedGap;
			}
		}

		if (this.isVerticalThumbStrip()) {
			var isEndsArrows = this.$thumbsWrap.hasClass('avgv-thumb-arrows-ends');
			var arrowsH = 0;
			var arrowsW = 0;
			if (showThumbNav && this.$thumbsWrap.length) {
				var wrapRowGap = 0;
				var wrapColGap = 0;
				if (window.getComputedStyle) {
					var wcs = window.getComputedStyle(this.$thumbsWrap.get(0));
					var parsedWrapRowGap = parseFloat(wcs.rowGap || wcs.gap);
					var parsedWrapColGap = parseFloat(wcs.columnGap || wcs.gap);
					if (!isNaN(parsedWrapRowGap)) {
						wrapRowGap = parsedWrapRowGap;
					}
					if (!isNaN(parsedWrapColGap)) {
						wrapColGap = parsedWrapColGap;
					}
				}
				if (isEndsArrows) {
					arrowsH =
						(this.$thumbPrevBtn.outerHeight(true) || 0) +
						(this.$thumbNextBtn.outerHeight(true) || 0) +
						2 * wrapRowGap;
				} else {
					arrowsW =
						(this.$thumbPrevBtn.outerWidth(true) || 0) +
						(this.$thumbNextBtn.outerWidth(true) || 0) +
						2 * wrapColGap;
				}
			}

			var effectiveVisible = Math.max(1, Math.min(visible, total));
			var totalGaps = Math.max(0, effectiveVisible - 1) * computedGap;

			// Compute thumbnail column width from the image's original aspect ratio so thumbnails
			// cover top-to-bottom cleanly without distortion or side-cropping.
			var mainW = this.$viewport.outerWidth() || 0;
			var mainH = this.$viewport.outerHeight() || this.$mainStage.outerHeight() || 0;
			var mainImgEl = this.$viewport.find('.avgv-main-image').get(0);
			var thumbImgEl = $firstThumb.find('img').get(0);
			var mainRatio = 0;
			if (mainW > 0 && mainH > 0) {
				mainRatio = mainW / mainH;
			} else if (mainImgEl && mainImgEl.naturalWidth > 0 && mainImgEl.naturalHeight > 0) {
				mainRatio = mainImgEl.naturalWidth / mainImgEl.naturalHeight;
			}
			var thumbRatio = mainRatio;
			if (thumbImgEl && thumbImgEl.naturalWidth > 0 && thumbImgEl.naturalHeight > 0) {
				thumbRatio = thumbImgEl.naturalWidth / thumbImgEl.naturalHeight;
			}

			var layoutEl = this.$layout.get(0);
			var layoutW = this.$layout.width() || 0;
			if (layoutEl && layoutW > 0 && mainRatio > 0 && thumbRatio > 0) {
				var layoutGap = 0;
				if (window.getComputedStyle) {
					var lcs = window.getComputedStyle(layoutEl);
					var parsedLayoutGap = parseFloat(lcs.columnGap || lcs.gap);
					if (!isNaN(parsedLayoutGap)) {
						layoutGap = parsedLayoutGap;
					}
				}
				var availW = Math.max(0, layoutW - layoutGap - arrowsW);
				var k = (thumbRatio / mainRatio) / effectiveVisible;
				var b = (arrowsH + totalGaps) * (thumbRatio / effectiveVisible);
				var targetThumbW = (k * availW - b) / (1 + k);
				var minThumbW = 40;
				var maxThumbW = Math.max(minThumbW, availW * 0.45);
				targetThumbW = Math.max(minThumbW, Math.min(maxThumbW, targetThumbW));

				var currentThumbW = this.$thumbViewport.outerWidth() || 0;
				if (Math.abs(targetThumbW - currentThumbW) > 0.5) {
					this.$thumbViewport.css('width', targetThumbW.toFixed(3) + 'px');
				}
			}

			var stageH = this.$viewport.outerHeight() || this.$mainStage.outerHeight() || 0;
			if (stageH > 0) {
				this.$thumbsWrap.css('height', stageH + 'px');

				var viewportH = Math.max(0, stageH - arrowsH);
				this.$thumbViewport.css({
					height: viewportH + 'px',
					'max-height': viewportH + 'px'
				});

				var itemH = Math.max(24, (viewportH - totalGaps) / effectiveVisible);
				var itemHStr = itemH.toFixed(3) + 'px';
				$thumbItems.css({
					height: itemHStr,
					flex: '0 0 ' + itemHStr
				});

				var shiftY = this.thumbOffset * (itemH + computedGap);
				this.$thumbsList.css('transform', 'translate3d(0, -' + shiftY + 'px, 0)');
			} else {
				var fallbackH = $firstThumb.outerHeight() || 0;
				if (fallbackH > 0) {
					var maxViewportH = visible * fallbackH + Math.max(0, visible - 1) * computedGap;
					this.$thumbViewport.css('max-height', Math.ceil(maxViewportH) + 'px');
					var fallbackShiftY = this.thumbOffset * (fallbackH + computedGap);
					this.$thumbsList.css('transform', 'translate3d(0, -' + fallbackShiftY + 'px, 0)');
				}
			}
		} else {
			this.$thumbsWrap.css('height', '');
			this.$thumbViewport.css({
				width: '',
				height: '',
				'max-height': ''
			});
			$thumbItems.css({
				height: '',
				flex: ''
			});
			var itemW = $firstThumb.outerWidth() || 0;
			if (itemW > 0) {
				var shiftX = this.thumbOffset * (itemW + computedGap);
				this.$thumbsList.css('transform', 'translate3d(-' + shiftX + 'px, 0, 0)');
			}
		}
	};

	AVGVGallery.prototype.scrollThumbnails = function (delta) {
		var visible = this.getVisibleThumbCount();
		var maxOffset = Math.max(0, this.items.length - visible);
		this.thumbOffset = Math.max(0, Math.min(this.thumbOffset + delta, maxOffset));
		this.updateThumbnailSlider();
	};

	/**
	 * Pause and unload any active HTML5 videos or external iframes in stage and lightbox.
	 */
	AVGVGallery.prototype.stopAllVideos = function () {
		var $containers = this.$viewport.add(this.$lightboxContent);
		$containers.find('video').each(function () {
			try {
				this.pause();
				this.removeAttribute('src');
				this.load();
			} catch (e) {
				// Ignore media teardown errors.
			}
		});
		$containers.find('iframe').remove();
	};

	/**
	 * Render a new list of media items only if the gallery signature changed.
	 */
	AVGVGallery.prototype.setGallery = function (newItems) {
		if (!Array.isArray(newItems) || !newItems.length) {
			return;
		}
		// Invalidate any earlier in-flight AJAX response so it cannot overwrite a newer selection.
		this.ajaxSeq++;
		var sig = Resolver.gallerySignature(newItems);
		if (sig === this.currentSignature) {
			// Identical gallery (e.g. Size changed while Color stayed Red) — prevent flicker!
			return;
		}

		this.stopAllVideos();
		this.items = newItems.slice();
		this.currentSignature = sig;
		this.currentIndex = 0;
		this.thumbOffset = 0;

		if (this.isMultiItemLayout()) {
			this.renderGridItems();
		} else {
			this.renderThumbnails();
			this.renderActiveSlide(0);
		}
		this.updateMobileArrowVisibility();
		this.updateThumbnailSlider();
	};

	AVGVGallery.prototype.renderGridItems = function () {
		var self = this;
		this.$viewport.empty();
		this.$thumbsWrap.prop('hidden', true);

		this.items.forEach(function (item, idx) {
			if (item.media_type === 'image') {
				var $tile = $('<div>', {
					class: 'avgv-slide avgv-grid-item is-active',
					'data-index': idx,
					'data-media-type': 'image'
				});
				var imgAttrs = {
					class: 'avgv-main-image' + (idx === 0 ? ' wp-post-image' : ''),
					src: item.src,
					'data-full-src': item.full_src || item.src,
					alt: item.alt || '',
					decoding: 'async'
				};
				if (item.srcset) {
					imgAttrs.srcset = item.srcset;
				}
				if (item.sizes) {
					imgAttrs.sizes = item.sizes;
				}
				if (idx > 0 && self.settings.enableLazyLoading) {
					imgAttrs.loading = 'lazy';
				}
				$tile.append($('<img>', imgAttrs));
				self.$viewport.append($tile);
			} else {
				var $vTile = $('<div>', {
					class: 'avgv-slide avgv-grid-item is-active avgv-slide-video',
					'data-index': idx,
					'data-media-type': item.media_type
				});
				self.$viewport.append($vTile);
				self.renderVideoFacade($vTile, item);
			}
		});
	};

	AVGVGallery.prototype.renderThumbnails = function () {
		if (!this.$thumbsList.length) {
			return;
		}
		this.$thumbsList.empty();

		var multiple = this.items.length > 1;
		this.$thumbsWrap.prop('hidden', !multiple);
		if (!multiple) {
			return;
		}

		var self = this;
		this.items.forEach(function (item, idx) {
			var isVideo = item.media_type !== 'image';
			var $li = $('<li>', {
				class: 'avgv-thumb-item' + (idx === self.currentIndex ? ' is-active' : '') + (isVideo ? ' is-video' : ''),
				role: 'presentation'
			});

			var $btn = $('<button>', {
				type: 'button',
				class: 'avgv-thumb-btn',
				role: 'tab',
				'data-index': idx,
				'aria-selected': idx === self.currentIndex ? 'true' : 'false',
				'aria-label': item.alt || (self.i18n.mediaLabel || 'Media') + ' ' + (idx + 1)
			});

			var thumbSrc = item.src || item.thumb_src || item.poster_url || '';
			if (thumbSrc) {
				var thumbImgAttrs = {
					src: thumbSrc,
					alt: item.alt || '',
					loading: self.settings.enableLazyLoading ? 'lazy' : 'eager',
					decoding: 'async'
				};
				if (item.srcset) {
					thumbImgAttrs.srcset = item.srcset;
					thumbImgAttrs.sizes = '(max-width: 768px) 80px, 180px';
				}
				$btn.append($('<img>', thumbImgAttrs));
			}

			if (isVideo) {
				$btn.append($('<span>', { class: 'avgv-thumb-play-badge', 'aria-hidden': 'true', html: '&#9658;' }));
			}

			$li.append($btn);
			self.$thumbsList.append($li);
		});

		this.$thumbsList.find('img').first().one('load', function () {
			self.updateThumbnailSlider();
		});
		this.updateThumbnailSlider();
	};

	AVGVGallery.prototype.renderActiveSlide = function (index) {
		if (!this.items.length) {
			return;
		}
		var safeIdx = ((index % this.items.length) + this.items.length) % this.items.length;
		this.stopAllVideos();
		this.currentIndex = safeIdx;

		var item = this.items[safeIdx];
		this.$viewport.empty();

		if (item.media_type === 'image') {
			var $slide = $('<div>', {
				class: 'avgv-slide is-active',
				'data-index': safeIdx,
				'data-media-type': 'image'
			});

			var imgAttrs = {
				class: 'avgv-main-image wp-post-image',
				src: item.src,
				'data-full-src': item.full_src || item.src,
				alt: item.alt || '',
				decoding: 'async'
			};
			if (item.srcset) {
				imgAttrs.srcset = item.srcset;
			}
			if (item.sizes) {
				imgAttrs.sizes = item.sizes;
			}
			if (safeIdx > 0 && this.settings.enableLazyLoading) {
				imgAttrs.loading = 'lazy';
			}

			var self = this;
			var $img = $('<img>', imgAttrs).one('load', function () {
				self.updateThumbnailSlider();
			});
			$slide.append($img);
			this.$viewport.append($slide);
		} else {
			var $videoSlide = $('<div>', {
				class: 'avgv-slide is-active avgv-slide-video',
				'data-index': safeIdx,
				'data-media-type': item.media_type
			});
			this.$viewport.append($videoSlide);

			var playback = item.playback || {};
			if (playback.autoplay && !this.settings.videoLazyLoad) {
				this.mountVideoPlayer($videoSlide, item, true);
			} else {
				this.renderVideoFacade($videoSlide, item);
			}
		}

		// Sync active thumbnail indicator and ensure it stays inside the visible thumbnail window.
		this.$thumbsList.find('.avgv-thumb-item').each(function (i) {
			var active = i === safeIdx;
			$(this).toggleClass('is-active', active);
			$(this).find('.avgv-thumb-btn').attr('aria-selected', active ? 'true' : 'false');
		});

		var visible = this.getVisibleThumbCount();
		if (safeIdx < this.thumbOffset) {
			this.thumbOffset = safeIdx;
		} else if (safeIdx >= this.thumbOffset + visible) {
			this.thumbOffset = safeIdx - visible + 1;
		}
		this.updateThumbnailSlider();
	};

	AVGVGallery.prototype.renderVideoFacade = function ($container, item) {
		var $facade = $('<div>', { class: 'avgv-video-facade' });
		if (item.poster_url) {
			$facade.append(
				$('<img>', {
					class: 'avgv-video-poster',
					src: item.poster_url,
					alt: item.alt || ''
				})
			);
		}
		var $playBtn = $('<button>', {
			type: 'button',
			class: 'avgv-video-play-trigger',
			'aria-label': this.i18n.playVideo || 'Play video'
		}).append($('<span>', { class: 'avgv-play-icon', 'aria-hidden': 'true' }));

		$facade.append($playBtn);
		$container.empty().append($facade);
	};

	AVGVGallery.prototype.mountVideoPlayer = function ($container, item, autoStart) {
		var self = this;
		var playback = item.playback || {};
		$container.empty();

		if (item.media_type === 'video' && item.video_url) {
			var videoEl = document.createElement('video');
			videoEl.className = 'avgv-html5-video';
			videoEl.controls = playback.controls !== false;
			videoEl.muted = Boolean(playback.mute);
			videoEl.loop = Boolean(playback.loop);
			videoEl.playsInline = playback.playsinline !== false;
			if (playback.playsinline !== false) {
				videoEl.setAttribute('playsinline', '');
			}
			if (item.poster_url) {
				videoEl.poster = item.poster_url;
			}
			videoEl.preload = 'metadata';

			var sourceEl = document.createElement('source');
			sourceEl.src = item.video_url;
			if (item.mime_type) {
				sourceEl.type = item.mime_type;
			}
			videoEl.appendChild(sourceEl);

			videoEl.addEventListener('error', function () {
				$container.html(
					'<div class="avgv-video-error">' +
						escHtml(self.i18n.videoError || 'This video could not be played.') +
						'</div>'
				);
			});

			$container.append(videoEl);
			if (autoStart) {
				var playPromise = videoEl.play();
				if (playPromise && typeof playPromise.catch === 'function') {
					playPromise.catch(function () {
						if (!videoEl.muted) {
							videoEl.muted = true;
							var retry = videoEl.play();
							if (retry && typeof retry.catch === 'function') {
								retry.catch(function () {
									// Controls remain usable if playback is still blocked.
								});
							}
						}
					});
				}
			}
		} else if (item.media_type === 'external_video' && item.embed_url) {
			var embedSrc = item.embed_url;
			if (autoStart) {
				embedSrc += (embedSrc.indexOf('?') === -1 ? '?' : '&') + 'autoplay=1';
			}

			var iframe = document.createElement('iframe');
			iframe.className = 'avgv-external-iframe';
			iframe.src = embedSrc;
			iframe.title = item.title || 'Product Video';
			iframe.allow = 'accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture';
			iframe.allowFullscreen = true;
			iframe.referrerPolicy = 'strict-origin-when-cross-origin';

			$container.append(iframe);
		} else {
			$container.html(
				'<div class="avgv-video-error">' +
					escHtml(self.i18n.videoError || 'This video could not be played.') +
					'</div>'
			);
		}
	};

	/* =========================================================================
	 * Lightbox
	 * ========================================================================= */
	AVGVGallery.prototype.openLightbox = function () {
		if (!this.$lightbox.length) {
			return;
		}
		if (this.isMobile() && !this.settings.mobileEnableLightbox) {
			return;
		}
		if (!this.isMobile() && !this.settings.enableLightbox) {
			return;
		}

		this.lastFocusedEl = document.activeElement;
		this.stopAllVideos();
		this.lightboxOpen = true;
		this.$lightbox.prop('hidden', false);
		this.renderLightboxItem(this.currentIndex);
		this.$lightbox.find('.avgv-lightbox-close').trigger('focus');
	};

	AVGVGallery.prototype.closeLightbox = function () {
		if (!this.lightboxOpen) {
			return;
		}
		this.stopAllVideos();
		this.lightboxOpen = false;
		this.$lightbox.prop('hidden', true);
		this.$lightboxContent.empty();
		if (this.lastFocusedEl && typeof this.lastFocusedEl.focus === 'function') {
			try {
				this.lastFocusedEl.focus();
			} catch (e) {
				// Ignore focus errors if element was detached.
			}
		}
		this.lastFocusedEl = null;
	};

	AVGVGallery.prototype.renderLightboxItem = function (index) {
		var safeIdx = ((index % this.items.length) + this.items.length) % this.items.length;
		this.currentIndex = safeIdx;
		this.stopAllVideos();
		this.$lightboxContent.empty();

		var item = this.items[safeIdx];
		if (item.media_type === 'image') {
			this.$lightboxContent.append(
				$('<img>', {
					src: item.full_src || item.src,
					alt: item.alt || ''
				})
			);
		} else {
			var $videoBox = $('<div>', { class: 'avgv-slide-video' });
			this.$lightboxContent.append($videoBox);
			this.mountVideoPlayer($videoBox, item, true);
		}

		var multiple = this.items.length > 1;
		this.$lightbox.find('.avgv-lightbox-prev, .avgv-lightbox-next').prop('hidden', !multiple);
		this.$lightboxCounter.text(safeIdx + 1 + ' / ' + this.items.length);
	};

	/* =========================================================================
	 * User Interaction Events (Arrows, Thumbs, Zoom, Video Play, Swipe, Keys)
	 * ========================================================================= */
	AVGVGallery.prototype.bindGalleryEvents = function () {
		var self = this;

		this.suppressThumbClick = false;

		this.$root.on('click', '.avgv-thumb-btn', function () {
			if (self.suppressThumbClick) {
				return;
			}
			var idx = parseInt($(this).attr('data-index'), 10);
			if (!isNaN(idx)) {
				self.renderActiveSlide(idx);
			}
		});

		this.$thumbPrevBtn.on('click', function () {
			self.scrollThumbnails(-1);
		});

		this.$thumbNextBtn.on('click', function () {
			self.scrollThumbnails(1);
		});

		// Mouse drag-to-slide and mouse-wheel scroll on thumbnails.
		if (this.$thumbViewport.length) {
			var dragState = null;
			var lastWheelTime = 0;

			this.$thumbViewport.on('dragstart', function (e) {
				e.preventDefault();
			});

			this.$thumbViewport.on('mousedown', function (e) {
				if (e.button !== 0 || self.isMultiItemLayout()) {
					return;
				}
				var visible = self.getVisibleThumbCount();
				var maxOffset = Math.max(0, self.items.length - visible);
				if (maxOffset <= 0) {
					return;
				}

				var $firstThumb = self.$thumbsList.find('.avgv-thumb-item').first();
				var listEl = self.$thumbsList.get(0);
				if (!$firstThumb.length || !listEl) {
					return;
				}

				var isVert = self.isVerticalThumbStrip();
				var computedGap = 10;
				if (window.getComputedStyle) {
					var cs = window.getComputedStyle(listEl);
					var parsedGap = parseFloat(cs.rowGap || cs.gap || cs.columnGap);
					if (!isNaN(parsedGap)) {
						computedGap = parsedGap;
					}
				}
				var itemSize = isVert ? ($firstThumb.outerHeight() || 0) : ($firstThumb.outerWidth() || 0);
				var step = itemSize + computedGap;
				if (step <= 0) {
					return;
				}

				dragState = {
					isVert: isVert,
					startPos: isVert ? e.clientY : e.clientX,
					startScroll: self.thumbOffset * step,
					currentScroll: self.thumbOffset * step,
					maxScroll: maxOffset * step,
					maxOffset: maxOffset,
					step: step,
					moved: false
				};
			});

			$(document).on('mousemove.avgvThumbDrag', function (e) {
				if (!dragState) {
					return;
				}
				var pos = dragState.isVert ? e.clientY : e.clientX;
				var delta = pos - dragState.startPos;
				if (!dragState.moved && Math.abs(delta) > 5) {
					dragState.moved = true;
					self.$thumbViewport.addClass('is-dragging');
					self.$thumbsList.addClass('is-dragging');
				}
				if (dragState.moved) {
					e.preventDefault();
					var nextScroll = Math.max(0, Math.min(dragState.maxScroll, dragState.startScroll - delta));
					dragState.currentScroll = nextScroll;
					if (dragState.isVert) {
						self.$thumbsList.css('transform', 'translate3d(0, -' + nextScroll + 'px, 0)');
					} else {
						self.$thumbsList.css('transform', 'translate3d(-' + nextScroll + 'px, 0, 0)');
					}
				}
			});

			$(document).on('mouseup.avgvThumbDrag', function () {
				if (!dragState) {
					return;
				}
				var state = dragState;
				dragState = null;

				self.$thumbViewport.removeClass('is-dragging');
				self.$thumbsList.removeClass('is-dragging');

				if (state.moved) {
					self.suppressThumbClick = true;
					window.setTimeout(function () {
						self.suppressThumbClick = false;
					}, 0);
					self.thumbOffset = Math.max(0, Math.min(state.maxOffset, Math.round(state.currentScroll / state.step)));
					self.updateThumbnailSlider();
				}
			});

			this.$thumbViewport.on('wheel', function (e) {
				if (self.isMultiItemLayout()) {
					return;
				}
				var visible = self.getVisibleThumbCount();
				var maxOffset = Math.max(0, self.items.length - visible);
				if (maxOffset <= 0) {
					return;
				}
				var oe = e.originalEvent || e;
				var delta = Math.abs(oe.deltaY) >= Math.abs(oe.deltaX) ? oe.deltaY : oe.deltaX;
				if (!delta) {
					return;
				}
				var dir = delta > 0 ? 1 : -1;
				if ((dir < 0 && self.thumbOffset <= 0) || (dir > 0 && self.thumbOffset >= maxOffset)) {
					return;
				}
				e.preventDefault();
				var now = Date.now();
				if (now - lastWheelTime < 120) {
					return;
				}
				lastWheelTime = now;
				self.scrollThumbnails(dir);
			});
		}

		this.$prevBtn.on('click', function () {
			self.renderActiveSlide(self.currentIndex - 1);
		});

		this.$nextBtn.on('click', function () {
			self.renderActiveSlide(self.currentIndex + 1);
		});

		// Play video on facade click (supports both slider and multi-item grid layouts).
		this.$viewport.on('click', '.avgv-video-facade', function () {
			var $videoSlide = $(this).closest('.avgv-slide-video');
			var clickedIdx = parseInt($videoSlide.attr('data-index'), 10);
			var idx = !isNaN(clickedIdx) ? clickedIdx : self.currentIndex;
			var item = self.items[idx];
			if (item && item.media_type !== 'image') {
				self.mountVideoPlayer($videoSlide, item, true);
			}
		});

		// Click any image tile in grid/stacked/modern-hero layout to open lightbox at that image.
		this.$viewport.on('click', '.avgv-grid-item[data-media-type="image"]', function () {
			var clickedIdx = parseInt($(this).attr('data-index'), 10);
			if (!isNaN(clickedIdx)) {
				self.currentIndex = clickedIdx;
				self.openLightbox();
			}
		});

		// Hover Zoom on desktop.
		if (this.settings.enableZoom) {
			this.$viewport.on('mousemove', '.avgv-slide[data-media-type="image"]', function (e) {
				if (self.isMobile()) {
					return;
				}
				var rect = this.getBoundingClientRect();
				var x = ((e.clientX - rect.left) / rect.width) * 100;
				var y = ((e.clientY - rect.top) / rect.height) * 100;
				$(this)
					.addClass('is-zooming')
					.find('.avgv-main-image')
					.css('transform-origin', x + '% ' + y + '%');
			});

			this.$viewport.on('mouseleave', '.avgv-slide[data-media-type="image"]', function () {
				$(this).removeClass('is-zooming').find('.avgv-main-image').css('transform-origin', 'center center');
			});
		}

		// Lightbox controls.
		this.$root.on('click', '.avgv-lightbox-trigger', function () {
			self.openLightbox();
		});
		this.$lightbox.on('click', '.avgv-lightbox-close, .avgv-lightbox-backdrop', function () {
			self.closeLightbox();
		});
		this.$lightbox.on('click', '.avgv-lightbox-prev', function () {
			self.renderLightboxItem(self.currentIndex - 1);
		});
		this.$lightbox.on('click', '.avgv-lightbox-next', function () {
			self.renderLightboxItem(self.currentIndex + 1);
		});

		// Keyboard accessibility.
		this.$viewport.on('keydown', function (e) {
			if (e.key === 'ArrowLeft') {
				e.preventDefault();
				self.renderActiveSlide(self.currentIndex - 1);
			} else if (e.key === 'ArrowRight') {
				e.preventDefault();
				self.renderActiveSlide(self.currentIndex + 1);
			}
		});

		$(document).on('keydown.avgvLightbox', function (e) {
			if (!self.lightboxOpen) {
				return;
			}
			if (e.key === 'Escape') {
				self.closeLightbox();
			} else if (e.key === 'ArrowLeft') {
				self.renderLightboxItem(self.currentIndex - 1);
			} else if (e.key === 'ArrowRight') {
				self.renderLightboxItem(self.currentIndex + 1);
			} else if (e.key === 'Tab') {
				var $focusable = self.$lightbox
					.find('button:visible:not(:disabled), [href]:visible, [tabindex]:not([tabindex="-1"]):visible')
					.filter(function () {
						return !this.hidden;
					});
				if ($focusable.length) {
					var firstEl = $focusable.get(0);
					var lastEl = $focusable.get($focusable.length - 1);
					if (e.shiftKey && document.activeElement === firstEl) {
						e.preventDefault();
						lastEl.focus();
					} else if (!e.shiftKey && document.activeElement === lastEl) {
						e.preventDefault();
						firstEl.focus();
					}
				}
			}
		});

		// Mobile touch swipe navigation.
		if (this.settings.mobileEnableSwipe) {
			this.$viewport.on('touchstart', function (e) {
				var touch = e.originalEvent.touches && e.originalEvent.touches[0];
				if (touch) {
					self.touchStartX = touch.clientX;
					self.touchStartY = touch.clientY;
				}
			});

			this.$viewport.on('touchend', function (e) {
				var touch = e.originalEvent.changedTouches && e.originalEvent.changedTouches[0];
				if (!touch || self.items.length <= 1) {
					return;
				}
				var dx = touch.clientX - self.touchStartX;
				var dy = touch.clientY - self.touchStartY;
				if (Math.abs(dx) > 40 && Math.abs(dx) > Math.abs(dy)) {
					if (dx < 0) {
						self.renderActiveSlide(self.currentIndex + 1);
					} else {
						self.renderActiveSlide(self.currentIndex - 1);
					}
				}
			});
		}

		$(window).on('resize.avgv', function () {
			self.updateMobileArrowVisibility();
			self.updateThumbnailSlider();
		});
	};

	/* =========================================================================
	 * WooCommerce Variation Events Integration
	 * ========================================================================= */
	AVGVGallery.prototype.readFormAttributes = function ($form, variation) {
		var attrs = {};
		var totalCount = 0;
		var selectedCount = 0;
		var seenNames = {};

		$form.find('select[name^="attribute_"], input[name^="attribute_"]').each(function () {
			var $el = $(this);
			var name = $el.attr('name');
			if (!name) {
				return;
			}
			var isRadio = $el.is(':radio') || $el.is(':checkbox');
			if (!seenNames[name]) {
				seenNames[name] = true;
				totalCount++;
				attrs[name] = '';
			}
			if (isRadio) {
				if ($el.is(':checked')) {
					attrs[name] = $el.val() || '';
				}
			} else {
				attrs[name] = $el.val() || '';
			}
		});

		// Merge variation.attributes fallback (for swatch plugins that hide/bypass selects).
		if (variation && variation.attributes && typeof variation.attributes === 'object') {
			Object.keys(variation.attributes).forEach(function (k) {
				if (!attrs[k] && variation.attributes[k]) {
					attrs[k] = variation.attributes[k];
				}
			});
		}

		Object.keys(attrs).forEach(function (k) {
			if (String(attrs[k] || '').trim() !== '') {
				selectedCount++;
			}
		});

		return {
			attrs: attrs,
			totalCount: totalCount,
			selectedCount: selectedCount
		};
	};

	AVGVGallery.prototype.fetchAjaxGallery = function (variationId, attrs) {
		var self = this;
		var cacheKey = variationId + '::' + JSON.stringify(attrs);

		if (this.ajaxCache[cacheKey]) {
			this.setGallery(this.ajaxCache[cacheKey]);
			return;
		}

		var seq = ++this.ajaxSeq;

		$.post(this.config.ajaxUrl, {
			action: 'avgv_get_variation_gallery',
			product_id: this.config.productId,
			variation_id: variationId,
			attributes: attrs
		}).done(function (response) {
			// Discard outdated AJAX responses to prevent stale galleries.
			if (seq !== self.ajaxSeq) {
				return;
			}
			if (response && response.success && response.data && Array.isArray(response.data.items)) {
				self.ajaxCache[cacheKey] = response.data.items;
				self.setGallery(response.data.items);
			}
		});
	};

	AVGVGallery.prototype.bindVariationEvents = function () {
		var self = this;
		var formSelector = 'form.variations_form';
		var lastFoundVariation = null;

		function isTargetForm($form) {
			var pid = parseInt($form.attr('data-product_id'), 10);
			if (pid && self.config.productId && pid !== parseInt(self.config.productId, 10)) {
				return false;
			}
			return true;
		}

		function applyFromState($activeForm, variation) {
			var state = self.readFormAttributes($activeForm, variation);
			if (variation && self.config.usesAjaxVariations && !variation.avgv_variation_gallery && self.settings.enableVariationGalleries) {
				self.fetchAjaxGallery(variation.variation_id || 0, state.attrs);
				return;
			}
			if (state.selectedCount === 0 && !variation) {
				self.setGallery(self.config.defaultGallery);
				return;
			}
			var resolved = Resolver.resolve(self.config, variation || null, state.attrs);
			self.setGallery(resolved.items);
		}

		$(document).on('found_variation.avgv show_variation.avgv', formSelector, function (event, variation) {
			var $f = $(this);
			if (!variation || !isTargetForm($f)) {
				return;
			}
			lastFoundVariation = variation;
			applyFromState($f, variation);
		});

		$(document).on('hide_variation.avgv', formSelector, function () {
			var $f = $(this);
			if (!isTargetForm($f)) {
				return;
			}
			lastFoundVariation = null;
			var state = self.readFormAttributes($f, null);

			// Fully selected invalid variation combination -> do NOT display custom gallery.
			if (state.totalCount > 0 && state.selectedCount === state.totalCount) {
				self.setGallery(self.config.defaultGallery);
				return;
			}

			// Partially selected attributes (e.g. Color selected, Size empty) -> resolve attribute gallery!
			if (state.selectedCount > 0) {
				var resolved = Resolver.resolve(self.config, null, state.attrs);
				self.setGallery(resolved.items);
			} else {
				self.setGallery(self.config.defaultGallery);
			}
		});

		$(document).on('woocommerce_variation_has_changed.avgv', formSelector, function () {
			var $f = $(this);
			if (!isTargetForm($f)) {
				return;
			}
			var state = self.readFormAttributes($f, lastFoundVariation);
			if (state.selectedCount === 0) {
				lastFoundVariation = null;
				self.setGallery(self.config.defaultGallery);
			} else if (!lastFoundVariation && state.selectedCount < state.totalCount) {
				var resolved = Resolver.resolve(self.config, null, state.attrs);
				self.setGallery(resolved.items);
			}
		});

		$(document).on('change.avgv', 'form.variations_form select[name^="attribute_"], form.variations_form input[name^="attribute_"]', function () {
			var $f = $(this).closest('form.variations_form');
			if (!$f.length || !isTargetForm($f)) {
				return;
			}
			window.setTimeout(function () {
				var state = self.readFormAttributes($f, lastFoundVariation);
				if (state.selectedCount === 0) {
					lastFoundVariation = null;
					self.setGallery(self.config.defaultGallery);
				} else if (!lastFoundVariation && state.totalCount > 0 && state.selectedCount === state.totalCount) {
					self.setGallery(self.config.defaultGallery);
				} else {
					var resolved = Resolver.resolve(self.config, lastFoundVariation, state.attrs);
					self.setGallery(resolved.items);
				}
			}, 40);
		});

		$(document).on('reset_data.avgv', formSelector, function () {
			var $f = $(this);
			if (!isTargetForm($f)) {
				return;
			}
			lastFoundVariation = null;
			self.ajaxSeq++; // Cancel any in-flight AJAX response.
			self.stopAllVideos();
			self.setGallery(self.config.defaultGallery);
		});

		// Sync any preselected default attributes on initial load.
		window.setTimeout(function () {
			$(formSelector).each(function () {
				var $f = $(this);
				if (!isTargetForm($f)) {
					return;
				}
				var state = self.readFormAttributes($f, lastFoundVariation);
				if (state.selectedCount > 0) {
					applyFromState($f, lastFoundVariation);
					return false;
				}
			});
		}, 200);
	};

	/* =========================================================================
	 * In-Place Adapter for Crocoblock JetProductGallery (Preserves 100% Native Layout)
	 * ========================================================================= */
	function JetGalleryAdapter($jetRoot, config) {
		this.$root = $jetRoot;
		this.config = config;
		this.settings = config.settings || {};
		this.i18n = config.i18n || {};
		this.currentSignature = '';
		this.ajaxSeq = 0;
		this.ajaxCache = {};
		this.items = [];

		this.$mainSlider = $jetRoot.find('.jet-woo-product-gallery-slider').first();
		this.$thumbsSlider = $jetRoot.find('.jet-woo-swiper-gallery-thumbs').first();

		// Capture original slides HTML & exact inline dimensions so vertical/horizontal Swiper layout never shifts.
		this.originalMainSlidesHtml = this.captureNonDuplicateSlides(this.$mainSlider);
		this.originalThumbSlidesHtml = this.captureNonDuplicateSlides(this.$thumbsSlider);
		this.capturedStyles = this.captureLayoutStyles();

		this.bindEvents();
	}

	JetGalleryAdapter.prototype.captureLayoutStyles = function () {
		var $sampleSlide = this.$mainSlider.find('.jet-woo-product-gallery__image-item').not('.swiper-slide-duplicate').first();
		var $sampleImg = $sampleSlide.find('img').first();
		var $sampleThumb = this.$thumbsSlider.find('.jet-woo-swiper-control-thumbs__item').first();

		var isVertical = this.$mainSlider.hasClass('swiper-container-vertical') || this.$mainSlider.hasClass('swiper-vertical');
		var sliderH = this.$mainSlider.height();
		var slideHeight = $sampleSlide.length ? ($sampleSlide.get(0).style.height || '') : '';
		if (!slideHeight && isVertical && sliderH > 0) {
			slideHeight = sliderH + 'px';
		}

		var imgStyle = $sampleImg.length ? ($sampleImg.attr('style') || '') : '';
		if (!imgStyle && isVertical && slideHeight) {
			imgStyle = 'height: ' + slideHeight + '; width: auto;';
		}

		var thumbHeight = $sampleThumb.length ? ($sampleThumb.get(0).style.height || '') : '';

		return {
			isVertical: isVertical,
			slideHeight: slideHeight,
			imgStyle: imgStyle,
			thumbHeight: thumbHeight
		};
	};

	JetGalleryAdapter.prototype.captureNonDuplicateSlides = function ($slider) {
		if (!$slider.length) {
			return '';
		}
		var html = '';
		$slider.find('.swiper-wrapper').first().children('.swiper-slide').not('.swiper-slide-duplicate').each(function () {
			html += this.outerHTML;
		});
		return html;
	};

	JetGalleryAdapter.prototype.stopAllVideos = function () {
		this.$root.find('video').each(function () {
			try {
				this.pause();
				this.removeAttribute('src');
				this.load();
			} catch (e) {
				// Ignore teardown errors.
			}
		});
		this.$root.find('iframe.avgv-external-iframe').remove();
	};

	JetGalleryAdapter.prototype.buildMainSlideHtml = function (item, index) {
		var attId = item.attachment_id || 0;
		var isFirst = index === 0;
		var slideStyleAttr = this.capturedStyles.slideHeight
			? ' style="height:' + escHtml(this.capturedStyles.slideHeight) + ';"'
			: '';

		if (item.media_type === 'image') {
			var src = item.full_src || item.src || '';
			var fullSrc = item.full_src || src;
			var alt = escHtml(item.alt || '');
			var title = escHtml(item.title || '');
			var srcsetAttr = item.srcset ? ' srcset="' + escHtml(item.srcset) + '"' : '';
			var sizesAttr = item.sizes ? ' sizes="' + escHtml(item.sizes) + '"' : '';
			var imgStyleAttr = this.capturedStyles.imgStyle
				? ' style="' + escHtml(this.capturedStyles.imgStyle) + '"'
				: '';
			var imgClass = isFirst ? 'wp-post-image' : 'wp-post-gallery';

			return (
				'<div class="jet-woo-product-gallery__image-item' +
				(isFirst ? ' featured' : '') +
				' swiper-slide" data-attachment-id="' +
				attId +
				'"' +
				slideStyleAttr +
				'>' +
				'<div class="jet-woo-product-gallery__image">' +
				'<a class="jet-woo-product-gallery__image-link jet-woo-product-gallery__trigger" href="' +
				escHtml(fullSrc) +
				'">' +
				'<img class="' +
				imgClass +
				'" src="' +
				escHtml(src) +
				'"' +
				srcsetAttr +
				sizesAttr +
				imgStyleAttr +
				' data-src="' +
				escHtml(fullSrc) +
				'" data-large_image="' +
				escHtml(fullSrc) +
				'" data-large_image_width="' +
				(item.full_src_w || item.src_w || 1000) +
				'" data-large_image_height="' +
				(item.full_src_h || item.src_h || 1000) +
				'" alt="' +
				alt +
				'" title="' +
				title +
				'" decoding="async" />' +
				'</a></div></div>'
			);
		}

		// Video slide (HTML5 or allowlisted YouTube/Vimeo) with lazy poster facade.
		var poster = item.poster_url || item.thumb_src || '';
		var posterHtml = poster
			? '<img class="avgv-video-poster" src="' + escHtml(poster) + '" alt="' + escHtml(item.alt || '') + '" />'
			: '';

		return (
			'<div class="jet-woo-product-gallery__image-item swiper-slide avgv-jet-video-slide" data-avgv-index="' +
			index +
			'"' +
			slideStyleAttr +
			'>' +
			'<div class="jet-woo-product-gallery__image">' +
			'<div class="avgv-slide-video" data-avgv-index="' +
			index +
			'">' +
			'<div class="avgv-video-facade">' +
			posterHtml +
			'<button type="button" class="avgv-video-play-trigger" aria-label="' +
			escHtml(this.i18n.playVideo || 'Play video') +
			'"><span class="avgv-play-icon" aria-hidden="true"></span></button>' +
			'</div></div></div></div>'
		);
	};

	JetGalleryAdapter.prototype.buildThumbSlideHtml = function (item, index) {
		var attId = item.attachment_id || 0;
		// Use full/single aspect-ratio image (not 100x100 cropped square) to match JetProductGallery's native thumbnail sizing.
		var thumb = item.src || item.full_src || item.thumb_src || item.poster_url || '';
		var fullSrc = item.full_src || item.src || thumb;
		var alt = escHtml(item.alt || '');
		var title = escHtml(item.title || '');
		var srcsetAttr = item.srcset ? ' srcset="' + escHtml(item.srcset) + '"' : '';
		var sizesAttr = item.sizes ? ' sizes="' + escHtml(item.sizes) + '"' : '';
		var isVideo = item.media_type !== 'image';
		var badge = isVideo ? '<span class="avgv-thumb-play-badge" aria-hidden="true">&#9658;</span>' : '';
		var thumbStyleAttr = this.capturedStyles.thumbHeight
			? ' style="height:' + escHtml(this.capturedStyles.thumbHeight) + ';"'
			: '';

		return (
			'<div data-thumb="' +
			escHtml(thumb) +
			'" data-attachment-id="' +
			attId +
			'" data-avgv-thumb-index="' +
			index +
			'" class="jet-woo-swiper-control-thumbs__item swiper-slide' +
			(index === 0 ? ' swiper-slide-visible swiper-slide-active swiper-slide-thumb-active' : ' swiper-slide-visible') +
			'"' +
			thumbStyleAttr +
			'>' +
			'<div class="jet-woo-swiper-control-thumbs__item-image" style="position:relative;">' +
			'<img src="' +
			escHtml(thumb) +
			'"' +
			srcsetAttr +
			sizesAttr +
			' class="wp-post-gallery" alt="' +
			alt +
			'" title="' +
			title +
			'" data-src="' +
			escHtml(fullSrc) +
			'" data-large_image="' +
			escHtml(fullSrc) +
			'" decoding="async" />' +
			badge +
			'</div></div>'
		);
	};

	JetGalleryAdapter.prototype.updateSwiperSlides = function ($slider, slidesArray, isMain) {
		if (!$slider.length) {
			return;
		}
		var el = $slider.get(0);
		var swiper = el && el.swiper ? el.swiper : null;
		var $wrapper = $slider.find('.swiper-wrapper').first();
		if (!$wrapper.length) {
			return;
		}

		var itemCount = Array.isArray(slidesArray) ? slidesArray.length : 0;
		var slidesHtml = Array.isArray(slidesArray) ? slidesArray.join('') : String(slidesArray || '');

		if (swiper && typeof swiper.removeAllSlides === 'function' && typeof swiper.appendSlide === 'function') {
			try {
				var hadLoop = Boolean(swiper.params && swiper.params.loop);
				if (hadLoop && typeof swiper.loopDestroy === 'function') {
					swiper.loopDestroy();
				}
				swiper.removeAllSlides();
				if (Array.isArray(slidesArray) && slidesArray.length) {
					swiper.appendSlide(slidesArray);
				} else if (slidesHtml) {
					$wrapper.html(slidesHtml);
				}
				if (hadLoop && itemCount > 1 && typeof swiper.loopCreate === 'function') {
					swiper.loopCreate();
				}
				if (typeof swiper.update === 'function') {
					swiper.update();
				}
				if (isMain && hadLoop && itemCount > 1 && typeof swiper.slideToLoop === 'function') {
					swiper.slideToLoop(0, 0, false);
				} else if (typeof swiper.slideTo === 'function') {
					swiper.slideTo(0, 0, false);
				}
				if (itemCount <= 1) {
					$wrapper.css('transform', 'translate3d(0px, 0px, 0px)');
				}
			} catch (e) {
				$wrapper.html(slidesHtml);
				$wrapper.css('transform', 'translate3d(0px, 0px, 0px)');
			}
		} else {
			$wrapper.html(slidesHtml);
			$wrapper.css('transform', 'translate3d(0px, 0px, 0px)');
		}

		if (isMain) {
			$slider.toggleClass('jet-woo-product-gallery-slider--has-multiple', itemCount > 1);
		} else {
			// Ensure thumbnail 0 is marked active.
			var $thumbs = $slider.find('.jet-woo-swiper-control-thumbs__item');
			$thumbs.removeClass('swiper-slide-thumb-active swiper-slide-active');
			$thumbs.first().addClass('swiper-slide-thumb-active swiper-slide-active');
		}
	};

	JetGalleryAdapter.prototype.setGallery = function (newItems) {
		if (!Array.isArray(newItems) || !newItems.length) {
			return;
		}
		// Refresh captured styles in case Swiper finished sizing after DOMContentLoaded.
		if (!this.capturedStyles.slideHeight || !this.capturedStyles.imgStyle || !this.capturedStyles.thumbHeight) {
			this.capturedStyles = this.captureLayoutStyles();
		}
		var sig = Resolver.gallerySignature(newItems);
		if (sig === this.currentSignature) {
			// Even if signature matches, make sure slide 0 stays active if JetProductGallery tried to jump away.
			this.ensureSlideZeroActive();
			return;
		}

		this.stopAllVideos();
		this.items = newItems.slice();
		this.currentSignature = sig;

		var self = this;
		var mainSlides = newItems.map(function (item, idx) {
			return self.buildMainSlideHtml(item, idx);
		});
		var thumbSlides = newItems.map(function (item, idx) {
			return self.buildThumbSlideHtml(item, idx);
		});

		this.updateSwiperSlides(this.$thumbsSlider, thumbSlides, false);
		this.updateSwiperSlides(this.$mainSlider, mainSlides, true);
	};

	JetGalleryAdapter.prototype.ensureSlideZeroActive = function () {
		var mainEl = this.$mainSlider.get(0);
		var swiper = mainEl && mainEl.swiper ? mainEl.swiper : null;
		if (swiper) {
			if (swiper.params && swiper.params.loop && this.items.length > 1 && typeof swiper.slideToLoop === 'function') {
				swiper.slideToLoop(0, 0, false);
			} else if (typeof swiper.slideTo === 'function') {
				swiper.slideTo(0, 0, false);
			}
		}
		var $thumbs = this.$thumbsSlider.find('.jet-woo-swiper-control-thumbs__item');
		$thumbs.removeClass('swiper-slide-thumb-active swiper-slide-active');
		$thumbs.first().addClass('swiper-slide-thumb-active swiper-slide-active');
	};

	JetGalleryAdapter.prototype.restoreOriginal = function () {
		if (this.currentSignature === '__original__') {
			return;
		}
		this.stopAllVideos();
		this.currentSignature = '__original__';
		this.items = (this.config.defaultGallery || []).slice();

		if (this.originalThumbSlidesHtml) {
			var $tmpT = $('<div>').html(this.originalThumbSlidesHtml);
			var origThumbs = $tmpT.children().map(function () {
				return this.outerHTML;
			}).get();
			this.updateSwiperSlides(this.$thumbsSlider, origThumbs, false);
		}
		if (this.originalMainSlidesHtml) {
			this.ajaxSeq++;
			var $tmpM = $('<div>').html(this.originalMainSlidesHtml);
			var origMain = $tmpM.children().map(function () {
				return this.outerHTML;
			}).get();
			this.updateSwiperSlides(this.$mainSlider, origMain, true);
		}
	};

	JetGalleryAdapter.prototype.fetchAjaxGallery = function (variationId, attrs) {
		var self = this;
		var cacheKey = variationId + '::' + JSON.stringify(attrs);

		if (this.ajaxCache[cacheKey]) {
			this.setGallery(this.ajaxCache[cacheKey]);
			return;
		}

		var seq = ++this.ajaxSeq;

		$.post(this.config.ajaxUrl, {
			action: 'avgv_get_variation_gallery',
			product_id: this.config.productId,
			variation_id: variationId,
			attributes: attrs
		}).done(function (response) {
			if (seq !== self.ajaxSeq) {
				return;
			}
			if (response && response.success && response.data && Array.isArray(response.data.items)) {
				self.ajaxCache[cacheKey] = response.data.items;
				self.setGallery(response.data.items);
			}
		});
	};

	JetGalleryAdapter.prototype.bindEvents = function () {
		var self = this;
		var formSelector = 'form.variations_form';
		var lastFoundVariation = null;

		function isTargetForm($form) {
			var pid = parseInt($form.attr('data-product_id'), 10);
			if (pid && self.config.productId && pid !== parseInt(self.config.productId, 10)) {
				return false;
			}
			return true;
		}

		function applyFromState($activeForm, variation) {
			var state = AVGVGallery.prototype.readFormAttributes($activeForm, variation);
			if (variation && self.config.usesAjaxVariations && !variation.avgv_variation_gallery && self.settings.enableVariationGalleries) {
				self.fetchAjaxGallery(variation.variation_id || 0, state.attrs);
				return;
			}
			if (state.selectedCount === 0 && !variation) {
				self.restoreOriginal();
				return;
			}
			var resolved = Resolver.resolve(self.config, variation || null, state.attrs);
			if (resolved.source === 'parent_product_gallery' && state.selectedCount === 0) {
				self.restoreOriginal();
				return;
			}
			self.setGallery(resolved.items);
		}

		// Sync thumbnail click -> main Swiper slide.
		this.$root.on('click.avgvJet', '.jet-woo-swiper-control-thumbs__item', function () {
			var idx = parseInt($(this).attr('data-avgv-thumb-index'), 10);
			if (isNaN(idx)) {
				return;
			}
			self.stopAllVideos();
			var mainEl = self.$mainSlider.get(0);
			var swiper = mainEl && mainEl.swiper ? mainEl.swiper : null;
			if (swiper) {
				if (swiper.params && swiper.params.loop && self.items.length > 1 && typeof swiper.slideToLoop === 'function') {
					swiper.slideToLoop(idx);
				} else if (typeof swiper.slideTo === 'function') {
					swiper.slideTo(idx);
				}
			}
			self.$thumbsSlider.find('.jet-woo-swiper-control-thumbs__item').removeClass('swiper-slide-thumb-active swiper-slide-active');
			$(this).addClass('swiper-slide-thumb-active swiper-slide-active');
		});

		// On-demand video playback inside JetProductGallery slides.
		this.$root.on('click.avgvJet', '.avgv-video-facade', function () {
			var $box = $(this).closest('.avgv-slide-video');
			var idx = parseInt($box.attr('data-avgv-index'), 10);
			var item = !isNaN(idx) ? self.items[idx] : null;
			if (item && item.media_type !== 'image') {
				AVGVGallery.prototype.mountVideoPlayer.call(self, $box, item, true);
			}
		});

		$(document).on('found_variation.avgvJet show_variation.avgvJet', formSelector, function (event, variation) {
			var $f = $(this);
			if (!variation || !isTargetForm($f)) {
				return;
			}
			lastFoundVariation = variation;
			// Run after JetProductGallery's own variation listener so it doesn't jump back to the parent image.
			window.setTimeout(function () {
				applyFromState($f, variation);
			}, 90);
		});

		$(document).on('hide_variation.avgvJet', formSelector, function () {
			var $f = $(this);
			if (!isTargetForm($f)) {
				return;
			}
			lastFoundVariation = null;
			var state = AVGVGallery.prototype.readFormAttributes($f, null);
			if (state.totalCount > 0 && state.selectedCount === state.totalCount) {
				self.restoreOriginal();
				return;
			}
			if (state.selectedCount > 0) {
				var resolved = Resolver.resolve(self.config, null, state.attrs);
				self.setGallery(resolved.items);
			} else {
				self.restoreOriginal();
			}
		});

		$(document).on('change.avgvJet', 'form.variations_form select[name^="attribute_"], form.variations_form input[name^="attribute_"]', function () {
			var $f = $(this).closest('form.variations_form');
			if (!$f.length || !isTargetForm($f)) {
				return;
			}
			window.setTimeout(function () {
				var state = AVGVGallery.prototype.readFormAttributes($f, lastFoundVariation);
				if (state.selectedCount === 0) {
					lastFoundVariation = null;
					self.restoreOriginal();
				} else if (!lastFoundVariation && state.totalCount > 0 && state.selectedCount === state.totalCount) {
					self.restoreOriginal();
				} else {
					applyFromState($f, lastFoundVariation);
				}
			}, 110);
		});

		$(document).on('reset_data.avgvJet', formSelector, function () {
			var $f = $(this);
			if (!isTargetForm($f)) {
				return;
			}
			lastFoundVariation = null;
			window.setTimeout(function () {
				self.restoreOriginal();
			}, 60);
		});
	};

	function buildGalleryShell(config) {
		var s = config.settings || {};
		var i18n = config.i18n || {};
		var sanitizeToken = function (val, fallback) {
			var cleaned = String(val || '').replace(/[^a-z0-9_-]/gi, '');
			return cleaned || fallback;
		};
		var thumbDesktop = sanitizeToken(s.desktopThumbPosition, 'bottom');
		var thumbMobile = sanitizeToken(s.mobileThumbPosition, 'bottom');
		var transition = sanitizeToken(s.transitionEffect, 'fade');
		var thumbWidthPx = parseInt(s.desktopThumbWidth, 10) || 80;
		var thumbSpacingPx = parseInt(s.desktopThumbSpacing, 10);
		if (isNaN(thumbSpacingPx) || thumbSpacingPx < 0) {
			thumbSpacingPx = 10;
		}
		var visibleDesktop = parseInt(s.desktopVisibleThumbs, 10) || 4;
		var visibleMobile = parseInt(s.mobileVisibleThumbs, 10) || 4;

		var $shell = $('<div>', {
			class:
				'avgv-gallery avgv-thumb-pos-desktop-' +
				thumbDesktop +
				' avgv-thumb-pos-mobile-' +
				thumbMobile +
				' avgv-transition-' +
				transition +
				(s.enableZoom ? ' avgv-zoom-enabled' : ' avgv-zoom-disabled'),
			'data-product-id': parseInt(config.productId, 10) || 0,
			role: 'region',
			'aria-label': i18n.productGallery || 'Product gallery'
		}).attr(
			'style',
			'--avgv-thumb-width:' +
				thumbWidthPx +
				'px;--avgv-thumb-spacing:' +
				thumbSpacingPx +
				'px;--avgv-visible-desktop:' +
				visibleDesktop +
				';--avgv-visible-mobile:' +
				visibleMobile +
				';'
		);

		var arrowsHtml = s.enableArrows
			? '<button type="button" class="avgv-nav-btn avgv-nav-prev" aria-label="' +
			  escHtml(i18n.prevSlide || 'Previous media') +
			  '"><span aria-hidden="true">&#10094;</span></button>' +
			  '<button type="button" class="avgv-nav-btn avgv-nav-next" aria-label="' +
			  escHtml(i18n.nextSlide || 'Next media') +
			  '"><span aria-hidden="true">&#10095;</span></button>'
			: '';

		var thumbsHtml = s.enableThumbnails
			? '<div class="avgv-thumbnails-wrap avgv-thumb-arrows-sides">' +
			  '<button type="button" class="avgv-thumb-nav avgv-thumb-prev" aria-label="' +
			  escHtml(i18n.prevThumbs || 'Previous thumbnails') +
			  '" hidden disabled><span aria-hidden="true">&#8592;</span></button>' +
			  '<div class="avgv-thumbnails-viewport"><ul class="avgv-thumbnails-list" role="tablist"></ul></div>' +
			  '<button type="button" class="avgv-thumb-nav avgv-thumb-next" aria-label="' +
			  escHtml(i18n.nextThumbs || 'Next thumbnails') +
			  '" hidden><span aria-hidden="true">&#8594;</span></button>' +
			  '</div>'
			: '';

		var lightboxHtml = s.enableLightbox
			? '<div class="avgv-lightbox" hidden role="dialog" aria-modal="true">' +
			  '<div class="avgv-lightbox-backdrop"></div>' +
			  '<div class="avgv-lightbox-dialog">' +
			  '<button type="button" class="avgv-lightbox-close" aria-label="' +
			  escHtml(i18n.closeLightbox || 'Close') +
			  '">&times;</button>' +
			  '<button type="button" class="avgv-lightbox-prev" aria-label="' +
			  escHtml(i18n.prevSlide || 'Previous') +
			  '">&#10094;</button>' +
			  '<div class="avgv-lightbox-content"></div>' +
			  '<button type="button" class="avgv-lightbox-next" aria-label="' +
			  escHtml(i18n.nextSlide || 'Next') +
			  '">&#10095;</button>' +
			  '<div class="avgv-lightbox-counter" aria-live="polite"></div>' +
			  '</div></div>'
			: '';

		$shell.html(
			'<div class="avgv-gallery-layout">' +
				'<div class="avgv-main-stage">' +
				'<div class="avgv-slides-viewport" tabindex="0"></div>' +
				arrowsHtml +
				'</div>' +
				thumbsHtml +
				'</div>' +
				lightboxHtml
		);

		return $shell;
	}

	/**
	 * Mount AVGV gallery shells into non-JetProductGallery theme containers when
	 * single-product/product-image.php was bypassed.
	 */
	function mountIntoThemeContainers(config) {
		var selectors = [
			'.woocommerce-product-gallery',
			'.elementor-widget-woocommerce-product-images .elementor-widget-container',
			'.wc-block-product-gallery',
			'.single-product .images',
			'.product .images'
		];

		var $targets = $();
		for (var i = 0; i < selectors.length; i++) {
			var $found = $(selectors[i]);
			if ($found.length) {
				$targets = $found;
				break;
			}
		}

		var mounted = [];
		$targets.each(function () {
			var $target = $(this);
			if ($target.data('avgv-mounted') || $target.find('.avgv-gallery').length) {
				return;
			}
			$target.data('avgv-mounted', true);
			var $shell = buildGalleryShell(config);
			$target.children().not('.avgv-gallery').css('display', 'none');
			$target.append($shell);
			mounted.push($shell);
		});

		return mounted;
	}

	function resolveConfigForElement($el) {
		var pid = parseInt($el && $el.attr ? $el.attr('data-product-id') : '', 10);
		if (pid && window.avgvFrontendConfigs && window.avgvFrontendConfigs[pid]) {
			return window.avgvFrontendConfigs[pid];
		}
		return window.avgvFrontendConfig;
	}

	function bootAVGVGallery() {
		if (typeof window.avgvFrontendConfig === 'undefined' && typeof window.avgvFrontendConfigs === 'undefined') {
			return;
		}

		// 1. Initialize any explicit server-rendered .avgv-gallery templates or Elementor widgets.
		$('.avgv-gallery').each(function () {
			var $gallery = $(this);
			if ($gallery.data('avgv-initialized')) {
				return;
			}
			var cfg = resolveConfigForElement($gallery);
			if (!cfg) {
				return;
			}
			$gallery.data('avgv-initialized', true);
			new AVGVGallery($gallery, cfg);
		});

		// 2. If Crocoblock JetProductGallery is present, update it IN-PLACE to preserve 100% of its layout.
		var $jetGalleries = $('.jet-woo-product-gallery');
		if ($jetGalleries.length) {
			$jetGalleries.each(function () {
				var $jet = $(this);
				if ($jet.data('avgv-jet-initialized')) {
					return;
				}
				var cfg = resolveConfigForElement($jet);
				if (!cfg) {
					return;
				}
				$jet.data('avgv-jet-initialized', true);
				new JetGalleryAdapter($jet, cfg);
			});
			return;
		}

		// 3. Fallback auto-mount for standard WooCommerce / Elementor / Block galleries.
		if (!$('.avgv-gallery').length && window.avgvFrontendConfig) {
			var mountedShells = mountIntoThemeContainers(window.avgvFrontendConfig);
			mountedShells.forEach(function ($shell) {
				if ($shell.data('avgv-initialized')) {
					return;
				}
				$shell.data('avgv-initialized', true);
				var instance = new AVGVGallery($shell, window.avgvFrontendConfig);
				instance.currentSignature = '';
				instance.setGallery(window.avgvFrontendConfig.defaultGallery || []);
			});
		}
	}

	$(function () {
		bootAVGVGallery();
	});

	$(window).on('elementor/frontend/init load', function () {
		bootAVGVGallery();
	});

	return {
		Resolver: Resolver,
		AVGVGallery: AVGVGallery
	};
});
