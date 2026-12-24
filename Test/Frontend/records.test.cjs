const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
let records;
vm.runInNewContext(fs.readFileSync(require.resolve('../../view/adminhtml/web/js/records.js'), 'utf8'), {
    define(_, factory) { records = factory((text) => text).helpers; }
});

test('landing edit, rename and bulk removal preserve fields in unrelated records', () => {
    const data = '{"old":{"title":"A"},"other":{"conditions":{"size":[4]}},"last":{}}';
    const next = records.change(data, 'old', 'new-key', {title: 'B', sitemap: true});
    assert.equal(JSON.parse(next)['new-key'].sitemap, true);
    assert.deepEqual(JSON.parse(records.remove(next, ['last', 'new-key'])), {other: {conditions: {size: [4]}}});
});

test('malformed records and collisions never overwrite another record', () => {
    for (const key of ['other', '0', '__proto__', 'bad key']) {
        assert.throws(() => records.change('{"other":{}}', '', key, {}));
    }
    assert.throws(() => records.remove('{"other":[]}', ['other']));
    assert.throws(() => records.change('{}', '', 'new', false));
});


test('the category editor accepts old single-category and new category selections', () => {
    assert.deepEqual(Array.from(records.categories({category: 7})), [7]);
    assert.deepEqual(Array.from(records.categories({category: 7, categories: [8, 9]})), [8, 9]);
    assert.deepEqual(Array.from(records.categories({})), []);
});

test('condition values preserve IDs, stock choices and price ranges with their expected types', () => {
    assert.equal(records.conditionValue('color', '17'), 17);
    assert.equal(records.conditionValue('boolean_option', '0'), 0);
    assert.equal(records.conditionValue('kk_stock', 'out'), 'out');
    assert.equal(records.conditionValue('price', '10.25-200'), '10.25-200');
    assert.throws(() => records.conditionValue('color', '11abc'));
    assert.throws(() => records.conditionValue('price', '10'));
});
