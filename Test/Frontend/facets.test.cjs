const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const test = require('node:test');
const vm = require('node:vm');
const {spawnSync} = require('node:child_process');

const source = fs.readFileSync(path.join(__dirname, '../../view/frontend/web/js/facets.js'), 'utf8');

// Small DOM fixture exercises enhancement behavior without a browser or Magento.
function fixture({threshold = 3, limit = 1, featuredOnly = false} = {}) {
    const listeners = {};
    let notify;
    let observerCount = 0;
    const makeNode = (selector, facet) => {
        const node = {
        nodeType: 1, dataset: {}, hidden: false, value: '', attributes: {},
        matches: (query) => query === selector,
        closest: (query) => query === '.kk-facet' ? facet :
            query.split(', ').includes(selector) ? node : null,
        querySelectorAll: () => [],
        setAttribute(name, value) { this.attributes[name] = value; },
        hasAttribute(name) { return selector === '[' + name + ']'; },
        focus() { this.focused = true; }
        };
        return node;
    };
    // Nodes override closest for event targeting, avoiding an actual DOM dependency.
    function facet() {
        const root = makeNode('.kk-facet', null);
        root.closest = (selector) => selector === '.kk-facet' ? root : null;
        root.hasAttribute = (name) => featuredOnly && name === 'data-kk-featured-only';
        root.dataset = {kkSearchThreshold: String(threshold), kkLimit: String(limit)};
        root.nodes = {};
        ['search', 'clear', 'empty', 'more', 'only', 'search-box'].forEach((name) => {
            const selector = '[data-kk-' + (['search', 'clear'].includes(name) ? 'facet-' : '') + name + ']';
            const node = makeNode(selector, root);
            node.closest = (query) => query === '.kk-facet' ? root :
                query.split(', ').includes(selector) ? node : null;
            root.nodes[name] = node;
        });
        root.nodes.empty.dataset = {
            kkNoMatches: 'No matching options.',
            kkSuggestions: 'Similar options are marked as suggestions.'
        };
        root.nodes.more.dataset = {kkMoreLabel: 'More', kkLessLabel: 'Less'};
        root.options = ['Red', 'Green', 'Blue', 'Selected'].map((label, index) => {
            const node = makeNode('[data-kk-option]', root);
            node.dataset = {
                kkLabel: label, kkSelected: index === 3 ? '1' : '0', kkFeatured: featuredOnly && index === 0 ? '1' : '0'
            };
            return node;
        });
        root.querySelector = (selector) => root.nodes[selector.slice(9, -1).replace(/^facet-/, '')] || null;
        root.querySelectorAll = (selector) => selector === '[data-kk-option]' ? root.options : [];
        return root;
    }
    const root = facet();
    const document = {
        readyState: 'complete', documentElement: {}, nodeType: 9,
        querySelectorAll: () => [root],
        addEventListener(name, handler) { (listeners[name] ||= []).push(handler); }
    };
    const context = vm.createContext({document, window: {}, MutationObserver: class {
        constructor(callback) { notify = callback; observerCount++; }
        observe() {}
    }});
    vm.runInContext(source, context);
    return {
        root, facet,
        dispatch(name, target, detail = {}) { (listeners[name] || []).forEach((handler) => handler({target, ...detail})); },
        mutate(node) { notify([{addedNodes: [node], removedNodes: []}]); },
        remove(target, nodes) { notify([{target, addedNodes: [], removedNodes: nodes}]); },
        reload() { vm.runInContext(source, context); },
        observerCount: () => observerCount,
        listenerCount: (name) => listeners[name].length
    };
}

test('limits ordinary options while retaining selected options; supports expand and collapse', () => {
    const page = fixture();
    const {root} = page;
    assert.deepEqual(root.options.map((option) => option.hidden), [false, true, true, false]);
    assert.equal(root.nodes.more.hidden, false);
    page.dispatch('click', root.nodes.more);
    assert.equal(root.options.every((option) => !option.hidden), true);
    assert.equal(root.nodes.more.textContent, 'Less');
    assert.equal(root.nodes.more.attributes['aria-expanded'], 'true');
    page.dispatch('click', root.nodes.more);
    assert.equal(root.options[1].hidden, true);
});

test('search ignores case, bypasses limit, keeps selected visible, reports no match and clears', () => {
    const page = fixture();
    const {root} = page;
    root.nodes.search.value = '  BLUe ';
    page.dispatch('input', root.nodes.search);
    assert.deepEqual(root.options.map((option) => option.hidden), [true, true, false, false]);
    assert.equal(root.nodes.more.hidden, true);
    root.nodes.search.value = 'unavailable';
    page.dispatch('input', root.nodes.search);
    assert.equal(root.nodes.empty.textContent, 'No matching options.');
    assert.equal(root.options[3].hidden, false);
    page.dispatch('click', root.nodes.clear);
    assert.equal(root.nodes.search.value, '');
    assert.equal(root.nodes.search.focused, true);
    assert.equal(root.nodes.empty.textContent, '');
    assert.equal(root.nodes.clear.hidden, true);
});

test('zero settings disable search and truncation; threshold is inclusive', () => {
    const disabled = fixture({threshold: 0, limit: 0}).root;
    assert.equal(disabled.nodes['search-box'].hidden, true);
    assert.equal(disabled.nodes.more.hidden, true);
    assert.equal(disabled.options.every((option) => !option.hidden), true);
    assert.equal(fixture({threshold: 4}).root.nodes['search-box'].hidden, false);
    assert.equal(fixture({threshold: 5}).root.nodes['search-box'].hidden, true);
});

test('featured-only initial view keeps selected options and supports search and expansion', () => {
    const page = fixture({limit: 0, featuredOnly: true});
    const {root} = page;
    assert.deepEqual(root.options.map(({hidden}) => hidden), [false, true, true, false]);
    assert.equal(root.nodes.more.hidden, false);
    root.nodes.search.value = 'blue';
    page.dispatch('input', root.nodes.search);
    assert.deepEqual(root.options.map(({hidden}) => hidden), [true, true, false, false]);
    page.dispatch('click', root.nodes.clear);
    page.dispatch('click', root.nodes.more);
    assert.equal(root.options.every(({hidden}) => !hidden), true);
});

test('initializes replaced roots and replaced list contents without duplicate handlers', () => {
    const page = fixture();
    const replacement = page.facet();
    page.mutate(replacement);
    assert.equal(replacement.options[1].hidden, true);
    page.dispatch('click', replacement.nodes.more);
    assert.equal(replacement.options[1].hidden, false);
    const fresh = page.facet();
    replacement.nodes = fresh.nodes;
    replacement.options = fresh.options;
    // Inserted children belong to the existing facet after innerHTML replacement.
    replacement.nodes.search.closest = () => replacement;
    page.mutate(replacement.nodes.search);
    assert.equal(replacement.options[1].hidden, true);
    page.reload();
    assert.equal(page.observerCount(), 1);
    assert.equal(page.listenerCount('click'), 1);
    assert.equal(page.listenerCount('input'), 1);
});

test('removal-only mutations recalculate visible options, search threshold and show more', () => {
    const page = fixture();
    const {root} = page;
    const removed = root.options.splice(0, 1);
    // No newly inserted nodes: the formerly second option must now become visible.
    page.remove(root, removed);
    assert.equal(root.options[0].hidden, false);
    assert.equal(root.options[1].hidden, true);
    assert.equal(root.nodes['search-box'].hidden, false);
    const nextRemoved = root.options.splice(1, 1);
    page.remove(root, nextRemoved);
    assert.equal(root.options[0].hidden, false);
    assert.equal(root.options[1].hidden, false);
    assert.equal(root.nodes['search-box'].hidden, true);
    assert.equal(root.nodes.more.hidden, true);
    assert.equal(page.listenerCount('click'), 1);
});

test('removal-only mutations update no-matches feedback for the active query', () => {
    const page = fixture();
    const {root} = page;
    root.nodes.search.value = 'Blue';
    page.dispatch('input', root.nodes.search);
    assert.equal(root.nodes.empty.textContent, '');
    const removed = root.options.splice(2, 1);
    page.remove(root, removed);
    assert.equal(root.nodes.empty.textContent, 'No matching options.');
    assert.equal(root.options[2].hidden, false);
});

test('disabled zero-count choices render color, image and text swatches without links', () => {
    const items = [
        {label: 'Amber', swatch: {type: 'color', value: '#ffbf00'}},
        {label: 'Pattern', swatch: {type: 'image', value: '/pattern.png'}},
        {label: 'Size', swatch: {type: 'text', value: 'A&B'}},
        {label: 'Blue', swatch: {type: 'color', value: '#0000ff'}, url: '/?tone=4', count: 1}
    ].map((item, index) => ({url: '', count: 0, selected: false, value: String(index + 1), ...item}));
    const renderer = `
        function __($message, ...$args) {
            foreach ($args as $index => $value) { $message = str_replace('%' . ($index + 1), (string) $value, $message); }
            return $message;
        }
        $escaper = new class {
            function escapeHtml($value) { return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); }
            function escapeHtmlAttr($value) { return $this->escapeHtml($value); }
            function escapeUrl($value) { return $this->escapeHtml($value); }
        };
        $block = new class(json_decode(stream_get_contents(STDIN), true)) {
            function __construct(private array $facet) {}
            function getData($key) { return $this->facet; }
        };
        require $argv[1];
    `;
    const result = spawnSync('php', ['-r', renderer,
        path.join(__dirname, '../../view/frontend/templates/filter.phtml')], {
        input: JSON.stringify({code: 'tone', label: 'Tone', showCounts: true, items}), encoding: 'utf8'
    });
    assert.ifError(result.error);
    assert.equal(result.status, 0, result.stderr);
    // The global autocomplete widget owns data-kk-search and data-kk-clear.
    assert.doesNotMatch(result.stdout, /data-kk-(?:search|clear)(?=[\s=>])/);
    assert.match(result.stdout, /data-kk-facet-search /);
    assert.match(result.stdout, /data-kk-facet-clear /);
    assert.ok(result.stdout.indexOf('data-kk-only') < result.stdout.indexOf('<ul'));
    assert.ok(result.stdout.indexOf('data-kk-more') > result.stdout.indexOf('</ul>'));
    assert.match(result.stdout, /data-kk-more-label="See %1 more choices"/);
    const rows = result.stdout.match(/<li\b[^>]*data-kk-option[^>]*>[\s\S]*?<\/li>/g);
    assert.equal(rows.length, 4);
    rows.slice(0, 3).forEach((row) => {
        assert.match(row, /aria-disabled="true"/);
        assert.doesNotMatch(row, /<a\b|data-kk-link|\bhref=/);
        assert.match(row, /class="kk-facet__swatch/);
        assert.match(row, /class="kk-facet__count"[^>]*>0<\/span>/);
    });
    assert.match(rows[0], /fill="#ffbf00"/);
    assert.match(rows[1], /<img[^>]*src="\/pattern.png"/);
    assert.match(rows[2], /A&amp;B/);
    assert.match(rows[3], /<a\b[^>]*href="\/\?tone=4"/);
    assert.match(rows[3], /fill="#0000ff"/);
});

test('accent-free search and selected-only view preserve the choice and the hidden count', () => {
    const page = fixture();
    const {root} = page;
    root.options[1].dataset.kkLabel = 'Café';
    root.nodes.more.dataset.kkMoreLabel = 'See %1 more choices';
    root.nodes.search.value = 'cafe';
    page.dispatch('input', root.nodes.search);
    assert.deepEqual(root.options.map(o => o.hidden), [true, false, true, false]);
    page.dispatch('click', root.nodes.clear);
    assert.equal(root.nodes.more.textContent, 'See 2 more choices');
    page.dispatch('click', root.nodes.only);
    assert.equal(root.nodes.only.attributes['aria-pressed'], 'true');
    assert.deepEqual(root.options.map(o => o.hidden), [true, true, true, false]);
    assert.equal(root.nodes.more.hidden, true);
    page.dispatch('click', root.nodes.only);
    assert.equal(root.nodes.only.attributes['aria-pressed'], 'false');
    assert.equal(root.nodes.more.hidden, false);
});

test('a one-edit fallback handles typing mistakes in words and phrases', () => {
    const page = fixture();
    const {root} = page;
    root.options[0].dataset.kkLabel = 'Foncé';
    root.options[1].dataset.kkLabel = 'Ocean Blue';
    root.options[2].dataset.kkLabel = 'Ωρίων';
    for (const [query, index] of [
        ['foncw', 0], ['foncce', 0], ['fnce', 0], ['ofnce', 0],
        ['ocean bule', 1], ['ωρίνω', 2]
    ]) {
        root.nodes.search.value = query;
        page.dispatch('input', root.nodes.search);
        assert.deepEqual(root.options.filter(option => option.dataset.kkSuggested), [root.options[index]], query);
        assert.equal(root.nodes.empty.textContent, 'Similar options are marked as suggestions.', query);
        assert.equal(root.options[index].hidden, false, query);
    }

    for (const query of ['bue', 'boae', 'blu1', 'a'.repeat(200)]) {
        root.nodes.search.value = query;
        page.dispatch('input', root.nodes.search);
        assert.equal(root.options.some(option => option.dataset.kkSuggested), false, query);
        assert.equal(root.nodes.empty.textContent, 'No matching options.', query);
    }
});

test('a direct match anywhere in the facet suppresses all suggestions', () => {
    const page = fixture();
    const {root} = page;
    root.options[1].dataset.kkLabel = 'Green Bule';
    root.nodes.search.value = 'bule';
    page.dispatch('input', root.nodes.search);
    assert.deepEqual(root.options.map(option => option.hidden), [true, false, true, false]);
    assert.equal(root.options.some(option => option.dataset.kkSuggested), false);
    assert.equal(root.nodes.empty.textContent, '');
});

test('direct multilingual matching preserves significant non-Latin marks and normalizes whitespace', () => {
    const page = fixture();
    const {root} = page;
    root.options[0].dataset.kkLabel = 'Crème Brûlée';
    root.options[1].dataset.kkLabel = 'पानी';
    root.options[2].dataset.kkLabel = 'पानीपत';
    for (const [query, expected] of [
        ['CREME\u00a0  brulee', [root.options[0], root.options[3]]],
        ['पानी', [root.options[1], root.options[2], root.options[3]]],
        ['पन', [root.options[3]]]
    ]) {
        root.nodes.search.value = query;
        page.dispatch('input', root.nodes.search);
        assert.deepEqual(root.options.filter(option => !option.hidden), expected, query);
    }
});
