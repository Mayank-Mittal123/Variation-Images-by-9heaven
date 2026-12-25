/**
 * Advanced Variation Gallery & Video - Admin UI Script
 *
 * Handles settings tabs, WordPress Media Library integration (wp.media),
 * drag-and-drop sorting, AJAX-loaded WooCommerce variation panels,
 * and product-specific Attribute Galleries management.
 */
(function ($) {
	'use strict';

	var cfg = window.avgvAdminData || {};
	var i18n = cfg.i18n || {};

	/**
	 * Safely parse JSON with fallback.
	 */
	function safeParseJSON(str, fallback) {
		if (typeof str !== 'string' || !str.trim()) {
			return fallback;
		}
		try {
			var parsed = JSON.parse(str);
			return parsed !== null ? parsed : fallback;
		} catch (e) {
			return fallback;
		}
	}

	/**
	 * Compute deduplication key for a media record.
	 */
	function getMediaKey(item) {
		if (!item) {
			return '';
		}
		if (item.media_type === 'external_video') {
			return 'ext:' + String(item.external_video_url || '').toLowerCase();
		}
		return 'att:' + String(parseInt(item.attachment_id, 10) || 0);
	}

	/**
	 * Escape HTML text safely.
	 */
	function escHtml(str) {
		return String(str == null ? '' : str)
			.replace(/&/g, '&amp;')
			.replace(/</g, '&lt;')
			.replace(/>/g, '&gt;')
			.replace(/"/g, '&quot;')
			.replace(/'/g, '&#39;');
	}

	/**
	 * Render a single sortable media tile HTML string.
	 */
	function renderMediaTileHtml(item, index) {
		var type = item.media_type || 'image';
		var isVideo = type !== 'image';
		var rawThumb = String(item.thumb || '').trim();
		var thumb = /^(?:https?:\/\/|\/)/i.test(rawThumb) ? rawThumb : '';
		var brokenClass = item.broken ? ' avgv-media-broken' : '';

		var thumbHtml = thumb
			? '<img src="' + escHtml(thumb) + '" alt="" />'
			: '<span class="avgv-media-placeholder dashicons ' +
			  (isVideo ? 'dashicons-video-alt3' : 'dashicons-format-image') +
			  '"></span>';

		var badgeHtml = isVideo ? '<span class="avgv-video-badge">&#9658;</span>' : '';
		var brokenBadge = item.broken ? '<span class="avgv-broken-badge">!</span>' : '';

		var actionBtn = isVideo
			? '<button type="button" class="avgv-set-poster-btn" title="' +
			  escHtml(i18n.setPosterTitle || 'Set Video Poster Thumbnail') +
			  '"><span class="dashicons dashicons-format-image"></span></button>'
			: '<button type="button" class="avgv-replace-media-btn" title="' +
			  escHtml(i18n.replaceImageTitle || 'Replace Image') +
			  '"><span class="dashicons dashicons-update"></span></button>';

		return (
			'<li class="avgv-media-tile' +
			brokenClass +
			'" data-index="' +
			index +
			'" data-media-type="' +
			escHtml(type) +
			'">' +
			'<div class="avgv-media-thumb">' +
			thumbHtml +
			badgeHtml +
			brokenBadge +
			'</div>' +
			'<div class="avgv-tile-controls">' +
			actionBtn +
			'<button type="button" class="avgv-remove-media-btn" title="' +
			escHtml(i18n.removeMediaTitle || 'Remove Media') +
			'"><span class="dashicons dashicons-no-alt"></span></button>' +
			'</div>' +
			'</li>'
		);
	}

	/**
	 * Open WordPress Media Library modal for images or videos.
	 */
	function openMediaModal(options, onSelect) {
		if (!window.wp || !window.wp.media) {
			return;
		}
		var frame = wp.media({
			title: options.title || '',
			button: { text: options.buttonText || '' },
			library: { type: options.libraryType || 'image' },
			multiple: Boolean(options.multiple)
		});

		frame.on('select', function () {
			var selection = frame.state().get('selection').toJSON();
			onSelect(selection);
		});

		frame.open();
	}

	/**
	 * Prompt for external video URL and validate via server allowlist AJAX endpoint.
	 */
	function promptExternalVideo(onSuccess) {
		var url = window.prompt(i18n.enterExternalUrl || 'Enter a valid YouTube or Vimeo video URL:');
		if (!url || !url.trim()) {
			return;
		}

		$.post(cfg.ajaxUrl, {
			action: 'avgv_validate_external_video',
			nonce: cfg.nonce,
			url: url.trim()
		})
			.done(function (response) {
				if (response && response.success && response.data) {
					onSuccess({
						media_type: 'external_video',
						attachment_id: 0,
						external_video_url: response.data.canonical_url,
						poster_attachment_id: 0,
						thumb: response.data.poster_url || '',
						sort_order: 0
					});
				} else {
					var msg =
						(response && response.data && response.data.message) ||
						i18n.invalidExternalUrl ||
						'Invalid video URL.';
					window.alert(msg);
				}
			})
			.fail(function (xhr) {
				var msg =
					(xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message) ||
					i18n.invalidExternalUrl ||
					'Invalid video URL.';
				window.alert(msg);
			});
	}

	/**
	 * Validate selected wp.media attachments by MIME type and map to media records.
	 */
	function mapAttachmentsToRecords(selection, mediaType) {
		var allowed =
			mediaType === 'video'
				? cfg.allowedVideos || ['video/mp4', 'video/webm', 'video/ogg']
				: cfg.allowedImages || ['image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/avif'];

		var records = [];
		var skippedFormat = false;

		selection.forEach(function (att) {
			var mime = String(att.mime || '').toLowerCase();
			if (allowed.indexOf(mime) === -1) {
				skippedFormat = true;
				return;
			}
			var thumb = '';
			if (mediaType === 'image') {
				thumb =
					(att.sizes && att.sizes.thumbnail && att.sizes.thumbnail.url) ||
					(att.sizes && att.sizes.medium && att.sizes.medium.url) ||
					att.url ||
					'';
			} else if (att.image && att.image.src) {
				thumb = att.image.src;
			}

			records.push({
				media_type: mediaType,
				attachment_id: parseInt(att.id, 10) || 0,
				external_video_url: '',
				poster_attachment_id: 0,
				thumb: thumb,
				sort_order: 0
			});
		});

		if (skippedFormat && i18n.unsupportedFormat) {
			window.alert(i18n.unsupportedFormat);
		}

		return records;
	}

	/* =========================================================================
	 * 1. Settings Page Tabs
	 * ========================================================================= */
	function initSettingsTabs() {
		var $tabs = $('.avgv-settings-tabs .nav-tab');
		if (!$tabs.length) {
			return;
		}

		function activateTab(tabKey) {
			$tabs.removeClass('nav-tab-active');
			$tabs.filter('[data-tab="' + tabKey + '"]').addClass('nav-tab-active');
			$('.avgv-tab-panel').removeClass('is-active');
			$('#avgv-tab-' + tabKey).addClass('is-active');
		}

		$tabs.on('click', function (e) {
			e.preventDefault();
			var tabKey = $(this).data('tab');
			activateTab(tabKey);
			if (window.history && window.history.replaceState) {
				window.history.replaceState(null, '', '#avgv-tab-' + tabKey);
			}
		});

		if (window.location.hash && window.location.hash.indexOf('#avgv-tab-') === 0) {
			var initialKey = window.location.hash.replace('#avgv-tab-', '');
			if ($('#avgv-tab-' + initialKey).length) {
				activateTab(initialKey);
			}
		}
	}

	/* =========================================================================
	 * 2. Standard Variation Gallery Manager (Supports AJAX-Loaded Variations)
	 * ========================================================================= */
	function getVariationItems($wrapper) {
		var raw = $wrapper.find('.avgv-media-json-input').val();
		return safeParseJSON(raw, []);
	}

	function setVariationItems($wrapper, items) {
		items.forEach(function (item, idx) {
			item.sort_order = idx;
		});

		$wrapper.find('.avgv-media-json-input').val(JSON.stringify(items));
		$wrapper.find('.avgv-count-badge').text(items.length);

		var $list = $wrapper.find('.avgv-media-list');
		$list.empty();
		items.forEach(function (item, idx) {
			$list.append(renderMediaTileHtml(item, idx));
		});

		$wrapper.find('.avgv-remove-all-media-btn').toggle(items.length > 0);

		// Mark WooCommerce variation panel dirty so "Save changes" enables.
		var $variationRow = $wrapper.closest('.woocommerce_variation');
		if ($variationRow.length) {
			$variationRow.addClass('variation-needs-update');
			$('button.cancel-variation-changes, button.save-variation-changes').prop('disabled', false);
			$('#variable_product_options').trigger('woocommerce_variations_input_changed');
		}
	}

	function hydrateVariationThumbsFromDom($wrapper) {
		var items = getVariationItems($wrapper);
		$wrapper.find('.avgv-media-tile').each(function (idx) {
			if (items[idx] && !items[idx].thumb) {
				var src = $(this).find('img').attr('src');
				if (src) {
					items[idx].thumb = src;
				}
			}
		});
		$wrapper.find('.avgv-media-json-input').val(JSON.stringify(items));
	}

	function initVariationSortables() {
		$('.avgv-variation-gallery-wrapper').each(function () {
			var $wrapper = $(this);
			hydrateVariationThumbsFromDom($wrapper);

			var $list = $wrapper.find('.avgv-sortable-media');
			if ($list.data('avgv-sortable-init')) {
				return;
			}
			$list.data('avgv-sortable-init', true);

			$list.sortable({
				items: '.avgv-media-tile',
				placeholder: 'avgv-media-tile ui-sortable-placeholder',
				forcePlaceholderSize: true,
				tolerance: 'pointer',
				update: function () {
					var items = getVariationItems($wrapper);
					var reordered = [];
					$list.find('.avgv-media-tile').each(function () {
						var oldIdx = parseInt($(this).attr('data-index'), 10);
						if (!isNaN(oldIdx) && items[oldIdx]) {
							reordered.push(items[oldIdx]);
						}
					});
					setVariationItems($wrapper, reordered);
				}
			});
		});
	}

	function bindVariationGalleryEvents() {
		var $container = $('#woocommerce-product-data');
		if (!$container.length) {
			return;
		}

		// Re-initialize sortables whenever WooCommerce loads variations via AJAX.
		$container.on('woocommerce_variations_loaded woocommerce_variations_added', function () {
			initVariationSortables();
		});

		$container.on('click', '.avgv-variation-gallery-wrapper .avgv-add-images-btn', function () {
			var $wrapper = $(this).closest('.avgv-variation-gallery-wrapper');
			openMediaModal(
				{
					title: i18n.selectImages,
					buttonText: i18n.addImages,
					libraryType: 'image',
					multiple: true
				},
				function (selection) {
					var items = getVariationItems($wrapper);
					var existingKeys = {};
					items.forEach(function (it) {
						existingKeys[getMediaKey(it)] = true;
					});
					var added = mapAttachmentsToRecords(selection, 'image');
					added.forEach(function (rec) {
						var k = getMediaKey(rec);
						if (!existingKeys[k]) {
							existingKeys[k] = true;
							items.push(rec);
						}
					});
					setVariationItems($wrapper, items);
				}
			);
		});

		$container.on('click', '.avgv-variation-gallery-wrapper .avgv-add-videos-btn', function () {
			var $wrapper = $(this).closest('.avgv-variation-gallery-wrapper');
			openMediaModal(
				{
					title: i18n.selectVideos,
					buttonText: i18n.addVideos,
					libraryType: 'video',
					multiple: true
				},
				function (selection) {
					var items = getVariationItems($wrapper);
					var existingKeys = {};
					items.forEach(function (it) {
						existingKeys[getMediaKey(it)] = true;
					});
					var added = mapAttachmentsToRecords(selection, 'video');
					added.forEach(function (rec) {
						var k = getMediaKey(rec);
						if (!existingKeys[k]) {
							existingKeys[k] = true;
							items.push(rec);
						}
					});
					setVariationItems($wrapper, items);
				}
			);
		});

		$container.on('click', '.avgv-variation-gallery-wrapper .avgv-add-external-video-btn', function () {
			var $wrapper = $(this).closest('.avgv-variation-gallery-wrapper');
			promptExternalVideo(function (record) {
				var items = getVariationItems($wrapper);
				var key = getMediaKey(record);
				var exists = items.some(function (it) {
					return getMediaKey(it) === key;
				});
				if (!exists) {
					items.push(record);
					setVariationItems($wrapper, items);
				}
			});
		});

		$container.on('click', '.avgv-variation-gallery-wrapper .avgv-remove-media-btn', function () {
			var $wrapper = $(this).closest('.avgv-variation-gallery-wrapper');
			var idx = parseInt($(this).closest('.avgv-media-tile').attr('data-index'), 10);
			var items = getVariationItems($wrapper);
			if (!isNaN(idx) && items[idx]) {
				items.splice(idx, 1);
				setVariationItems($wrapper, items);
			}
		});

		$container.on('click', '.avgv-variation-gallery-wrapper .avgv-remove-all-media-btn', function () {
			if (!window.confirm(i18n.confirmRemoveAll || 'Remove all media?')) {
				return;
			}
			var $wrapper = $(this).closest('.avgv-variation-gallery-wrapper');
			setVariationItems($wrapper, []);
		});

		$container.on('click', '.avgv-variation-gallery-wrapper .avgv-replace-media-btn', function () {
			var $wrapper = $(this).closest('.avgv-variation-gallery-wrapper');
			var idx = parseInt($(this).closest('.avgv-media-tile').attr('data-index'), 10);
			openMediaModal(
				{
					title: i18n.replaceImage,
					buttonText: i18n.useImage,
					libraryType: 'image',
					multiple: false
				},
				function (selection) {
					var mapped = mapAttachmentsToRecords(selection, 'image');
					if (!mapped.length) {
						return;
					}
					var items = getVariationItems($wrapper);
					if (items[idx]) {
						items[idx] = mapped[0];
						setVariationItems($wrapper, items);
					}
				}
			);
		});

		$container.on('click', '.avgv-variation-gallery-wrapper .avgv-set-poster-btn', function () {
			var $wrapper = $(this).closest('.avgv-variation-gallery-wrapper');
			var idx = parseInt($(this).closest('.avgv-media-tile').attr('data-index'), 10);
			openMediaModal(
				{
					title: i18n.selectPoster,
					buttonText: i18n.usePoster,
					libraryType: 'image',
					multiple: false
				},
				function (selection) {
					var mapped = mapAttachmentsToRecords(selection, 'image');
					if (!mapped.length) {
						return;
					}
					var items = getVariationItems($wrapper);
					if (items[idx]) {
						items[idx].poster_attachment_id = mapped[0].attachment_id;
						items[idx].thumb = mapped[0].thumb;
						setVariationItems($wrapper, items);
					}
				}
			);
		});

		initVariationSortables();
	}

	/* =========================================================================
	 * 3. Product-Specific Attribute Galleries Manager
	 * ========================================================================= */
	function initAttributeGalleries() {
		var $panel = $('#avgv_attribute_galleries_data');
		if (!$panel.length) {
			return;
		}

		var catalog = safeParseJSON($panel.attr('data-attributes'), {});
		var wildcardsEnabled = $panel.attr('data-wildcards-enabled') === '1';
		var videoEnabled = $panel.attr('data-video-enabled') === '1';
		var $jsonInput = $('#avgv_attribute_galleries_json');
		var $attrSelect = $('#avgv-attr-select');
		var $valSelect = $('#avgv-attr-value-select');
		var $warning = $panel.find('.avgv-attr-warning');
		var $rulesList = $('#avgv-attr-rules-list');

		var rules = safeParseJSON($jsonInput.val(), []);

		function showWarning(msg) {
			if (!msg) {
				$warning.hide().text('');
				return;
			}
			$warning.text(msg).show();
		}

		function syncRulesInput() {
			rules.forEach(function (rule, rIdx) {
				rule.order = rIdx;
				if (Array.isArray(rule.media)) {
					rule.media.forEach(function (m, mIdx) {
						m.sort_order = mIdx;
					});
				}
			});
			$jsonInput.val(JSON.stringify(rules));
		}

		function getRuleDisplayInfo(rule) {
			if (rule.attribute === cfg.anyAttributeKey) {
				return {
					attrLabel: i18n.anyAttributeLabel || 'Any Attribute',
					valLabel: i18n.anyAttributeLabel || 'Any Attribute',
					isWildcard: true
				};
			}

			var attrInfo = catalog[rule.attribute];
			var attrLabel = attrInfo ? attrInfo.label : rule.attribute;
			var isWildcard = rule.value === cfg.wildcardValue;
			var valLabel = rule.value;

			if (isWildcard) {
				valLabel = attrInfo
					? attrInfo.wildcard_label
					: (i18n.anyValuePrefix || 'Any') + ' ' + attrLabel;
			} else if (attrInfo && Array.isArray(attrInfo.values)) {
				attrInfo.values.forEach(function (v) {
					if (v.slug === rule.value) {
						valLabel = v.label;
					}
				});
			}

			return {
				attrLabel: attrLabel,
				valLabel: valLabel,
				isWildcard: isWildcard
			};
		}

		function renderRules() {
			$rulesList.empty();

			rules.forEach(function (rule, ruleIdx) {
				var info = getRuleDisplayInfo(rule);
				var media = Array.isArray(rule.media) ? rule.media : [];
				var tilesHtml = media
					.map(function (item, mIdx) {
						return renderMediaTileHtml(item, mIdx);
					})
					.join('');

				var videoBtns = videoEnabled
					? '<button type="button" class="button avgv-rule-add-videos-btn">' +
					  escHtml(i18n.addVideos || 'Add Videos') +
					  '</button>' +
					  '<button type="button" class="button avgv-rule-add-ext-video-btn">' +
					  escHtml(i18n.addExternalVideo || 'Add External Video') +
					  '</button>'
					: '';

				var cardHtml =
					'<div class="avgv-attr-rule-card" data-rule-index="' +
					ruleIdx +
					'">' +
					'<div class="avgv-attr-rule-header">' +
					'<div class="avgv-attr-rule-title">' +
					'<span class="dashicons dashicons-menu"></span>' +
					'<span>' +
					escHtml(info.attrLabel) +
					'</span>' +
					'<span class="avgv-rule-badge' +
					(info.isWildcard ? ' is-wildcard' : '') +
					'">' +
					escHtml(info.valLabel) +
					'</span>' +
					'<span class="avgv-count-badge">' +
					media.length +
					'</span>' +
					'</div>' +
					'<div class="avgv-attr-rule-controls">' +
					'<label class="avgv-rule-priority-wrap">' +
					escHtml(i18n.priorityLabel || 'Priority') +
					': <input type="number" class="avgv-rule-priority-input" min="1" max="999" value="' +
					escHtml(rule.priority || 10) +
					'" />' +
					'</label>' +
					'<button type="button" class="button-link button-link-delete avgv-delete-rule-btn">' +
					escHtml(i18n.deleteRule || 'Delete Gallery') +
					'</button>' +
					'</div>' +
					'</div>' +
					'<div class="avgv-attr-rule-body">' +
					'<ul class="avgv-media-list avgv-rule-media-sortable" data-empty-text="' +
					escHtml(i18n.noMediaYet || 'No media assigned yet.') +
					'">' +
					tilesHtml +
					'</ul>' +
					'<div class="avgv-media-actions">' +
					'<button type="button" class="button avgv-rule-add-images-btn">' +
					escHtml(i18n.addImages || 'Add Images') +
					'</button>' +
					videoBtns +
					'<button type="button" class="button-link button-link-delete avgv-rule-remove-all-btn"' +
					(media.length ? '' : ' style="display:none;"') +
					'>' +
					escHtml(i18n.removeAll || 'Remove All') +
					'</button>' +
					'</div>' +
					'</div>' +
					'</div>';

				$rulesList.append(cardHtml);
			});

			// Enable drag-and-drop rule ordering.
			if ($rulesList.data('ui-sortable')) {
				$rulesList.sortable('destroy');
			}
			$rulesList.sortable({
				items: '.avgv-attr-rule-card',
				handle: '.avgv-attr-rule-header',
				tolerance: 'pointer',
				update: function () {
					var reordered = [];
					$rulesList.find('.avgv-attr-rule-card').each(function () {
						var oldIdx = parseInt($(this).attr('data-rule-index'), 10);
						if (!isNaN(oldIdx) && rules[oldIdx]) {
							reordered.push(rules[oldIdx]);
						}
					});
					rules = reordered;
					syncRulesInput();
					renderRules();
				}
			});

			// Enable drag-and-drop media ordering inside each rule.
			$rulesList.find('.avgv-rule-media-sortable').each(function () {
				var $list = $(this);
				var ruleIdx = parseInt($list.closest('.avgv-attr-rule-card').attr('data-rule-index'), 10);
				$list.sortable({
					items: '.avgv-media-tile',
					placeholder: 'avgv-media-tile ui-sortable-placeholder',
					forcePlaceholderSize: true,
					tolerance: 'pointer',
					update: function () {
						var media = rules[ruleIdx].media || [];
						var reordered = [];
						$list.find('.avgv-media-tile').each(function () {
							var oldIdx = parseInt($(this).attr('data-index'), 10);
							if (!isNaN(oldIdx) && media[oldIdx]) {
								reordered.push(media[oldIdx]);
							}
						});
						rules[ruleIdx].media = reordered;
						syncRulesInput();
						renderRules();
					}
				});
			});
		}

		// Populate value dropdown when attribute changes.
		$attrSelect.on('change', function () {
			showWarning('');
			var attrSlug = $(this).val();
			$valSelect.empty();

			if (!attrSlug) {
				$valSelect.append('<option value="">' + escHtml(i18n.selectValueOption || 'Select Value...') + '</option>');
				$valSelect.prop('disabled', true);
				return;
			}

			if (attrSlug === cfg.anyAttributeKey) {
				$valSelect.append(
					'<option value="' +
						escHtml(cfg.wildcardValue) +
						'">' +
						escHtml(i18n.anyAttributeLabel || 'Any Attribute') +
						'</option>'
				);
				$valSelect.prop('disabled', true);
				return;
			}

			var attrInfo = catalog[attrSlug];
			$valSelect.append('<option value="">' + escHtml(i18n.selectValueOption || 'Select Value...') + '</option>');

			if (wildcardsEnabled) {
				var anyLabel = attrInfo
					? attrInfo.wildcard_label
					: (i18n.anyValuePrefix || 'Any') + ' ' + attrSlug;
				$valSelect.append(
					'<option value="' + escHtml(cfg.wildcardValue) + '">' + escHtml(anyLabel) + '</option>'
				);
			}

			if (attrInfo && Array.isArray(attrInfo.values)) {
				attrInfo.values.forEach(function (v) {
					$valSelect.append('<option value="' + escHtml(v.slug) + '">' + escHtml(v.label) + '</option>');
				});
			}

			$valSelect.prop('disabled', false);
		});

		// Add new attribute gallery rule.
		$('#avgv-add-attr-gallery-btn').on('click', function () {
			showWarning('');
			var attrSlug = $attrSelect.val();
			var valSlug = attrSlug === cfg.anyAttributeKey ? cfg.wildcardValue : $valSelect.val();

			if (!attrSlug || !valSlug) {
				showWarning(i18n.selectAttrFirst || 'Please select an attribute and value first.');
				return;
			}

			var duplicate = rules.some(function (r) {
				return r.attribute === attrSlug && r.value === valSlug;
			});

			if (duplicate) {
				showWarning(i18n.duplicateRule || 'A gallery rule for this attribute and value already exists.');
				return;
			}

			rules.push({
				id: 'rule_' + Date.now().toString(36),
				attribute: attrSlug,
				value: valSlug,
				priority: 10,
				order: rules.length,
				media: []
			});

			syncRulesInput();
			renderRules();
		});

		// Delegated rule actions.
		$rulesList.on('change', '.avgv-rule-priority-input', function () {
			var ruleIdx = parseInt($(this).closest('.avgv-attr-rule-card').attr('data-rule-index'), 10);
			var prio = parseInt($(this).val(), 10);
			if (isNaN(prio) || prio < 1) {
				prio = 10;
			}
			rules[ruleIdx].priority = Math.min(999, prio);
			syncRulesInput();
		});

		$rulesList.on('click', '.avgv-delete-rule-btn', function () {
			if (!window.confirm(i18n.confirmDeleteRule || 'Delete this attribute gallery rule?')) {
				return;
			}
			var ruleIdx = parseInt($(this).closest('.avgv-attr-rule-card').attr('data-rule-index'), 10);
			rules.splice(ruleIdx, 1);
			syncRulesInput();
			renderRules();
		});

		$rulesList.on('click', '.avgv-rule-add-images-btn', function () {
			var ruleIdx = parseInt($(this).closest('.avgv-attr-rule-card').attr('data-rule-index'), 10);
			openMediaModal(
				{
					title: i18n.selectImages,
					buttonText: i18n.addImages,
					libraryType: 'image',
					multiple: true
				},
				function (selection) {
					var media = rules[ruleIdx].media || [];
					var seen = {};
					media.forEach(function (m) {
						seen[getMediaKey(m)] = true;
					});
					mapAttachmentsToRecords(selection, 'image').forEach(function (rec) {
						var k = getMediaKey(rec);
						if (!seen[k]) {
							seen[k] = true;
							media.push(rec);
						}
					});
					rules[ruleIdx].media = media;
					syncRulesInput();
					renderRules();
				}
			);
		});

		$rulesList.on('click', '.avgv-rule-add-videos-btn', function () {
			var ruleIdx = parseInt($(this).closest('.avgv-attr-rule-card').attr('data-rule-index'), 10);
			openMediaModal(
				{
					title: i18n.selectVideos,
					buttonText: i18n.addVideos,
					libraryType: 'video',
					multiple: true
				},
				function (selection) {
					var media = rules[ruleIdx].media || [];
					var seen = {};
					media.forEach(function (m) {
						seen[getMediaKey(m)] = true;
					});
					mapAttachmentsToRecords(selection, 'video').forEach(function (rec) {
						var k = getMediaKey(rec);
						if (!seen[k]) {
							seen[k] = true;
							media.push(rec);
						}
					});
					rules[ruleIdx].media = media;
					syncRulesInput();
					renderRules();
				}
			);
		});

		$rulesList.on('click', '.avgv-rule-add-ext-video-btn', function () {
			var ruleIdx = parseInt($(this).closest('.avgv-attr-rule-card').attr('data-rule-index'), 10);
			promptExternalVideo(function (record) {
				var media = rules[ruleIdx].media || [];
				var key = getMediaKey(record);
				var exists = media.some(function (m) {
					return getMediaKey(m) === key;
				});
				if (!exists) {
					media.push(record);
					rules[ruleIdx].media = media;
					syncRulesInput();
					renderRules();
				}
			});
		});

		$rulesList.on('click', '.avgv-remove-media-btn', function () {
			var ruleIdx = parseInt($(this).closest('.avgv-attr-rule-card').attr('data-rule-index'), 10);
			var mIdx = parseInt($(this).closest('.avgv-media-tile').attr('data-index'), 10);
			if (rules[ruleIdx] && rules[ruleIdx].media && rules[ruleIdx].media[mIdx]) {
				rules[ruleIdx].media.splice(mIdx, 1);
				syncRulesInput();
				renderRules();
			}
		});

		$rulesList.on('click', '.avgv-rule-remove-all-btn', function () {
			if (!window.confirm(i18n.confirmRemoveAll || 'Remove all media?')) {
				return;
			}
			var ruleIdx = parseInt($(this).closest('.avgv-attr-rule-card').attr('data-rule-index'), 10);
			rules[ruleIdx].media = [];
			syncRulesInput();
			renderRules();
		});

		$rulesList.on('click', '.avgv-replace-media-btn', function () {
			var ruleIdx = parseInt($(this).closest('.avgv-attr-rule-card').attr('data-rule-index'), 10);
			var mIdx = parseInt($(this).closest('.avgv-media-tile').attr('data-index'), 10);
			openMediaModal(
				{
					title: i18n.replaceImage,
					buttonText: i18n.useImage,
					libraryType: 'image',
					multiple: false
				},
				function (selection) {
					var mapped = mapAttachmentsToRecords(selection, 'image');
					if (mapped.length && rules[ruleIdx] && rules[ruleIdx].media[mIdx]) {
						rules[ruleIdx].media[mIdx] = mapped[0];
						syncRulesInput();
						renderRules();
					}
				}
			);
		});

		$rulesList.on('click', '.avgv-set-poster-btn', function () {
			var ruleIdx = parseInt($(this).closest('.avgv-attr-rule-card').attr('data-rule-index'), 10);
			var mIdx = parseInt($(this).closest('.avgv-media-tile').attr('data-index'), 10);
			openMediaModal(
				{
					title: i18n.selectPoster,
					buttonText: i18n.usePoster,
					libraryType: 'image',
					multiple: false
				},
				function (selection) {
					var mapped = mapAttachmentsToRecords(selection, 'image');
					if (mapped.length && rules[ruleIdx] && rules[ruleIdx].media[mIdx]) {
						rules[ruleIdx].media[mIdx].poster_attachment_id = mapped[0].attachment_id;
						rules[ruleIdx].media[mIdx].thumb = mapped[0].thumb;
						syncRulesInput();
						renderRules();
					}
				}
			);
		});

		renderRules();
	}

	$(function () {
		initSettingsTabs();
		bindVariationGalleryEvents();
		initAttributeGalleries();
	});
})(jQuery);
