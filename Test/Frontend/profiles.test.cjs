'use strict';
const assert = require('node:assert/strict');
const test = require('node:test');
const vm = require('node:vm');
const fs = require('node:fs');
let helpers;
vm.runInNewContext(fs.readFileSync(require.resolve('../../view/adminhtml/web/js/profiles.js'), 'utf8'), {
    define(_, callback) { helpers = callback(null, (s) => s).helpers; }
});

const fit = {value: 'fit', eligible: {category: 1, search: 0}, position: 30};
const tone = {value: 'tone', eligible: {category: 0, search: 1}, position: 10};
const stock = {value: 'kk_stock', special: true, enabled: false};
const items = [fit, tone, stock];

test('Panel arrangement gives each panel independent ordering and preserves nested rules', () => {
    const map = helpers.parse('{"fit":{"dependencies":[{"tone":[1,2]}]},"tone":{"position":10}}');
    assert.equal(helpers.panelOrder(items, map, 'sidebar', 'both').join(), 'tone,fit');
    helpers.place(map, fit, 'sidebar', 'sidebar', 'tone', items, 'both');
    assert.equal(helpers.panelOrder(items, map, 'sidebar', 'both').join(), 'fit,tone');
    assert.equal(helpers.panelOrder(items, map, 'top', 'both').join(), 'tone,fit');
    assert.equal(map.tone.side_position, 20);
    assert.equal(map.fit.dependencies[0].tone.join(), '1,2');
});

test('Panel arrangement removes and restores regular and special filters without discarding their profiles', () => {
    const map = helpers.parse('{"kk_stock":{"top_position":5,"side_position":15,"label":"Stock"},"fit":{}}');
    helpers.place(map, stock, null, 'top', null, items, 'sidebar');
    helpers.place(map, stock, null, 'sidebar', 'fit', items, 'sidebar');
    assert.equal(map.kk_stock.enabled, 'yes');
    assert.equal(map.kk_stock.placement, 'both');
    assert.equal(map.kk_stock.top_position, 10);
    assert.equal(map.kk_stock.side_position, 20);
    assert.equal(map.kk_stock.label, 'Stock');
    helpers.place(map, stock, 'sidebar', null, null, items, 'sidebar');
    assert.equal(map.kk_stock.placement, 'top');
    helpers.place(map, stock, 'top', null, null, items, 'sidebar');
    assert.equal(map.kk_stock.enabled, 'no');
    helpers.place(map, fit, 'sidebar', null, null, items, 'sidebar');
    assert.equal(map.fit.visibility, 'hide');
    helpers.place(map, fit, null, 'top', null, items, 'sidebar');
    assert.equal(map.fit.visibility, undefined);
    assert.equal(helpers.panelOrder(items, map, 'top', 'sidebar').join(), 'fit');
    helpers.setOptional(map.fit, 'top_position', '', true);
    helpers.setOptional(map.fit, 'side_position', '0', true);
    assert.equal(map.fit.top_position, undefined);
    assert.equal(map.fit.side_position, 0);
});

test('Panel arrangement refuses to overwrite malformed rows and handles an attribute matching an object prototype key', () => {
    for (const invalid of ['[{}]', '{"x":4}', '{"x":null}', '{"x":[]}', '{']) {
        assert.throws(() => helpers.parse(invalid));
    }
    const map = helpers.parse('{}');
    const item = {value: 'constructor', eligible: {category: 1, search: 0}};
    helpers.place(map, item, 'sidebar', 'top', null, [item], 'sidebar');
    assert.equal(map.constructor.placement, 'top');
    assert.equal(map.constructor.top_position, 10);
});
