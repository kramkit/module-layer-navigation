const assert = require('node:assert/strict');
const test = require('node:test');
const {automatic, pageUrl, sameListing, uniqueCards, readMarker, restoreRange} =
    require('../../view/frontend/web/js/scroll.js');

const listing = 'https://store.example/trail.html?color=2&product_list_order=price';
const card = (href) => ({
    querySelector: (selector) => selector.startsWith('a.') ? {getAttribute: () => href} : null
});

test('changes only pagination and accepts a normalized search route', () => {
    assert.equal(pageUrl(listing + '&p=2', 'p', 1).href, listing);
    assert.equal(pageUrl(listing, 'p', 4).href, listing + '&p=4');
    const search = 'https://store.example/catalogsearch/result/?q=boots';
    assert.ok(sameListing(search, 'https://store.example/catalogsearch/result/index/?p=2&q=boots', 'p'));
    assert.ok(sameListing(listing, listing + '&p=4', 'p'));
    assert.ok(!sameListing(listing, listing.replace('color=2', 'color=3'), 'p'));
    assert.ok(!sameListing(listing, listing.replace('/trail.html', '/other.html'), 'p'));
    assert.ok(!sameListing(listing, listing.replace('store.example', 'other.example'), 'p'));
});

test('switches loading mode and caps automatic batches so the footer stays reachable', () => {
    assert.ok(!automatic('off', 0, 0, 3, false));
    assert.ok(!automatic('button', 5, 0, 3, false));
    assert.ok(automatic('auto', 0, 3, 2, false));
    assert.ok(!automatic('auto', 0, 4, 2, false));
    assert.ok(automatic('auto_to_button', 0, 2, 3, false));
    assert.ok(!automatic('auto_to_button', 1, 3, 3, false));
    assert.ok(!automatic('button_to_auto', 2, 0, 3, false));
    assert.ok(automatic('button_to_auto', 3, 0, 3, false));
    assert.ok(!automatic('button_to_auto', 3, 8, 3, false));
    assert.ok(!automatic('auto', 0, 0, 3, true));
});

test('deduplicates products both within a response and against loaded cards', () => {
    const first = card('/boots.html?q=old');
    const duplicate = card('/boots.html?q=new');
    const last = card('/coat.html');
    const keys = new Set(['/hat.html']);
    const cards = uniqueCards([card('/hat.html'), first, duplicate, last], keys, listing);
    assert.deepEqual([...cards.keys()], ['/boots.html', '/coat.html']);
    assert.equal(cards.get('/boots.html'), first);
    assert.throws(() => uniqueCards([card('https://other.example/something')], keys, listing), /Unsupported product card/);
});

test('rejects incomplete, inconsistent, or oversized saved states', () => {
    assert.deepEqual(readMarker({current: '2', last: '8', total: '89', pageKey: 'p'}),
        {current: 2, last: 8, total: 89, pageKey: 'p'});
    assert.equal(readMarker({current: '9', last: '8', total: '89', pageKey: 'p'}), null);
    assert.equal(readMarker({current: '1', last: '8', total: '89', pageKey: '<p>'}), null);
    const history = {href: listing, first: 1, last: 4, y: 2200};
    assert.equal(restoreRange(history, listing, 2, 7), history);
    assert.equal(restoreRange(history, listing + '&p=2', 2, 7), null);
    assert.equal(restoreRange({...history, first: 3}, listing, 2, 7), null);
    assert.equal(restoreRange({...history, last: 13}, listing, 2, 20), null);
});

test('applies custom page and automatic limits without bypassing reduced data mode', () => {
    assert.ok(automatic('auto', 0, 5, 2, false, '6'));
    assert.ok(!automatic('auto', 0, 6, 2, false, '6'));
    assert.ok(!automatic('auto', 0, 0, 2, true, '6'));
    assert.ok(!automatic('auto', 0, 5, 2, false, '999'));
    const state = {href: listing, first: 1, last: 17};
    assert.equal(restoreRange(state, listing, 3, 20, 16), null);
    assert.equal(restoreRange(state, listing, 3, 20, 17), state);
});

test('toolbar range follows mounted products, even when the previous page was loaded', () => {
    const {visibleRange} = require('../../view/frontend/web/js/scroll.js');
    assert.deepEqual(visibleRange(1, 6, 12, 12), [1, 12, 12]);
    assert.deepEqual(visibleRange(2, 6, 8, 14), [7, 14, 14]);
    assert.deepEqual(visibleRange(1, 6, 14, 14), [1, 14, 14]);
});
