/** Offline saved-view regression tests. Run with jsdom 26 and PHP available. */
const test = require('node:test');
const assert = require('node:assert/strict');
const {execFileSync} = require('node:child_process');
const {readFileSync} = require('node:fs');
const {resolve} = require('node:path');
const {JSDOM} = require('jsdom');

const frontend = resolve(__dirname, '../../view/frontend');
const scripts = ['navigation', 'views'].map((name) => readFileSync(
    resolve(frontend, 'web/js', name + '.js'), 'utf8'
));
const origin = 'https://store.example';
const base = origin + '/shoes.html';
const black = base + '/f/color~black.html';
const context = '1|catalog_category_view|3';
const storageKey = 'kk:views:1:' + context + ':/shoes.html';
const settle = () => new Promise((resolve) => setImmediate(resolve));

function navigationMarkup(selection, scope, mode, friendly, listingPath) {
    return execFileSync('php', ['-r', `
        function __(string $s): string { return $s; }
        $input = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
        $block = new class($input) {
            public function __construct(private array $input) {}
            public function showShortcuts(): bool { return true; }
            public function getMode(bool $mobile): string { return $this->input['mode']; }
            public function selectionJson(): string {
                return json_encode($this->input['selection'], JSON_THROW_ON_ERROR);
            }
            public function contextKey(): string { return $this->input['scope']; }
            public function friendlyKey(): string { return $this->input['friendly']; }
            public function listingPath(): string { return $this->input['listingPath']; }
            public function scrollTarget(): string { return '0'; }
            public function getResultCount(): int { return 10; }
        };
        $escaper = new class {
            public function escapeHtmlAttr(string $s): string {
                return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            }
            public function escapeHtml(string $s): string { return $this->escapeHtmlAttr($s); }
        };
        require $argv[1];
    `, resolve(frontend, 'templates/navigation.phtml')], {
        input: JSON.stringify({selection, scope, mode, friendly, listingPath}), encoding: 'utf8'
    });
}

function page({
    href = base, selection = [], target = black, scope = context, mode = 'off', friendly = 'f',
    listingPath = '/shoes.html'
} = {}) {
    const escape = (value) => value.replaceAll('&', '&amp;').replaceAll('"', '&quot;');
    return `<!doctype html><html lang="en"><head><title>Shoes</title>
        <link rel="canonical" href="${escape(href)}"></head><body>
        <main><div class="columns"><div class="sidebar-main"><div id="layered-filter-block">
        <div class="filter-content"><div class="kk-facet" data-kk-code="color">
        <a data-kk-link data-kk-value="7" href="${escape(target)}">Black</a>
        </div></div></div></div><div class="column main"><div class="products wrapper">Shoes</div>
        </div></div></main>${navigationMarkup(selection, scope, mode, friendly, listingPath)}</body></html>`;
}

function environment(options = {}, prepare = () => {}) {
    const {window} = new JSDOM(page(options), {url: options.href || base, runScripts: 'outside-only'});
    window.matchMedia = () => ({matches: false, addEventListener() {}});
    window.require = (_, callback) => callback({applyFor() {}});
    window.jQuery = (nodes) => ({remove: () => [nodes].flat().forEach((node) => node.remove())});
    const query = (selector) => window.document.querySelector(selector);
    const view = (name) => query('[data-view-' + name + ']');
    const saved = () => [...view('list').querySelectorAll('a')].map((link) => link.href);
    const apply = (url, selection, operation = 'instant') => {
        window.history.replaceState(null, '', url);
        query('[data-kk-navigation]').dataset.kkSelection = JSON.stringify(selection);
        window.document.dispatchEvent(new window.CustomEvent('kramkit:listing-updated', {
            detail: {operation}
        }));
    };
    prepare(window);
    for (const script of scripts) window.eval(script);
    return {window, query, view, saved, apply};
}

test('mounts in the listing and saves up to five distinct views, newest first', (t) => {
    const {window, query, view, saved, apply} = environment();
    t.after(() => window.close());
    assert.equal(query('.column.main').firstElementChild, query('[data-kk-views]'));
    assert.equal(query('[data-kk-views]').hidden, true);

    const links = [];
    for (const color of ['black', 'blue', 'green', 'red', 'white', 'yellow']) {
        const link = base + '/f/color~' + color + '.html';
        links.unshift(link);
        apply(link, {color: [color]});
        assert.equal(view('title').textContent, color);
        view('save').click();
        assert.equal(view('save').querySelector('[data-saved-label]').hidden, false);
        assert.equal(query('.kk-views__status').textContent, 'Filters saved');
    }
    assert.deepEqual(saved(), links.slice(0, 5));
    assert.equal(view('count').textContent, '5');
    assert.equal(view('list').querySelector('[aria-current=page]').href, links[0]);
    assert.equal(view('list').querySelector('[data-view-remove]').getAttribute('aria-label'), 'Remove yellow');
    view('save').click();
    assert.deepEqual(saved(), links.slice(1, 5));
    assert.equal(query('.kk-views__status').textContent, 'Saved view removed');
    view('list').querySelector('[data-view-remove]').click();
    assert.deepEqual(saved(), links.slice(2, 5));
    assert.deepEqual(JSON.parse(window.localStorage.getItem(storageKey)).map(({url}) => url), links.slice(2, 5));
});

test('renames a legacy saved view with keyboard controls and keeps names out of links', async (t) => {
    const options = {href: black, selection: {color: ['Black']}};
    const {window, query, view, saved} = environment(options, (win) => {
        win.localStorage.setItem(storageKey, JSON.stringify([{url: black, title: 'Black'}]));
    });
    t.after(() => window.close());
    query('details').open = true;
    const edit = () => query('[data-view-edit]');
    const keydown = (element, key, attributes = {}) => element.dispatchEvent(
        new window.KeyboardEvent('keydown', {key, bubbles: true, cancelable: true, ...attributes})
    );

    assert.equal(edit().textContent, 'Edit name');
    assert.equal(edit().getAttribute('aria-label'), 'Edit name: Black');
    edit().click();
    let input = query('.kk-views__editor input');
    assert.equal(input.getAttribute('aria-label'), 'Saved view name');
    assert.equal(input.maxLength, 180);
    assert.equal(window.document.activeElement, input);
    assert.equal(input.selectionEnd, 'Black'.length);
    input.value = '    ';
    keydown(input, 'Enter');
    assert.equal(input.getAttribute('aria-invalid'), 'true');
    assert.equal(query('#kk-view-name-error').hidden, false);
    assert.equal(window.document.activeElement, input);
    input.value = 'x'.repeat(181);
    keydown(input, 'Enter');
    assert.equal(input.getAttribute('aria-invalid'), 'true');
    assert.equal(JSON.parse(window.localStorage.getItem(storageKey))[0].title, 'Black');
    keydown(input, 'Escape');
    assert.equal(window.document.activeElement, edit());
    assert.deepEqual(saved(), [black]);

    edit().click();
    input = query('.kk-views__editor input');
    const name = 'Été 東京 <img src=x onerror=alert(1)> & $&';
    input.value = '  Été  東京 <img src=x onerror=alert(1)> & $&  ';
    keydown(input, 'Enter', {isComposing: true});
    assert.equal(window.document.activeElement, input);
    keydown(input, 'Enter');
    assert.equal(window.document.activeElement, edit());
    assert.equal(query('.kk-views__status').textContent, 'Saved view renamed');
    assert.equal(edit().getAttribute('aria-label'), 'Edit name: ' + name);
    assert.equal(query('[data-view-remove]').getAttribute('aria-label'), 'Remove ' + name);
    assert.equal(view('list').querySelector('a').textContent, name);
    assert.equal(view('list').querySelector('img'), null);
    assert.equal(view('title').textContent, 'Black');
    assert.deepEqual(saved(), [black]);
    const serialized = window.localStorage.getItem(storageKey);
    assert.deepEqual(JSON.parse(serialized), [{url: black, title: name}]);
    const reopened = environment(options, (win) => win.localStorage.setItem(storageKey, serialized));
    t.after(() => reopened.window.close());
    assert.equal(reopened.view('list').querySelector('a').textContent, name);

    const copied = [];
    Object.defineProperty(window.navigator, 'clipboard', {value: {writeText: async (url) => copied.push(url)}});
    view('copy').click();
    await settle();
    assert.deepEqual(copied, [black]);
});

test('preserves local edits across storage updates and keeps changes made in other tabs', (t) => {
    const blue = base + '/f/color~blue.html';
    const green = base + '/f/color~green.html';
    const original = {url: black, title: 'Black'};
    const second = {url: blue, title: 'Blue'};
    const third = {url: green, title: 'Green'};
    const {window, query, view} = environment({href: black, selection: {color: ['Black']}}, (win) => {
        win.localStorage.setItem(storageKey, JSON.stringify([original]));
    });
    t.after(() => window.close());
    query('details').open = true;
    const updateStorage = (entries, notify = true) => {
        const newValue = JSON.stringify(entries);
        window.localStorage.setItem(storageKey, newValue);
        if (notify) window.dispatchEvent(new window.StorageEvent('storage', {
            key: storageKey, newValue, storageArea: window.localStorage
        }));
    };
    const button = (label) => [...query('.kk-views__editor').querySelectorAll('button')]
        .find((element) => element.textContent === label);
    query('[data-view-edit]').click();
    const input = query('.kk-views__editor input');
    input.value = 'My filters';
    updateStorage([second, original]);
    assert.equal(window.document.activeElement, input);
    assert.equal(input.value, 'My filters');
    updateStorage([third, second, original], false);
    button('Save').click();
    assert.deepEqual(JSON.parse(window.localStorage.getItem(storageKey)), [
        third, second, {url: black, title: 'My filters'}
    ]);
    assert.equal(window.document.activeElement.getAttribute('aria-label'), 'Edit name: My filters');
    window.document.activeElement.click();
    query('.kk-views__editor input').value = 'Discard me';
    button('Cancel').click();
    assert.equal(window.document.activeElement.getAttribute('aria-label'), 'Edit name: My filters');
    window.document.activeElement.click();
    updateStorage([third, second]);
    assert.equal(query('.kk-views__editor'), null);
    assert.equal(window.document.activeElement, query('summary'));
    assert.equal(view('count').textContent, '2');
    const blueEdit = () => query('[aria-label="Edit name: Blue"]');
    blueEdit().focus();
    updateStorage([second, third]);
    assert.equal(window.document.activeElement, blueEdit());
});

test('announces removal of the final saved view and returns focus to the empty listing', (t) => {
    const {window, query, view} = environment({}, win => {
        win.localStorage.setItem(storageKey, JSON.stringify([{url: black, title: 'Black'}]));
    });
    t.after(() => window.close());
    query('details').open = true;
    const remove = view('remove');
    remove.focus();
    remove.click();
    assert.equal(query('[data-kk-views]').hidden, true);
    const status = query('.kk-views__status');
    assert.equal(status.textContent, 'Saved view removed');
    assert.equal(status.closest('[hidden]'), null);
    assert.equal(window.document.activeElement, query('.column.main'));
});

test('reports write failures and preserves readable links when storage becomes unavailable', (t) => {
    const original = [{url: black, title: 'Black'}];
    const {window, query, view, saved} = environment({href: black, selection: {color: ['Black']}}, (win) => {
        win.localStorage.setItem(storageKey, JSON.stringify(original));
        win.Storage.prototype.setItem = () => { throw new Error('Storage write denied'); };
    });
    t.after(() => window.close());
    query('details').open = true;
    query('[data-view-edit]').click();
    query('.kk-views__editor input').value = 'My filters';
    query('.kk-views__editor button').click();
    assert.deepEqual(JSON.parse(window.localStorage.getItem(storageKey)), original);
    assert.deepEqual(saved(), [black]);
    assert.equal(view('list').querySelector('a').textContent, 'Black');
    assert.equal(query('[data-view-edit]'), null);
    assert.equal(query('[data-view-remove]'), null);
    assert.equal(view('save').hidden, true);
    assert.equal(view('copy').hidden, false);
    assert.equal(window.document.activeElement, query('summary'));
    assert.equal(query('[role=status]').textContent, 'Saved view changes could not be saved on this device.');
});

test('uses only the applied listing through a real AJAX draft and resets Undo on history updates', async (t) => {
    const requests = [];
    const {window, query, view, saved} = environment({
        href: black, target: base, selection: {color: ['Black']}, mode: 'apply'
    }, win => {
        win.fetch = async (href) => {
            const destination = new URL(href);
            assert.deepEqual(destination.searchParams.getAll('kk_format'), ['listing']);
            destination.searchParams.delete('kk_format');
            requests.push(destination.href);
            const next = destination.href === black
                ? {href: black, target: base, selection: {color: ['Black']}}
                : {href: base};
            return new Response(page({...next, mode: 'apply'}), {headers: {'Content-Type': 'text/html'}});
        };
    });
    t.after(() => window.close());
    await settle();
    query('[data-kk-link]').click();
    await settle();
    assert.deepEqual(requests, [base]);
    assert.equal(window.location.href, black);
    assert.equal(view('title').textContent, 'Black');
    assert.equal(view('undo').hidden, true);
    view('save').click();
    assert.deepEqual(saved(), [black]);

    const applyButton = query('.kk-navigation__commit');
    assert.equal(applyButton.textContent, 'Update products');
    assert.equal(query('.kk-navigation__discard').textContent, 'Discard changes');
    assert.equal(applyButton.disabled, false);
    applyButton.click();
    await settle();
    assert.deepEqual(requests, [base, base]);
    assert.equal(window.location.href, base);
    assert.equal(view('save').hidden, true);
    assert.equal(view('undo').href, black);
    assert.deepEqual(saved(), [black]);

    window.history.replaceState(null, '', black);
    window.dispatchEvent(new window.PopStateEvent('popstate'));
    await settle();
    assert.deepEqual(requests, [base, base, black]);
    assert.equal(view('undo').hidden, true);
    assert.equal(view('undo').hasAttribute('href'), false);
});

test('clipboard success and manual fallback use the same public search link', async (t) => {
    const search = origin + '/catalogsearch/result/';
    const {window, query, view} = environment({
        href: search + '?p=2&SID=private&color=7&q=running+shoes&form_key=private&email=a%40b.test' +
            '&utm_source=campaign&secret=value&price=1-2%7C3-4&kk_stock=in#products',
        scope: '1|catalogsearch_result_index|2',
        selection: {
            color: ['Black'], form_key: ['Private'], email: ['Private'],
            price: ['1–2 or 3–4'], kk_stock: ['In stock']
        },
        friendly: '',
        listingPath: '/catalogsearch/result/'
    });
    t.after(() => window.close());

    const copied = [];
    Object.defineProperty(window.navigator, 'clipboard', {configurable: true, value: {
        writeText: async (text) => copied.push(text)
    }});
    const link = search + '?color=7&kk_stock=in&price=1-2%7C3-4&q=running+shoes';
    view('copy').click();
    await settle();
    assert.deepEqual(copied, [link]);
    assert.equal(query('[role=status]').textContent, 'Link copied');
    assert.equal(view('title').textContent, 'running shoes — Black · 1–2 or 3–4 · In stock');
    view('save').click();
    assert.equal(view('list').querySelector('a').href, link);

    Object.defineProperty(window.navigator, 'clipboard', {value: {
        writeText: async () => { throw new Error('Clipboard denied'); }
    }});
    view('copy').click();
    await settle();
    const manual = view('link');
    assert.equal(manual.hidden, false);
    assert.equal(manual.value, link);
    assert.equal(window.document.activeElement, manual);
    assert.equal(manual.selectionStart, 0);
    assert.equal(manual.selectionEnd, link.length);
    const escape = new window.KeyboardEvent('keydown', {key: 'Escape', bubbles: true, cancelable: true});
    manual.dispatchEvent(escape);
    assert.equal(escape.defaultPrevented, true);
    assert.equal(manual.hidden, true);
    assert.equal(window.document.activeElement, view('copy'));
});

test('loads only valid saved entries for this storefront and listing', (t) => {
    const {window, saved, view} = environment({href: black, selection: {color: ['Black']}}, (win) => {
        const entry = (url, title = 'Black') => ({url, title});
        win.localStorage.setItem(storageKey, JSON.stringify([
            null,
            entry('https://[invalid'),
            entry('https://elsewhere.example/shoes.html/f/color~black.html'),
            entry('javascript:void(0)'),
            entry(origin + '/shirts.html/f/color~black.html'),
            entry(origin + '/shoes.html/f/color~black.html?form_key=private'),
            entry(black + '?utm_source=123'),
            entry(black + '?p=2'),
            entry(black + '?product_list_limit=24'),
            entry(black + '?q=private'),
            entry(black + '?color=private'),
            entry(origin + '/shoes.html/f/color~black.html#fragment'),
            entry(origin + '/shoes.html/f/color~black%2Fblue.html'),
            entry(base + '/f/'),
            entry(base + '/f/color~black//blue'),
            entry('https://user:secret@store.example/shoes.html/f/color~black.html'),
            entry(black, '<img src=x onerror=alert(1)>'),
            entry(black, 'Duplicate'),
            {url: black}
        ]));
        win.localStorage.setItem('kk:views:1:2|catalog_category_view|3:/shoes.html',
            JSON.stringify([entry(base + '/f/color~blue.html')]));
        win.localStorage.setItem('kk:views:1:' + context + ':/shirts.html',
            JSON.stringify([entry(base + '/f/color~red.html')]));
    });
    t.after(() => window.close());
    assert.deepEqual(saved(), [black]);
    assert.equal(view('list').querySelector('a').textContent, '<img src=x onerror=alert(1)>');
    assert.equal(view('list').querySelector('img'), null);
});

test('retains one listing scope when a category path already contains the friendly route key', (t) => {
    const listingPath = '/men/f/shoes.html';
    const catalogue = origin + listingPath;
    const filtered = catalogue + '/f/color~black.html';
    const key = 'kk:views:1:' + context + ':' + listingPath;
    const options = {href: catalogue, target: filtered, listingPath};
    const {window, apply, saved, view} = environment(options);
    t.after(() => window.close());

    apply(filtered, {color: ['Black']});
    view('save').click();
    assert.deepEqual(saved(), [filtered]);
    const json = window.localStorage.getItem(key);
    assert.ok(json);

    apply(catalogue, []);
    assert.deepEqual(saved(), [filtered]);
    const reopened = environment(options, (win) => win.localStorage.setItem(key, json));
    t.after(() => reopened.window.close());
    assert.deepEqual(reopened.saved(), [filtered]);
    assert.equal(reopened.view('save').hidden, true);
});

test('storage denial preserves link sharing without offering unavailable save controls', async (t) => {
    const {window, view, saved} = environment({href: black, selection: {color: ['Black']}}, (win) => {
        Object.defineProperty(win, 'localStorage', {get() { throw new Error('Storage denied'); }});
    });
    t.after(() => window.close());
    assert.equal(view('save').hidden, true);
    assert.equal(view('copy').hidden, false);
    assert.deepEqual(saved(), []);
    view('copy').click();
    await settle();
    assert.equal(view('link').hidden, false);
    assert.equal(view('link').value, black);
});
