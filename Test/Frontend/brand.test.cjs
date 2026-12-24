const assert = require('node:assert/strict');
const path = require('node:path');
const {spawnSync} = require('node:child_process');
const test = require('node:test');
const {matches, localUrl, menuActivation, popup} = require('../../view/frontend/web/js/brand.js');

const moduleRoot = path.resolve(__dirname, '../..');
const phpAvailable = spawnSync('php', ['-v']).status === 0;

test('brand search matches accented names and combines with the selected letter', () => {
    assert.equal(matches('Élan Outdoor', 'É', 'elan', 'É'), true);
    assert.equal(matches('Élan Outdoor', 'É', 'outdoor', 'A'), false);
    assert.equal(matches('Café Works', 'C', ' café ', ''), true);
    assert.equal(matches('99 Trails', '#', '99', '#'), true);
    assert.equal(matches('99 Trails', '#', 'trail', ''), true);
});

test('scoped brand metadata accepts option records and rejects unsafe paths and shapes', {skip: !phpAvailable}, () => {
    const code = `
        require $argv[1];
        use KramKit\\LayerNavigation\\Model\\Brand\\Metadata;
        $valid = Metadata::decode('{"4":{"alias":"amber-trail","image":"brands/amber.webp","description":"Trail labels","position":2,"cms_block":"amber-story"}}');
        $inputs = ['[]', '{"0":{}}', '{"4":{"alias":"../../evil"}}', '{"4":{"image":"https://evil.invalid/logo.png"}}',
            '{"4":{"image":"brands/../logo.png"}}', '{"4":{"image":"brands/logo.svg"}}', '{"4":{"position":-1}}', '{"4":{"cms_block":"<script>"}}'];
        $rejected = 0;
        foreach ($inputs as $input) {
            try { Metadata::decode($input); } catch (InvalidArgumentException) { $rejected++; }
        }
        echo json_encode([$valid, $rejected]);`;
    const parsed = spawnSync('php', ['-r', code, path.join(moduleRoot, 'Model/Brand/Metadata.php')], {encoding: 'utf8'});
    assert.equal(parsed.status, 0, parsed.stderr);
    assert.deepEqual(JSON.parse(parsed.stdout), [{4: {alias: 'amber-trail', image: 'brands/amber.webp', description: 'Trail labels', position: 2, cms_block: 'amber-story'}}, 8]);
});

test('directory output exposes both listing and slider without duplicate DOM IDs', {skip: !phpAvailable}, () => {
    const template = path.join(moduleRoot, 'view/frontend/templates/brand/directory.phtml');
    const php = `
    function __($label) { return $label; }
    $escaper = new class {
        public function escapeHtml($text) { return htmlspecialchars($text, ENT_QUOTES | ENT_HTML5, 'UTF-8'); }
        public function escapeHtmlAttr($text) { return $this->escapeHtml($text); }
        public function escapeUrl($text) { return $this->escapeHtml($text); }
    };
    $block = new class {
        public bool $slider = false;
        public function enabled() { return true; }
        public function slider() { return $this->slider; }
        public function popup() { return false; }
        public function display() {
            return \\KramKit\\LayerNavigation\\Model\\Brand\\Display::options([
                'columns' => 3, 'loop' => '1', 'autoplay_seconds' => 4,
            ], $this->slider);
        }
        public function tooltip($brand) { return [['text' => 'About ' . $brand['label']]]; }
        public function brands() { return [
            ['label' => 'Élan <Trail>', 'small_alt' => 'Élan', 'small_image' => '/logo.webp', 'count' => 4, 'url' => '/brands/elan-4'],
            ['label' => 'Bramble', 'small_alt' => '', 'small_image' => '', 'count' => 2, 'url' => '/brands/bramble-7'],
        ]; }
    };
    require $argv[2];
    require $argv[1];
    $block->slider = true;
    require $argv[1];`;
    const rendered = spawnSync('php', ['-r', php, template, path.join(moduleRoot, 'Model/Brand/Display.php')], {encoding: 'utf8'});
    assert.equal(rendered.status, 0, rendered.stderr);
    assert.match(rendered.stdout, /data-kk-brand-mode="list"/);
    assert.match(rendered.stdout, /data-kk-brand-mode="slider"/);
    assert.match(rendered.stdout, /<label><span>First letter<\/span>\s*<select data-kk-brand-initial>/);
    assert.match(rendered.stdout, /<option value="É"\s*>É<\/option>/);
    assert.doesNotMatch(rendered.stdout, /data-kk-brand-letter/);
    assert.match(rendered.stdout, /data-kk-brand-columns="3"/);
    assert.match(rendered.stdout, /data-kk-brand-loop="1"/);
    assert.match(rendered.stdout, /data-kk-brand-autoplay-toggle/);
    assert.match(rendered.stdout, /href="\/brands\/elan-4"/);
    assert.match(rendered.stdout, /Élan &lt;Trail&gt;/);
    assert.match(rendered.stdout, /data-kk-brand-initial|data-kk-initial="É"/);
    assert.doesNotMatch(rendered.stdout, /\sid="[^"]+"/);
});

test('brand menu popup preserves native navigation for modified clicks and foreign URLs', () => {
    const directory = new URL('https://shop.example/uk/brands');
    const link = (href) => ({href, hasAttribute: () => false, target: ''});
    assert.equal(menuActivation(link('https://shop.example/uk/brands/'), {button: 0}, directory), true);
    assert.equal(menuActivation(link(directory.href), {button: 0, ctrlKey: true}, directory), false);
    assert.equal(menuActivation(link('https://shop.example/brands'), {button: 0}, directory), false);
    assert.equal(menuActivation(link('https://example.net/uk/brands'), {button: 0}, directory), false);
    assert.equal(localUrl('javascript:alert(1)', directory.href), null);
});

test('native dialog close aborts loading and restores focus to the original menu link', () => {
    const old = {window: global.window, document: global.document};
    let restored = false;
    let prevented = false;
    let signal;
    const listeners = {};
    const url = 'https://shop.example/uk/brands';
    const anchor = {
        href: url, target: '', isConnected: true,
        hasAttribute: () => false, closest: () => true, setAttribute() {},
        focus(options) { restored = options.preventScroll; }
    };
    const dialogListeners = {};
    const dialog = {
        dataset: {kkBrandPopup: url}, open: false,
        showModal() { this.open = true; },
        querySelector: () => ({addEventListener() {}}),
        addEventListener(event, listener) { dialogListeners[event] = listener; }
    };
    global.document = {
        querySelectorAll: () => [anchor],
        addEventListener(event, listener) { listeners[event] = listener; }
    };
    global.window = {
        location: {href: 'https://shop.example/uk/'}, DOMParser: class {}, AbortController,
        fetch(href, options) {
            assert.equal(new URL(href).searchParams.get('kk_brand_popup'), '1');
            assert.equal(new URL(href).origin, new URL(url).origin);
            signal = options.signal;
            return new Promise(() => {});
        }
    };
    try {
        popup(dialog);
        listeners.click({button: 0, target: {closest: () => anchor}, preventDefault() { prevented = true; }});
        assert.equal(prevented, true);
        assert.equal(dialog.open, true);
        assert.equal(signal.aborted, false);
        dialog.open = false;
        dialogListeners.close();
        assert.equal(signal.aborted, true);
        assert.equal(restored, true);
        const key = {
            type: 'keydown', target: {closest: () => anchor},
            preventDefault() { prevented = true; },
            stopPropagation() { this.stopped = true; }
        };
        prevented = false;
        for (const input of [{key: 'Tab'}, {key: 'Enter', ctrlKey: true}, {key: ' ', repeat: true}]) {
            listeners.keydown({...key, ...input});
            assert.equal(dialog.open, false);
            assert.equal(prevented, false);
        }
        for (const value of ['Enter', ' ']) {
            const event = {...key, key: value};
            listeners.keydown(event);
            assert.equal(dialog.open, true);
            assert.equal(event.stopped, true);
            assert.equal(prevented, true);
            dialog.open = false;
            dialogListeners.close();
            prevented = false;
        }
        dialog.showModal = () => { throw new Error('unavailable'); };
        const fallback = {...key, key: 'Enter'};
        listeners.keydown(fallback);
        assert.equal(prevented, false);
        assert.equal(fallback.stopped, undefined);
    } finally {
        global.window = old.window;
        global.document = old.document;
    }
});

test('manual ranking preserves indexed scope and stable native sort, with literal template tokens', {skip: !phpAvailable}, () => {
    const php = `
        require $argv[1];
        require $argv[2];
        require $argv[3];
        use KramKit\\LayerNavigation\\Model\\Brand\\ManualOrder;
        use KramKit\\LayerNavigation\\Model\\Brand\\Metadata;
        use KramKit\\LayerNavigation\\Model\\Brand\\Text;
        $brand = Metadata::decode('{"14":{"product_positions":[100,2,100],"empty_stores":[2]}}');
        $scope = ['bool' => ['filter' => [['term' => ['store_id' => 2]], ['term' => ['brand' => 14]]]]];
        $query = (new ManualOrder($brand[14]['product_positions']))->apply([
            'query' => $scope, 'sort' => [['category_position' => ['order' => 'asc']], ['entity_id' => ['order' => 'asc']]]
        ]);
        $label = Text::render('More from {brand} ({count})', ['label' => 'Team {count} <b>', 'count' => 2]);
        echo json_encode([$query, $brand, $label, Text::valid('{secret}')]);`;
    const loaded = ['ManualOrder', 'Metadata', 'Text'].map((name) => path.join(moduleRoot, `Model/Brand/${name}.php`));
    const parsed = spawnSync('php', ['-r', php, ...loaded], {encoding: 'utf8'});
    assert.equal(parsed.status, 0, parsed.stderr);
    const [query, brands, label, invalid] = JSON.parse(parsed.stdout);
    assert.deepEqual(brands, {14: {product_positions: [100, 2], empty_stores: [2]}});
    const score = query.query.function_score;
    assert.deepEqual(score.query.bool.filter, [{term: {store_id: 2}}, {term: {brand: 14}}]);
    assert.deepEqual(score.functions.map((item) => item.weight), [3, 2, 1]);
    assert.deepEqual(score.functions[0].filter.ids.values, ['100']);
    assert.deepEqual(query.sort, [{_score: {order: 'desc'}}, {category_position: {order: 'asc'}}, {entity_id: {order: 'asc'}}]);
    assert.equal(label, 'More from Team {count} <b> (2)');
    assert.equal(invalid, false);
});
