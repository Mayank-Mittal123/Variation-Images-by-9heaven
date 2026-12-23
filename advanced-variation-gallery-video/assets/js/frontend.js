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

		normalizeAttrVal: function (val, wildcardVal) {
			var v = String(val || '').trim();
			try {
				v = decodeURIComponent(v);
			} catch (e) {
				// Keep raw string if not valid URI encoding.
			}
			if (v === wildcardVal) {
				return wildcardVal;
			}
			return v.toLowerCase().replace(/[^a-z0-9_-]+/g, '-').replace(/^-+|-+$/g, '');
		},

		normalizeSelectedAttributes: function (rawAttrs, anyAttrKey, wildcardVal) {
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
				var val = Resolver.normalizeAttrVal(trimmed, wildcardVal);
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
			var selectedAttrs = Resolver.normalizeSelectedAttributes(rawSelectedAttrs, anyAttrKey, wildcardVal);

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
		this.config = config;
		this.settings = config.settings || {};
		this.i18n = config.i18n || {};
		this.items = (config.defaultGallery || []).slice();
		this.currentIndex = 0;
		this.currentSignature = '';
		this.ajaxSeq = 0;
		this.ajaxCache = {};
		this.lightboxOpen = false;
		this.touchStartX = 0;
		this.touchStartY = 0;

		this.$viewport = $root.find('.avgv-slides-viewport');
		this.$thumbsWrap = $root.find('.avgv-thumbnails-wrap');
		this.$thumbsList = $root.find('.avgv-thumbnails-list');
		this.$prevBtn = $root.find('.avgv-nav-prev');
		this.$nextBtn = $root.find('.avgv-nav-next');
		this.$lightbox = $root.find('.avgv-lightbox');
		this.$lightboxContent = $root.find('.avgv-lightbox-content');
		this.$lightboxCounter = $root.find('.avgv-lightbox-counter');

		this.init();
	}

	AVGVGallery.prototype.init = function () {
		this.currentSignature = Resolver.gallerySignature(this.items);
		this.bindGalleryEvents();
		this.bindVariationEvents();
		this.updateMobileArrowVisibility();
	};

	AVGVGallery.prototype.isMobile = function () {
		return window.matchMedia && window.matchMedia('(max-width: 768px)').matches;
	};

	AVGVGallery.prototype.updateMobileArrowVisibility = function () {
		var multiple = this.items.length > 1;
		var showArrows = this.isMobile()
			? Boolean(this.settings.mobileEnableArrows) && multiple
			: Boolean(this.settings.enableArrows) && multiple;
		this.$prevBtn.prop('hidden', !showArrows);
		this.$nextBtn.prop('hidden', !showArrows);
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
		var sig = Resolver.gallerySignature(newItems);
		if (sig === this.currentSignature) {
			// Identical gallery (e.g. Size changed while Color stayed Red) — prevent flicker!
			return;
		}

		this.stopAllVideos();
		this.items = newItems.slice();
		this.currentSignature = sig;
		this.currentIndex = 0;

		this.renderThumbnails();
		this.renderActiveSlide(0);
		this.updateMobileArrowVisibility();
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
				'aria-label': item.alt || 'Media ' + (idx + 1)
			});

			if (item.thumb_src) {
				$btn.append(
					$('<img>', {
						src: item.thumb_src,
						alt: item.alt || '',
						loading: self.settings.enableLazyLoading ? 'lazy' : 'eager',
						decoding: 'async'
					})
				);
			}

			if (isVideo) {
				$btn.append($('<span>', { class: 'avgv-thumb-play-badge', 'aria-hidden': 'true', html: '&#9658;' }));
			}

			$li.append($btn);
			self.$thumbsList.append($li);
		});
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

			$slide.append($('<img>', imgAttrs));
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

		// Sync active thumbnail indicator & scroll active thumbnail into view.
		this.$thumbsList.find('.avgv-thumb-item').each(function (i) {
			var active = i === safeIdx;
			$(this).toggleClass('is-active', active);
			$(this).find('.avgv-thumb-btn').attr('aria-selected', active ? 'true' : 'false');
			if (active && this.scrollIntoView) {
				try {
					this.scrollIntoView({ behavior: 'smooth', block: 'nearest', inline: 'nearest' });
				} catch (e) {
					// Fallback for older browsers.
				}
			}
		});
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
			videoEl.muted = Boolean(playback.mute || autoStart);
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
						$('<div>').text(self.i18n.videoError || 'This video could not be played.').html() +
						'</div>'
				);
			});

			$container.append(videoEl);
			if (autoStart) {
				var playPromise = videoEl.play();
				if (playPromise && typeof playPromise.catch === 'function') {
					playPromise.catch(function () {
						// Browser autoplay policy blocked playback; controls remain usable.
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
					$('<div>').text(self.i18n.videoError || 'This video could not be played.').html() +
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

		this.$root.on('click', '.avgv-thumb-btn', function () {
			var idx = parseInt($(this).attr('data-index'), 10);
			if (!isNaN(idx)) {
				self.renderActiveSlide(idx);
			}
		});

		this.$prevBtn.on('click', function () {
			self.renderActiveSlide(self.currentIndex - 1);
		});

		this.$nextBtn.on('click', function () {
			self.renderActiveSlide(self.currentIndex + 1);
		});

		// Play video on facade click.
		this.$viewport.on('click', '.avgv-video-facade', function () {
			var item = self.items[self.currentIndex];
			if (item && item.media_type !== 'image') {
				self.mountVideoPlayer($(this).closest('.avgv-slide-video'), item, true);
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
			nonce: this.config.nonce,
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

	/**
	 * Build and mount an AVGV gallery shell inside a theme/page-builder gallery container
	 * (including Crocoblock JetProductGallery 2.x, Elementor Pro, and WooCommerce Blocks)
	 * when the active theme or builder bypasses single-product/product-image.php.
	 */
	function buildGalleryShell(config) {
		var s = config.settings || {};
		var i18n = config.i18n || {};
		var thumbDesktop = s.desktopThumbPosition || 'bottom';
		var thumbMobile = s.mobileThumbPosition || 'bottom';
		var transition = s.transitionEffect || 'fade';

		var $shell = $('<div>', {
			class:
				'avgv-gallery avgv-thumb-pos-desktop-' +
				thumbDesktop +
				' avgv-thumb-pos-mobile-' +
				thumbMobile +
				' avgv-transition-' +
				transition +
				(s.enableZoom ? ' avgv-zoom-enabled' : ' avgv-zoom-disabled'),
			'data-product-id': config.productId,
			role: 'region',
			'aria-label': 'Product gallery'
		}).attr(
			'style',
			'--avgv-thumb-width:' +
				(s.desktopThumbWidth || 80) +
				'px;--avgv-thumb-spacing:' +
				(s.desktopThumbSpacing || 10) +
				'px;--avgv-visible-desktop:' +
				(s.desktopVisibleThumbs || 4) +
				';--avgv-visible-mobile:' +
				(s.mobileVisibleThumbs || 4) +
				';'
		);

		var arrowsHtml = s.enableArrows
			? '<button type="button" class="avgv-nav-btn avgv-nav-prev" aria-label="' +
			  (i18n.prevSlide || 'Previous media') +
			  '"><span aria-hidden="true">&#10094;</span></button>' +
			  '<button type="button" class="avgv-nav-btn avgv-nav-next" aria-label="' +
			  (i18n.nextSlide || 'Next media') +
			  '"><span aria-hidden="true">&#10095;</span></button>'
			: '';

		var lightboxBtnHtml = s.enableLightbox
			? '<button type="button" class="avgv-lightbox-trigger" aria-label="' +
			  (i18n.openLightbox || 'Open fullscreen view') +
			  '"><span aria-hidden="true">&#x26F6;</span></button>'
			: '';

		var thumbsHtml = s.enableThumbnails
			? '<div class="avgv-thumbnails-wrap"><ul class="avgv-thumbnails-list" role="tablist"></ul></div>'
			: '';

		var lightboxHtml = s.enableLightbox
			? '<div class="avgv-lightbox" hidden role="dialog" aria-modal="true">' +
			  '<div class="avgv-lightbox-backdrop"></div>' +
			  '<div class="avgv-lightbox-dialog">' +
			  '<button type="button" class="avgv-lightbox-close" aria-label="' +
			  (i18n.closeLightbox || 'Close') +
			  '">&times;</button>' +
			  '<button type="button" class="avgv-lightbox-prev" aria-label="' +
			  (i18n.prevSlide || 'Previous') +
			  '">&#10094;</button>' +
			  '<div class="avgv-lightbox-content"></div>' +
			  '<button type="button" class="avgv-lightbox-next" aria-label="' +
			  (i18n.nextSlide || 'Next') +
			  '">&#10095;</button>' +
			  '<div class="avgv-lightbox-counter" aria-live="polite"></div>' +
			  '</div></div>'
			: '';

		$shell.html(
			'<div class="avgv-gallery-layout">' +
				'<div class="avgv-main-stage">' +
				'<div class="avgv-slides-viewport" tabindex="0"></div>' +
				arrowsHtml +
				lightboxBtnHtml +
				'</div>' +
				thumbsHtml +
				'</div>' +
				lightboxHtml
		);

		return $shell;
	}

	/**
	 * Build and mount AVGV gallery shells inside all matching theme/page-builder gallery
	 * containers (handles responsive duplicate Elementor/JetProductGallery desktop+mobile widgets).
	 */
	function mountIntoThemeContainers(config) {
		var selectors = [
			'.elementor-widget-jet-woo-product-gallery-slider .elementor-widget-container',
			'.elementor-widget-jet-woo-product-gallery-modern .elementor-widget-container',
			'.elementor-widget-jet-woo-product-gallery-grid .elementor-widget-container',
			'.elementor-widget-jet-woo-product-gallery-anchor-nav .elementor-widget-container',
			'.elementor-widget-jet-gallery-slider .elementor-widget-container',
			'.wp-block-jet-gallery-gallery-slider',
			'.jet-woo-product-gallery',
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
			// Hide original widget markup non-destructively so JetProductGallery/Swiper JS never errors.
			$target.children().not('.avgv-gallery').css('display', 'none');
			$target.append($shell);
			mounted.push($shell);
		});

		return mounted;
	}

	function bootAVGVGallery() {
		if (typeof window.avgvFrontendConfig === 'undefined') {
			return;
		}

		// Initialize any server-rendered .avgv-gallery templates.
		$('.avgv-gallery').each(function () {
			var $gallery = $(this);
			if ($gallery.data('avgv-initialized')) {
				return;
			}
			$gallery.data('avgv-initialized', true);
			new AVGVGallery($gallery, window.avgvFrontendConfig);
		});

		// If no server-rendered template exists (or responsive builder widgets remain unmounted), mount them.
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
