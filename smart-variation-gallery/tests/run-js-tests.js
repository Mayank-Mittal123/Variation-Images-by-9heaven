/**
 * Automated JavaScript Test Suite for AVGV Frontend Gallery Resolver.
 */
'use strict';

const assert = require('assert');
const { Resolver } = require('../assets/js/frontend.js');

let passed = 0;
let failed = 0;

function test(name, fn) {
	try {
		fn();
		passed++;
		console.log(`[PASS] ${name}`);
	} catch (err) {
		failed++;
		console.error(`[FAIL] ${name} — ${err.message}`);
	}
}

const makeImg = (id) => ({
	media_type: 'image',
	attachment_id: id,
	src: `https://example.test/${id}.jpg`,
	full_src: `https://example.test/${id}-full.jpg`,
	thumb_src: `https://example.test/${id}-thumb.jpg`
});

const baseConfig = {
	wildcardValue: '__any__',
	anyAttributeKey: '__any_attribute__',
	defaultGallery: [makeImg(10), makeImg(11)],
	placeholderItem: { media_type: 'image', attachment_id: 0, src: 'placeholder.png', is_placeholder: true },
	attributeRules: [
		{ id: 'r1', attribute: 'pa_color', value: 'red', priority: 10, order: 0, items: [makeImg(101), makeImg(102)] },
		{ id: 'r2', attribute: 'pa_color', value: 'blue', priority: 10, order: 1, items: [makeImg(103)] },
		{ id: 'r3', attribute: 'pa_color', value: '__any__', priority: 10, order: 2, items: [makeImg(104)] },
		{ id: 'r4', attribute: '__any_attribute__', value: '__any__', priority: 20, order: 3, items: [makeImg(105)] }
	],
	settings: {
		galleryPriority: 'variation_first',
		fallbackBehavior: 'wc_default',
		displayMode: 'replace',
		enableVariationGalleries: true,
		enableAttributeGalleries: true,
		enableWildcardGalleries: true
	}
};

test('Partial selection (Color=Red, Size empty) immediately displays Red gallery', () => {
	const res = Resolver.resolve(baseConfig, null, { attribute_pa_color: 'red', attribute_pa_size: '' });
	assert.strictEqual(res.source, 'exact_attribute');
	assert.strictEqual(res.items[0].attachment_id, 101);
});

test('Changing Size while keeping Color=Red produces identical gallery signature (prevents flicker)', () => {
	const resS = Resolver.resolve(baseConfig, { variation_id: 1 }, { attribute_pa_color: 'red', attribute_pa_size: 's' });
	const resXL = Resolver.resolve(baseConfig, { variation_id: 4 }, { attribute_pa_color: 'red', attribute_pa_size: 'xl' });
	assert.strictEqual(Resolver.gallerySignature(resS.items), Resolver.gallerySignature(resXL.items));
});

test('Any Color wildcard matches Green and Black', () => {
	const resGreen = Resolver.resolve(baseConfig, { variation_id: 11 }, { attribute_pa_color: 'green', attribute_pa_size: 'm' });
	const resBlack = Resolver.resolve(baseConfig, { variation_id: 16 }, { attribute_pa_color: 'black', attribute_pa_size: 'l' });
	assert.strictEqual(resGreen.source, 'wildcard_attribute');
	assert.strictEqual(resGreen.items[0].attachment_id, 104);
	assert.strictEqual(resBlack.items[0].attachment_id, 104);
});

test('Unselected Color does NOT match Any Color wildcard; falls through to Any Attribute', () => {
	const res = Resolver.resolve(baseConfig, null, { attribute_pa_color: '', attribute_pa_size: 'l' });
	assert.strictEqual(res.source, 'any_attribute');
	assert.strictEqual(res.items[0].attachment_id, 105);
});

test('Variation Gallery First vs Attribute Gallery First priority switching', () => {
	const variationWithCustom = { variation_id: 1, avgv_variation_gallery: [makeImg(200)] };
	const vFirst = Resolver.resolve(baseConfig, variationWithCustom, { attribute_pa_color: 'red', attribute_pa_size: 's' });
	assert.strictEqual(vFirst.source, 'variation');
	assert.strictEqual(vFirst.items[0].attachment_id, 200);

	const attrFirstConfig = {
		...baseConfig,
		settings: { ...baseConfig.settings, galleryPriority: 'attribute_first' }
	};
	const aFirst = Resolver.resolve(attrFirstConfig, variationWithCustom, { attribute_pa_color: 'red', attribute_pa_size: 's' });
	assert.strictEqual(aFirst.source, 'exact_attribute');
	assert.strictEqual(aFirst.items[0].attachment_id, 101);
});

test('Append mode appends parent gallery and removes duplicate media automatically', () => {
	const appendConfig = {
		...baseConfig,
		settings: { ...baseConfig.settings, displayMode: 'append' }
	};
	const variation = { variation_id: 1, avgv_variation_gallery: [makeImg(200), makeImg(10)] };
	const res = Resolver.resolve(appendConfig, variation, { attribute_pa_color: 'red', attribute_pa_size: 's' });
	assert.deepStrictEqual(
		res.items.map((i) => i.attachment_id),
		[200, 10, 11]
	);
});

test('Reset / empty selection restores parent product default gallery', () => {
	const res = Resolver.resolve(baseConfig, null, { attribute_pa_color: '', attribute_pa_size: '' });
	assert.strictEqual(res.source, 'parent_product_gallery');
	assert.deepStrictEqual(
		res.items.map((i) => i.attachment_id),
		[10, 11]
	);
});

test('20-variation matrix resolves all 4 Colors x 5 Sizes accurately', () => {
	const colors = ['red', 'blue', 'green', 'black'];
	const sizes = ['s', 'm', 'l', 'xl', 'xxl'];
	let count = 0;
	colors.forEach((c) => {
		sizes.forEach((s) => {
			count++;
			const res = Resolver.resolve(baseConfig, { variation_id: count }, { attribute_pa_color: c, attribute_pa_size: s });
			if (c === 'red') assert.strictEqual(res.items[0].attachment_id, 101);
			else if (c === 'blue') assert.strictEqual(res.items[0].attachment_id, 103);
			else assert.strictEqual(res.items[0].attachment_id, 104);
		});
	});
	assert.strictEqual(count, 20);
});

console.log(`\nJS Tests Summary: ${passed} passed, ${failed} failed.`);
process.exit(failed > 0 ? 1 : 0);
