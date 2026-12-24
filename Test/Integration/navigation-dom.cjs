/** Offline DOM regression tests. Run with jsdom 26 available to Node. */
const test = require('node:test');
const assert = require('node:assert/strict');
const {JSDOM, VirtualConsole} = require('jsdom');
const {start, pageChanges} = require('../../view/frontend/web/js/navigation.js');
const base = 'https://store.example/shoes.html';
const black = base + '/f/color~black.html';
const listingFormat = 'kk_format=listing';

function page(theme, mode, selected) {
    const title = selected ? 'Black shoes' : 'Shoes';
    const url = selected ? black : base;
    const target = selected ? base : black;
    const facet = '<div class="kk-facet" data-kk-code="color"><a data-kk-link data-kk-value="7" href="' +
        target + '">Black</a></div>';
    const shell = theme === 'hyva' ? '<div x-data="initLayeredNavigation"><div id="filters-content">' +
        facet + '</div></div>' : '<div id="layered-filter-block"><div class="filter-content">' +
        '<div class="filter-options">' + facet + '</div></div></div>';
    return '<!DOCTYPE html><html lang="en"><head><title>' + title + '</title><meta name="description" content="' +
        title + '"><link rel="canonical" href="' + url + '"></head><body>' +
        '<div class="switcher-store"><a href="' + url + '?store=2">Switch store</a></div>' +
        '<main><h1 class="page-title">' + title + '</h1><div class="category-view">' + title +
        '</div><div class="columns"><div class="sidebar-main">' + shell + '</div><div class="column main">' +
        '<nav data-kk-category-tree="fold">' + title + '</nav>' +
        (selected ? '<section data-kk-page-content="top">Black banner</section>' : '') +
        '<div class="products wrapper">' + title + '</div></div></div></main>' +
        '<div data-kk-navigation data-kk-context="1|catalog_category_view|3" data-kk-friendly="f" data-mode="' +
        mode + '" data-total="' + (selected ? 2 : 12) + '"></div></body></html>';
}

function htmlResponse(html, url) {
    const response = new Response(html, {headers: {'Content-Type': 'text/html'}});
    if (url) Object.defineProperty(response, 'url', {value: url});
    return response;
}

function environment(theme, mode, mobile = false, initial = page(theme, mode, false), virtualConsole, deferAlpine = false) {
    const {window} = new JSDOM(initial, {url: base, virtualConsole});
    global.window = window;
    global.document = window.document;
    global.DOMParser = window.DOMParser;
    global.CustomEvent = window.CustomEvent;
    window.matchMedia = () => ({matches: mobile, addEventListener() {}});
    if (theme === 'hyva') {
        window.hyva = {};
        if (!deferAlpine) window.Alpine = {mutateDom: (fn) => fn(), destroyTree() {}, initTree() {}};
    } else {
        const handlers = new Map();
        window.require = (_, callback) => callback({applyFor() {}}, window.jQuery);
        window.jQuery = (nodes) => ({
            remove: () => [nodes].flat().forEach((node) => node.remove()),
            on: (names, handler) => names.split(' ').forEach(name => handlers.set(name, handler)),
            trigger: (name) => handlers.get(name)?.()
        });
    }
    window.fetch = async (url) => htmlResponse(page(theme, mode, new URL(url).pathname === new URL(black).pathname), url);
    start(document.querySelector('[data-kk-navigation]'));
    return window;
}

const settle = () => new Promise((resolve) => setImmediate(resolve));
for (const [theme, drawer] of [
    ['luma', '.filter-options'],
    ['hyva', '#filters-content > .kk-navigation__body']
]) {
    test(theme + ' keeps filter confirmation inside the mobile panel across draft updates', async () => {
        const win = environment(theme, 'apply', true);
        const panel = () => win.document.querySelector(drawer + ' > .kk-navigation__actions');
        const button = () => panel().querySelector('.kk-navigation__commit');
        try {
            assert.equal(button().disabled, true);
            assert.equal(button().textContent, 'Update products');
            assert.equal(panel().querySelector('.kk-navigation__discard').textContent, 'Discard changes');
            const link = () => win.document.querySelector('[data-kk-link]');
            link().focus();
            link().click();
            await settle();
            assert.equal(button().disabled, false);
            assert.equal(panel().querySelector('.kk-navigation__count').textContent, 'Matching products: 2');
            assert.equal(win.document.querySelector('.kk-navigation__message[role=status]').textContent, 'Matching products: 2');
            assert.equal(panel().querySelector('[aria-live], [role=status]'), null);
            assert.equal(win.document.activeElement, link());
            assert.equal(win.location.href, base);
            button().click();
            await settle();
            assert.equal(win.location.href, black);
            assert.equal(button().disabled, true);
        } finally {
            win.close();
        }
    });
}

for (const theme of ['hyva', 'luma']) {
    for (const mode of ['apply', 'instant']) {
        test(theme + ' ' + mode + ' restores both SEO and category content', async () => {
            const win = environment(theme, mode);
            const query = (s) => win.document.querySelector(s);
            const click = async (s) => { query(s).click(); await settle(); };
            const requests = [];
            const fetch = win.fetch;
            win.fetch = (url, options) => {
                requests.push(url);
                assert.equal(options.credentials, 'same-origin');
                assert.equal(options.redirect, 'error');
                assert.equal(options.headers.Accept, 'text/html');
                assert.equal(options.headers['X-Requested-With'], 'XMLHttpRequest');
                assert.equal(options.signal.aborted, false);
                return fetch(url);
            };
            try {
                assert.equal(query('[data-kk-link]').href, black);
                await click('[data-kk-link]');
                if (mode === 'apply') {
                    assert.equal(win.document.title, 'Shoes');
                    assert.equal(query('[data-kk-category-tree]').textContent, 'Black shoes');
                    await click('.kk-navigation__discard');
                    assert.equal(query('[data-kk-category-tree]').textContent, 'Shoes');
                    await click('[data-kk-link]');
                    await click('.kk-navigation__commit');
                }
                assert.equal(win.location.href, black);
                assert.equal(win.document.title, 'Black shoes');
                assert.equal(query('.products.wrapper').textContent, 'Black shoes');
                assert.equal(query('h1').textContent, 'Black shoes');
                assert.equal(query('.category-view').textContent, 'Black shoes');
                assert.equal(query('link[rel="canonical"]').href, black);
                assert.equal(query('.switcher-store a').href, black + '?store=2');
                assert.equal(query('[data-kk-page-content]').textContent, 'Black banner');
                assert.equal(query('[data-kk-link]').href, base);
                const back = new Promise((resolve) => win.addEventListener('popstate', resolve, {once: true}));
                win.history.back();
                await back;
                await settle();
                assert.equal(win.location.href, base);
                assert.equal(win.document.title, 'Shoes');
                assert.equal(query('[data-kk-page-content]'), null);
                assert.equal(query('link[rel="canonical"]').href, base);
                assert.equal(query('.category-view').textContent, 'Shoes');
                assert.equal(query('[data-kk-link]').href, black);
                const selectedRequests = mode === 'apply' ? 3 : 1;
                assert.deepEqual(requests, [...Array(selectedRequests).fill(black + '?' + listingFormat),
                    base + '?' + listingFormat]);
            } finally {
                win.close();
            }
        });
    }
}

test('listing requests preserve existing query fields and commit only the native destination', async () => {
    const win = environment('luma', 'instant');
    const target = black + '?q=one%20two&tag=%7e&tag=a%2Bb&note=kk_format%3Dlisting';
    try {
        const fetch = win.fetch;
        const requests = [];
        win.fetch = (url, options) => {
            requests.push(url);
            return fetch(url, options);
        };
        const navigate = (url) => win.document.dispatchEvent(new win.CustomEvent('kramkit:navigate', {
            cancelable: true, detail: {url}
        }));
        assert.equal(navigate(black + '?kk_format=json'), true);
        assert.equal(navigate('https://other.example/shoes.html'), true);
        assert.deepEqual(requests, []);
        assert.equal(navigate(target), false);
        await settle();
        assert.deepEqual(requests, [target + '&' + listingFormat]);
        assert.equal(win.location.href, target);
        assert.equal(win.document.querySelector('link[rel="canonical"]').href, black);
        assert.equal(win.document.querySelector('[data-kk-link]').href, base);
    } finally {
        win.close();
    }
});

test('rapid friendly filter clicks use the updated native link for the next listing request', async () => {
    const win = environment('luma', 'instant');
    try {
        const fetch = win.fetch;
        const requests = [];
        win.fetch = (url, options) => new Promise((resolve) => {
            requests.push({url, respond: () => resolve(fetch(url, options))});
        });
        const link = win.document.querySelector('[data-kk-link]');
        link.click();
        link.click();
        assert.deepEqual(requests.map(({url}) => url), [black + '?' + listingFormat]);
        requests[0].respond();
        await settle();
        assert.equal(win.location.href, black);
        assert.deepEqual(requests.map(({url}) => url), [black + '?' + listingFormat, base + '?' + listingFormat]);
        requests[1].respond();
        await settle();
        assert.equal(win.location.href, base);
        assert.equal(win.document.querySelector('[data-kk-link]').href, black);
    } finally {
        win.close();
    }
});

test('a late response cannot overwrite a newer listing selection', async () => {
    const win = environment('luma', 'instant');
    const target = black + '?order=price';
    try {
        const fetch = win.fetch;
        const requests = [];
        win.fetch = (url, options) => new Promise((resolve) => {
            requests.push({url, signal: options.signal, respond: () => resolve(fetch(url, options))});
        });
        win.document.querySelector('[data-kk-link]').click();
        win.document.dispatchEvent(new win.CustomEvent('kramkit:navigate', {
            cancelable: true, detail: {url: target}
        }));
        assert.deepEqual(requests.map(({url}) => url), [black + '?' + listingFormat, target + '&' + listingFormat]);
        assert.equal(requests[0].signal.aborted, true);
        requests[1].respond();
        await settle();
        requests[0].respond();
        await settle();
        assert.equal(win.location.href, target);
    } finally {
        win.close();
    }
});

test('unsupported listing markup falls back to the native destination', async () => {
    const virtualConsole = new VirtualConsole();
    const browserErrors = [];
    virtualConsole.on('jsdomError', (error) => browserErrors.push(error.message));
    const win = environment('luma', 'instant', false, undefined, virtualConsole);
    try {
        const leaving = [];
        win.document.addEventListener('kramkit:listing-leaving', (event) => leaving.push(event.detail.url));
        win.fetch = async (url) => htmlResponse(page('luma', 'instant', true)
            .replace('data-kk-context="1|catalog_category_view|3"', 'data-kk-context="1|catalog_category_view|4"'), url);
        win.document.querySelector('[data-kk-link]').click();
        await settle();
        assert.deepEqual(leaving, [black]);
        assert.deepEqual(browserErrors, ['Not implemented: navigation (except hash changes)']);
        assert.equal(win.location.href, base);
        assert.equal(win.document.title, 'Shoes');
    } finally {
        win.close();
    }
});

test('a non-HTML response exposes the native fallback during a draft', async () => {
    const win = environment('luma', 'apply');
    try {
        win.fetch = async () => new Response('{}', {headers: {'Content-Type': 'application/json'}});
        win.document.querySelector('[data-kk-link]').click();
        await settle();
        const fallback = win.document.querySelector('.kk-navigation__fallback');
        assert.equal(fallback.hidden, false);
        assert.equal(fallback.href, black);
        assert.equal(win.location.href, base);
    } finally {
        win.close();
    }
});

test('instant filtering updates a cross-origin HTTPS canonical', async () => {
    const win = environment('luma', 'instant');
    const canonical = 'https://catalog.example/black-shoes';
    try {
        win.fetch = async () => new Response(page('luma', 'instant', true)
            .replace('rel="canonical" href="' + black, 'rel="canonical" href="' + canonical), {
            headers: {'Content-Type': 'text/html'}
        });
        win.document.querySelector('[data-kk-link]').click();
        await settle();
        assert.equal(win.location.href, black);
        assert.equal(win.document.querySelector('.products.wrapper').textContent, 'Black shoes');
        assert.equal(win.document.head.querySelector('link[rel="canonical"]').href, canonical);
    } finally {
        win.close();
    }
});

test('a removed draft option moves focus to an enabled filter action', async () => {
    const win = environment('luma', 'apply');
    try {
        win.fetch = async () => new Response(page('luma', 'apply', true)
            .replace(/<a data-kk-link .*?<\/a>/, '<span>Black</span>'), {
            headers: {'Content-Type': 'text/html'}
        });
        const link = win.document.querySelector('[data-kk-link]');
        link.focus();
        link.click();
        await settle();
        const discard = win.document.querySelector('.kk-navigation__discard');
        assert.equal(discard.disabled, false);
        assert.equal(win.document.activeElement, discard);
        assert.equal(win.location.href, base);
    } finally {
        win.close();
    }
});

test('listing head rejects unsafe canonical and cross-origin pagination destinations', () => {
    const win = environment('luma', 'instant');
    try {
        const doc = new DOMParser().parseFromString(page('luma', 'instant', true), 'text/html');
        const link = doc.head.querySelector('link[rel="canonical"]');
        const change = () => pageChanges(doc, black, document.querySelector('main'), true, []);
        for (const href of ['http://catalog.example/black-shoes', 'https://user:pass@catalog.example/black-shoes',
            '//catalog.example/black-shoes', 'javascript:void(0)']) {
            link.setAttribute('href', href);
            assert.throws(change, /Unexpected listing link/);
        }
        link.rel = 'next';
        link.href = 'https://catalog.example/black-shoes?p=2';
        assert.throws(change, /Unexpected listing link/);
    } finally {
        win.close();
    }
});

test('CMS executable content is rejected before committing the new header', () => {
    const win = environment('luma', 'instant');
    try {
        const doc = new DOMParser().parseFromString(page('luma', 'instant', true), 'text/html');
        doc.querySelector('.category-view').append(doc.createElement('script'));
        assert.throws(() => pageChanges(doc, black, document.querySelector('main'), true, []), /Unsupported/);
        assert.equal(document.querySelector('h1').textContent, 'Shoes');
    } finally {
        win.close();
    }
});

for (const theme of ['hyva', 'luma']) {
    test(theme + ' offers at most three available alternatives with counts hidden', () => {
        const filters = ['Tone', 'Fit', 'Size', 'Fabric'].map((name, index) =>
            '<div class="kk-facet" data-kk-widen="' + name + '" data-kk-code="attr' + index + '">' +
            '<li data-kk-option data-kk-selected="0" data-kk-label="Unavailable"><span></span></li>' +
            '<li data-kk-option data-kk-selected="0" data-kk-label="New">' +
            '<a data-kk-link href="?attr' + index + '=2">New</a></li></div>'
        ).join('');
        const original = page(theme, 'instant', false)
            .replace('data-total="12"', 'data-total="0" data-widen-label="Broaden" data-add-label="Include %1"')
            .replace('<div class="kk-facet"', filters + '<div class="kk-facet"');
        const win = environment(theme, 'instant', false, original);
        try {
            const links = Array.from(win.document.querySelectorAll('.kk-alternatives a'));
            assert.deepEqual(links.map(link => link.textContent), [
                'Tone Include New', 'Fit Include New', 'Size Include New'
            ]);
        } finally {
            win.close();
        }
    });

    test(theme + ' suggests one valid widening per filter without prefetching, then removes suggestions', async () => {
        const row = (name, url, count) => '<li data-kk-option data-kk-selected="0" data-kk-label="' + name +
            '"><a data-kk-link href="' + url + '"><span class="kk-facet__count">' + count + '</span></a></li>';
        const facet = '<div class="kk-facet" data-kk-widen="Tone" data-kk-code="color">' +
            row('Off site', 'https://other.example/shoes.html', 100) +
            row('Other listing', '/boots.html', 30) + row('Unavailable', '?color=4', 0) +
            row('Blue', '?color=3', 1) + row('Black', black, 2) + '</div>';
        const original = page(theme, 'instant', false)
            .replace('data-total="12"', 'data-total="0" data-widen-label="Broaden" data-add-label="Include %1"')
            .replace('<div class="kk-facet"', facet + facet + '<div class="kk-facet"');
        const win = environment(theme, 'instant', false, original);
        try {
            const query = selector => win.document.querySelector(selector);
            const suggestions = win.document.querySelectorAll('.kk-alternatives a');
            assert.equal(suggestions.length, 1);
            assert.equal(suggestions[0].href, black);
            assert.equal(suggestions[0].getAttribute('rel'), 'nofollow');
            assert.equal(suggestions[0].textContent, 'Tone Include Black (2)');
            let calls = 0;
            const fetch = win.fetch;
            win.fetch = (...args) => { calls++; return fetch(...args); };
            await settle();
            assert.equal(calls, 0);
            suggestions[0].focus();
            suggestions[0].click();
            await settle();
            assert.equal(calls, 1);
            assert.equal(win.location.href, black);
            assert.equal(query('.kk-alternatives'), null);
            assert.equal(win.document.activeElement, query(theme === 'luma' ? '.products.wrapper' : '.column.main'));
        } finally {
            win.close();
        }
    });
}

for (const scenario of ['empty message', 'product region', 'custom label', 'user moves focus']) {
    test('Luma keyboard focus after filtering with ' + scenario, async () => {
        const win = environment('luma', 'instant');
        try {
            const empty = scenario === 'empty message';
            const frames = [];
            win.requestAnimationFrame = callback => frames.push(callback);
            const custom = scenario === 'custom label' ? ' aria-label="Featured items"' : '';
            const options = {url: black, mode: 'mode', modeDefault: 'grid', order: 'order', orderDefault: 'name',
                direction: 'dir', directionDefault: 'asc', limit: 'limit', limitDefault: 6};
            const content = empty ? '<div class="message empty">No results</div>' :
                '<div class="toolbar-products" data-mage-init=\'' + JSON.stringify({productListToolbarForm: options}) +
                '\'><p class="toolbar-amount">Items 1-2 of 2</p></div><div class="products wrapper"' + custom + '>Product details</div>';
            const html = page('luma', 'instant', true)
                .replace('<div class="products wrapper">Black shoes</div>', content)
                .replace('data-total="2"', empty ? 'data-total="0"' : 'data-total="2"');
            win.fetch = async () => new Response(html, {headers: {'Content-Type': 'text/html'}});
            const link = win.document.querySelector('[data-kk-link]');
            link.focus();
            link.click();
            await settle();
            const destination = win.document.querySelector(empty ? '.message.empty' : '.products.wrapper');
            assert.ok(destination);
            if (!empty) {
                assert.equal(frames.length, 1);
                frames.shift()();
                assert.notEqual(win.document.activeElement, destination);
                const switcher = win.document.querySelector('.switcher-store a');
                if (scenario === 'user moves focus') switcher.focus();
                frames.shift()();
                if (scenario === 'user moves focus') {
                    assert.equal(win.document.activeElement, switcher);
                    return;
                }
            }
            assert.equal(win.document.activeElement, destination);
            assert.equal(destination.tabIndex, -1);
            if (!empty) {
                assert.equal(destination.getAttribute('role'), 'region');
                assert.equal(destination.getAttribute('aria-label'), custom ? 'Featured items' : 'Product list');
            }
            assert.equal(win.document.querySelector('.kk-navigation__message').textContent,
                'Matching products: ' + (empty ? 0 : 2));
        } finally {
            win.close();
        }
    });
}

for (const theme of ['hyva', 'luma']) {
    for (const action of ['apply', 'expire', 'storage', 'discard', 'pagehide', 'private-content-loaded', 'oversize']) {
        test(theme + ' confirms only a current compact filter preview: ' + action, async () => {
            const win = environment(theme, 'apply', true);
            const query = selector => win.document.querySelector(selector);
            const click = async selector => { query(selector).click(); await settle(); };
            let now = 15;
            let calls = 0;
            let commits = 0;
            Object.defineProperty(win.performance, 'now', {value: () => now});
            win.fetch = async (url) => {
                calls++;
                const extra = action === 'oversize' ? ' '.repeat(524289) : '';
                const html = page(theme, 'apply', true).replace('<title>Black shoes', '<title>Selection ' + calls);
                const response = htmlResponse(html + extra, url);
                response.headers.set('X-KramKit-Listing', 'compact');
                return response;
            };
            const push = win.history.pushState.bind(win.history);
            win.history.pushState = (...args) => { commits++; return push(...args); };
            try {
                await click('[data-kk-link]');
                assert.equal(calls, 1);
                assert.equal(win.document.title, 'Shoes');
                assert.equal(win.location.href, base);
                assert.equal(commits, 0);
                if (action === 'expire') now += 8001;
                if (action === 'discard') {
                    await click('.kk-navigation__discard');
                    await click('[data-kk-link]');
                }
                if (['storage', 'pagehide', 'private-content-loaded'].includes(action)) {
                    win.dispatchEvent(new win.Event(action));
                }
                await click('.kk-navigation__commit');
                const expected = action === 'apply' ? 1 : 2;
                assert.equal(calls, expected);
                assert.equal(commits, 1);
                assert.equal(win.document.title, 'Selection ' + expected);
                assert.equal(win.location.href, black);
                assert.equal(query('.products.wrapper').textContent, 'Black shoes');
                assert.equal(query('[data-kk-navigation]').dataset.total, '2');
            } finally {
                win.close();
            }
        });
    }
}

for (const event of ['customer-data-invalidate', 'customer-data-reload', 'private-content-loaded']) {
    test('customer refresh invalidates pending Apply: ' + event, async () => {
        const delayed = event === 'private-content-loaded';
        const theme = delayed ? 'hyva' : 'luma';
        const win = environment(theme, 'apply', true, undefined, undefined, delayed);
        let calls = 0;
        win.fetch = async (url) => {
            calls++;
            const response = htmlResponse(page(theme, 'apply', true), url);
            response.headers.set('X-KramKit-Listing', 'compact');
            return response;
        };
        try {
            win.document.querySelector('[data-kk-link]').click();
            await settle();
            assert.equal(calls, 1);
            if (!delayed) win.jQuery(win.document).trigger(event);
            win.document.querySelector('.kk-navigation__commit').click();
            if (delayed) {
                win.dispatchEvent(new win.Event(event));
                win.Alpine = {mutateDom: (fn) => fn(), destroyTree() {}, initTree() {}};
                win.document.dispatchEvent(new win.Event('alpine:initialized'));
            }
            await settle();
            assert.equal(calls, 2);
            assert.equal(win.location.href, black);
        } finally {
            win.close();
        }
    });
}
