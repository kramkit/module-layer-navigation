const assert = require('node:assert/strict');
const {webcrypto} = require('node:crypto');
const {readFileSync} = require('node:fs');
const {test} = require('node:test');
const {runInNewContext} = require('node:vm');
const {selections, added, sameOrigin} = require('../../view/frontend/web/js/analytics.js');

const source = readFileSync(require.resolve('../../view/frontend/web/js/analytics.js'), 'utf8');

test('counts only added options from known facets, not pagination, search, or duplicates', () => {
    const codes = new Set(['kk_tone', 'kk_fit']);
    const previous = selections(new URL('https://shop.example/catalog?kk_tone=4,5&q=private'), codes);
    const next = selections(new URL('https://shop.example/catalog?kk_tone=5,6,6,group&kk_fit=14&p=2&q=new'), codes);
    assert.deepEqual(added(previous, next), [{attribute: 'kk_tone', option: 6}, {attribute: 'kk_fit', option: 14}]);
    assert.deepEqual(added(next, next), []);
    assert.deepEqual(added(new Map(), selections(new URL('https://shop.example/?kk_tone=1&kk_tone=2'), codes)), []);
});

test('bounds the payload and never accepts a cross-origin endpoint', () => {
    const base = 'https://shop.example/trail.html';
    const values = Array.from({length: 40}, (value, index) => index + 1).join(',');
    const options = selections(new URL('https://shop.example/?kk_tone=' + values), new Set(['kk_tone']));
    assert.equal(added(new Map(), options).length, 32);
    assert.equal(sameOrigin('/kk-analytics/collect/index', base).origin, 'https://shop.example');
    assert.equal(sameOrigin('https://other.example/collect', base), null);
    assert.equal(sameOrigin('https://user@shop.example/collect', base), null);
});

test('server selections cover path-only values without counting preview or query aliases twice', () => {
    const codes = new Set(['color', 'size']);
    const current = selections(new URL('https://shop.example/shoes/f/color~black?size=42&color=12'), codes,
        {color: ['11', '12'], size: ['42'], private: ['99']});
    assert.deepEqual(added(new Map(), current), [
        {attribute: 'color', option: 11}, {attribute: 'color', option: 12}, {attribute: 'size', option: 42}
    ]);
});

test('daily filter sessions rotate at UTC midnight and never span stores', () => {
    const {dailyToken} = require('../../view/frontend/web/js/analytics.js');
    const tabs = new Map();
    const store = {getItem: (k) => tabs.get(k), setItem: (k, v) => tabs.set(k, v)};
    let next = 0;
    const create = () => (++next).toString().repeat(32);
    const id = dailyToken('uk', '2026-10-01', store, create);
    assert.equal(id, dailyToken('uk', '2026-10-01', store, create));
    assert.notEqual(id, dailyToken('en', '2026-10-01', store, create));
    assert.notEqual(id, dailyToken('uk', '2026-10-02', store, create));
});

function renderUsage({enabled = true, pending = null, applied = {}, empty = false} = {}) {
    const endpoint = '/kramkit_analytics/collect/index';
    const marker = {dataset: {
        kkAnalytics: endpoint,
        kkAnalyticsStore: 'test',
        kkCategory: '6',
        kkApplied: JSON.stringify(applied),
        kkEmptyResult: empty ? '1' : '0'
    }};
    const calls = [];
    const listeners = new Map();
    const location = new URL('https://shop.example/shoes.html?q=private');
    const storage = new Map(pending ? [['kramkit-navigation-usage', JSON.stringify({
        endpoint, store: 'test', expires: Date.now() + 60000, options: pending
    })]] : []);
    runInNewContext(source, {
        window: {location, crypto: webcrypto, fetch: async (_url, {body}) => calls.push(Object.fromEntries(body))},
        document: {
            readyState: 'complete',
            cookie: 'form_key=abcdefghijklmnop',
            querySelector: () => enabled ? marker : null,
            querySelectorAll: () => [{dataset: {kkCode: 'color'}}],
            addEventListener: (event, listener) => listeners.set(event, listener)
        },
        sessionStorage: {getItem: (key) => storage.get(key), removeItem: (key) => storage.delete(key)},
        URL,
        URLSearchParams
    });
    return {
        calls,
        listingUpdate(next, operation, total) {
            marker.dataset.kkApplied = JSON.stringify(next);
            listeners.get('kramkit:listing-updated')?.({detail: {operation, total, path: location.pathname}});
        }
    };
}

test('records rendered empty combinations after a full navigation without sending search terms', () => {
    const pending = [{attribute: 'color', option: 7}];
    const applied = {color: ['7'], size: ['11']};
    const {calls} = renderUsage({pending, applied, empty: true});
    assert.equal(calls.length, 1);
    assert.equal(calls[0].empty_result, '1');
    assert.deepEqual(JSON.parse(calls[0].selection), [...pending, {attribute: 'size', option: 11}]);
    assert.deepEqual(Object.keys(calls[0]).sort(), ['category', 'empty_result', 'form_key', 'options', 'receipt', 'selection']);
    assert.deepEqual(renderUsage({enabled: false, pending, applied, empty: true}).calls, []);
    assert.deepEqual(renderUsage({applied, empty: true}).calls, []);
});

test('records empty applied AJAX listings and skips history and cleared filters', () => {
    const {calls, listingUpdate} = renderUsage({applied: {color: ['3']}});
    listingUpdate({color: ['3', '7']}, 'apply', 0);
    listingUpdate({color: ['3', '8']}, 'history', 0);
    listingUpdate({color: ['3']}, 'instant', 0);
    listingUpdate({color: ['3', '9']}, 'instant', 2);
    assert.equal(calls.length, 2);
    assert.equal(calls[0].empty_result, '1');
    assert.deepEqual(JSON.parse(calls[0].options), [{attribute: 'color', option: 7}]);
    assert.equal(calls[1].empty_result, undefined);
});
