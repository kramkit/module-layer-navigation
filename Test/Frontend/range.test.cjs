const assert = require('node:assert/strict');
const {test} = require('node:test');
const {numberFormat, parseBound, parameter, selectionUrl} = require('../../view/frontend/web/js/range.js');

test('reads locale decimals and localized digits without interpreting group separators', () => {
    assert.equal(parseBound(' -1,2500 ', numberFormat('de-DE'), true), -1.25);
    assert.equal(parseBound('١٫٢٥', numberFormat('ar-u-nu-arab'), true), 1.25);
    assert.equal(parseBound('.75', numberFormat('en'), true), 0.75);
    assert.equal(parseBound('  ', numberFormat('en'), true), null);
    assert.ok(Number.isNaN(parseBound('1.234,5', numberFormat('de-DE'), true)));
    assert.ok(Number.isNaN(parseBound('3e4', numberFormat('en'), true)));
    assert.ok(Number.isNaN(parseBound('-2', numberFormat('en'), false)));
});

test('serializes open, inverted and converted bounds to Magento range syntax', () => {
    assert.equal(parameter(42, 12.5, 2), '6.25-21');
    assert.equal(parameter(null, -0.125, 1), '--0.125');
    assert.equal(parameter(0, null, 1), '0-');
    assert.equal(parameter(null, 0, 1), '-0');
    assert.equal(parameter(null, null, 1), '');
    assert.equal(parameter(NaN, 1, 1), null);
    assert.equal(parameter(1, 2, 0), null);
    assert.equal(parameter(1e10, 1e11, 0.01), null);
});

test('retains other filters and never constructs an off-origin navigation target', () => {
    const current = 'https://shop.example/catalogsearch/result/?q=coat&price=10-20&p=2';
    const clean = '/catalogsearch/result/?q=coat&brand=7&product_list_order=name';
    const next = selectionUrl(clean, current, 'price', '5-15');
    assert.equal(next.pathname, '/catalogsearch/result/');
    assert.equal(next.searchParams.get('q'), 'coat');
    assert.equal(next.searchParams.get('brand'), '7');
    assert.equal(next.searchParams.get('product_list_order'), 'name');
    assert.equal(next.searchParams.get('price'), '5-15');
    assert.ok(!next.searchParams.has('p'));
    assert.ok(!selectionUrl(current, current, 'price', '').searchParams.has('price'));
    assert.equal(selectionUrl('https://other.example/', current, 'price', '5-15'), null);
    assert.equal(selectionUrl('javascript:alert(1)', current, 'price', '5-15'), null);
});
