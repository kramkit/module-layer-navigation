const assert = require('node:assert/strict');
const test = require('node:test');
const {readToolbar, listingUrl, filterUrl, sameSelection, toolbarUrl, readWidgetConfig, safeAlpine} =
    require('../../view/frontend/web/js/navigation.js');

const category = 'https://store.example/trail.html';
const search = 'https://store.example/uk/catalogsearch/result/';

function link(href, {clear = false, code, value} = {}) {
    return {
        href,
        closest(selector) {
            if (selector === '.filter-actions') {
                return clear;
            }
            return code ? {dataset: {kkCode: code}} : null;
        },
        hasAttribute: (attribute) => attribute === 'data-kk-link',
        dataset: {kkValue: value}
    };
}

test('accepts native catalogue URLs on the same origin and store route', () => {
    assert.equal(listingUrl('?tone=2', category).href, category + '?tone=2');
    const indexed = 'https://store.example/uk/catalogsearch/result/index/?tone=2&q=trail';
    assert.equal(listingUrl(indexed, search).href, indexed);
    assert.equal(listingUrl(indexed, 'https://store.example/en/catalogsearch/result/'), null);
    for (const candidate of ['//elsewhere.example/trail.html', 'http://store.example/trail.html',
        'javascript:alert(1)', 'https://user@store.example/trail.html', '/checkout/cart/', '#filters']) {
        assert.equal(listingUrl(candidate, category), null, candidate);
    }
});

test('compares selection across native search aliases and parameter order', () => {
    const first = new URL(search + '?q=trail&tone=2');
    const second = new URL(search + 'index/?tone=2&q=trail');
    assert.equal(sameSelection(first, second), true);
    assert.equal(sameSelection(first, new URL(search + '?q=trail&tone=3')), false);
});

test('rebases new choices on a pending draft and drops the previous catalogue page', () => {
    const shown = new URL(category + '?tone=2&p=6');
    const pending = new URL(category + '?tone=2&width=7');
    const red = link(category + '?tone=2,4&p=6', {code: 'tone', value: '4'});
    assert.equal(filterUrl(red, shown, pending, 'p').href, category + '?width=7&tone=2%2C4');
    const toggle = filterUrl(red, shown, new URL(category + '?tone=2,4&width=7'), 'p');
    assert.equal(toggle.href, category + '?width=7&tone=2');
});

test('reset uses the native clear URL and preserves the search term and sort', () => {
    const initial = new URL(search + '?tone=2&q=trail&product_list_order=price');
    const draft = new URL(search + 'index/?tone=2&width=7&q=trail&product_list_order=price');
    const clear = link(search + 'index/?q=trail&product_list_order=price', {clear: true});
    assert.equal(filterUrl(clear, initial, draft, 'p').href, search + 'index/?q=trail&product_list_order=price');
});

test('sort and page size retain filters while writing Magento toolbar defaults', () => {
    const options = {order: 'product_list_order', orderDefault: 'position', limit: 'product_list_limit', limitDefault: 6,
        mode: 'product_list_mode', modeDefault: 'grid', page: 'p'};
    const initial = new URL(category + '?tone=2&p=3');
    const sorted = toolbarUrl(initial, options, 'order', 'price', false);
    assert.equal(sorted.href, category + '?tone=2&p=3&product_list_order=price');
    assert.equal(toolbarUrl(sorted, options, 'order', 'position', false).href, initial.href);
    assert.equal(toolbarUrl(initial, options, 'limit', '12', false).href, category + '?tone=2&p=2&product_list_limit=12');
    assert.equal(toolbarUrl(initial, options, 'mode', 'list', true).href, category + '?tone=2&product_list_mode=list');
});

test('admits established Alpine directives and Magento widgets only', () => {
    assert.equal(safeAlpine('x-data', 'initProductItemImage'), true);
    assert.equal(safeAlpine('@update-prices-12.window', 'updatePrice($event.detail);'), true);
    assert.equal(safeAlpine('x-id', "['old\\u002Dprice\\u002D1']"), true);
    assert.equal(safeAlpine(':id', "$id('old\\u002Dprice\\u002D1')"), true);
    assert.ok(!safeAlpine('x-html', 'run()'));
    assert.ok(!safeAlpine('@click.prevent', 'addToCompare(12);location.reload()'));
    assert.deepEqual(readWidgetConfig('{"accordion":{"active":false}}', false), {accordion: {active: false}});
    assert.deepEqual(readWidgetConfig('{"productListToolbarForm":{}}', true), {});
    assert.throws(() => readWidgetConfig('{"untrusted/module":{}}', false), /Unsupported widget/);
    assert.throws(() => readWidgetConfig('{"accordion":{"mixins":["untrusted/module"]}}', false), /Unsupported widget option/);
});

test('rebases two group clicks and a partial selection while a draft is in flight', () => {
    const shown = new URL(category + '?p=2&width=7');
    const warm = link(category + '?width=7&tone=4,5', {code: 'tone'});
    warm.dataset.kkGroupLink = '4,5';
    const cool = link(category + '?width=7&tone=6,7', {code: 'tone'});
    cool.dataset.kkGroupLink = '6,7';
    const first = filterUrl(warm, shown, shown, 'p');
    const both = filterUrl(cool, shown, first, 'p');
    assert.equal(both.href, category + '?width=7&tone=4%2C5%2C6%2C7');
    assert.equal(filterUrl(warm, shown, both, 'p').searchParams.get('tone'), '6,7');
    const partial = new URL(category + '?tone=5,6');
    assert.equal(filterUrl(warm, shown, partial, 'p').searchParams.get('tone'), '4,5,6');
});

test('friendly selections stay on the configured listing and origin in both directions', () => {
    const selected = category + '/f/tone~amber.html';
    assert.equal(listingUrl(selected, category, 'f').href, selected);
    assert.equal(listingUrl(category, selected, 'f').href, category);
    assert.equal(listingUrl(selected, category), null);
    assert.equal(listingUrl(selected + '/width~o9', selected, 'f').pathname, '/trail.html/f/tone~amber.html/width~o9');
    for (const path of ['/other.html/f/tone~amber', '/trail.html/f/%2fadmin', '/trail.html/fa/x',
        'https://else.example/trail.html/f/tone~amber', '/trail.html/f/x#other']) {
        assert.equal(listingUrl(path, selected, 'f'), null);
    }
});

test('CSP toolbar only consumes same-listing JSON; Alpine only accepts known handlers', () => {
    let options = {url: category, mode: 'product_list_mode', order: 'product_list_order',
        direction: 'product_list_dir', limit: 'product_list_limit', modeDefault: 'grid',
        orderDefault: 'position', directionDefault: 'asc', limitDefault: 6, post: false};
    const root = {querySelector: () => ({
        getAttribute: (key) => key === 'x-data' ? 'initToolbar' : JSON.stringify({productListToolbarForm: options})
    })};
    assert.deepEqual(readToolbar(root, false, category), options);
    options = {...options, url: 'https://outside.invalid/products'};
    assert.throws(() => readToolbar(root, false, category));
    for (const [directive, method] of [['x-data', 'initPriceBox'], ['x-data', 'initWishlist'],
        ['x-data', 'initCompareOnProductList'], ['x-id', 'htmlPriceIdGroup'], [':id', 'htmlPriceId'],
        ['@click.prevent', 'addToCompare'], ['@update-prices-2.window', 'updatePrice']]) {
        assert.equal(safeAlpine(directive, method), true);
        assert.ok(!safeAlpine(directive, method + ';unexpected()'));
    }
});
