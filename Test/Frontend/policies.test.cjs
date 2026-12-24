const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
let policies;
vm.runInNewContext(fs.readFileSync(require.resolve('../../view/adminhtml/web/js/policies.js'), 'utf8'), {
    define(_, factory) {
        policies = factory((text) => text, {ui: {}}).helpers;
    },
});

test('saved frontend policy objects retain explicit false, empty sources and custom empty separators', () => {
    const settings = '{"metadata":{"source_attributes":[],"title_joiner":""},"use_category_description":false}';
    assert.equal(JSON.stringify(policies.parse(settings)), settings);
    assert.throws(() => policies.parse('[]'));
    assert.throws(() => policies.parse('false'));
});

test('policy selectors distinguish explicit yes and no from the auto mode', () => {
    assert.equal(policies.flag('true'), true);
    assert.equal(policies.flag('false'), false);
    assert.equal(policies.flag('auto'), 'auto');
});

test('duplicate or blank attributes do not silently overwrite another policy', () => {
    assert.throws(() => policies.unique([['color', 'red'], ['color', 'blue']], 'duplicate'), /duplicate/);
    assert.throws(() => policies.unique([['', 'red']], 'missing'), /missing/);
    assert.equal(JSON.stringify(policies.unique([['color', false], ['size', 'sizes']])), '{"color":false,"size":"sizes"}');
});
