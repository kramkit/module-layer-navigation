const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {spawnSync} = require('node:child_process');
const test = require('node:test');
const {targetIndex, onlyOne, initiallyOpen} = require('../../view/frontend/web/js/presentation.js');

const categoriesTemplate = path.resolve(__dirname, '../../view/frontend/templates/presentation/categories.phtml');
const filtersTemplate = path.resolve(__dirname, '../../view/frontend/templates/presentation/filters.phtml');

test('carousel moves by viewport, stops at the ends and wraps with looping enabled', () => {
    assert.equal(targetIndex(0, 1, 4, 10, false), 4);
    assert.equal(targetIndex(4, 1, 4, 10, false), 6);
    assert.equal(targetIndex(6, 1, 4, 10, false), 6);
    assert.equal(targetIndex(0, -1, 4, 10, false), 0);
    assert.equal(targetIndex(6, 1, 4, 10, true), 0);
    assert.equal(targetIndex(0, -1, 4, 10, true), 6);
    assert.equal(targetIndex(0, 1, 4, 3, true), 0);
});

test('accordion setting closes sibling groups while preserving independent panels', () => {
    const previousDocument = global.document;
    let accordion = false;
    global.document = {querySelector: () => accordion};
    try {
        const current = {open: true, matches: () => true};
        const sibling = {open: true, matches: () => true};
        const ordinary = {open: true, matches: () => false};
        const otherPanel = {open: true, matches: () => true};
        current.parentElement = {children: [current, sibling, ordinary]};
        onlyOne({target: current});
        assert.equal(sibling.open, true);
        accordion = true;
        onlyOne({target: current});
        assert.equal(current.open, true);
        assert.equal(sibling.open, false);
        assert.equal(ordinary.open, true);
        assert.equal(otherPanel.open, true);
    } finally {
        global.document = previousDocument;
    }
});

test('special filters open initially as configured without locking the group', {skip: spawnSync('php', ['-v']).status !== 0}, () => {
    assert.equal(initiallyOpen('auto', true), false);
    assert.equal(initiallyOpen('desktop', false), false);
    assert.equal(initiallyOpen('desktop', true), true);
    assert.equal(initiallyOpen('always', false), true);
    const template = fs.readFileSync(filtersTemplate, 'utf8');
    const php = '<?php function __($label, $parameter = "") { return str_replace("%1", $parameter, $label); }' +
        '$escaper = new class {' +
        'public function escapeHtml($text) { return htmlspecialchars($text, ENT_QUOTES, "UTF-8"); }' +
        'public function escapeHtmlAttr($text) { return $this->escapeHtml($text); }' +
        '};' +
        '$block = new class {' +
        'public function placement() { return "both"; }' +
        'public function active() { return []; }' +
        'public function sticky() { return false; }' +
        'public function accordion() { return false; }' +
        'public function groups() { return [' +
        '["code"=>"kk_stock","label"=>"Stock <US>","helpText"=>"<script>","expansion"=>"always","options"=>[]],' +
        '["code"=>"kk_new","label"=>"New","expansion"=>"desktop","options"=>[]]' +
        ']; }}; ?>' + template;
    const result = spawnSync('php', {input: php, encoding: 'utf8'});
    assert.equal(result.status, 0, result.stderr);
    assert.match(result.stdout, /data-kk-special-expansion="always"\s+open>/);
    assert.match(result.stdout, /data-kk-special-expansion="desktop"\s*>/);
    assert.match(result.stdout, /<summary>Stock &lt;US&gt;<\/summary>/);
    assert.match(result.stdout, /<summary aria-label="About the Stock &lt;US&gt; filter">/);
    assert.match(result.stdout, /<p>&lt;script&gt;<\/p>/);
});

test('category paths stay navigable with escaped names, image fallback and no controls for a small list', {skip: spawnSync('php', ['-v']).status !== 0}, () => {
    const template = fs.readFileSync(categoriesTemplate, 'utf8');
    const php = `<?php
    function __($label, $parameter = '') { return str_replace('%1', $parameter, $label); }
    $escaper = new class {
        public function escapeHtml($text) { return htmlspecialchars($text, ENT_QUOTES | ENT_HTML5, 'UTF-8'); }
        public function escapeHtmlAttr($text) { return $this->escapeHtml($text); }
        public function escapeUrl($text) { return $this->escapeHtml($text); }
    };
    $block = new class {
        public function sections() {
            $leaf = ['id' => 4, 'label' => 'Leaf <script>', 'href' => '/leaf.html', 'image' => '', 'children' => []];
            $root = ['id' => 3, 'label' => 'Root & Parent', 'href' => '/root.html', 'image' => '/image.jpg', 'children' => [$leaf]];
            return ['tree' => [$root], 'links' => [$leaf], 'current' => 3, 'path' => [1, 2, 3], 'view' => 'images'];
        }
        public function settings() { return $this; }
        public function imageSize() { return 100; }
        public function pageSize() { return 4; }
        public function flag($path) { return true; }
        public function showCategoryLabels() { return false; }
        public function categoryDisplay() { return 'fold'; }
    };
    ?>${template}`;
    const result = spawnSync('php', {input: php, encoding: 'utf8'});
    assert.equal(result.status, 0, result.stderr);
    assert.match(result.stdout, /aria-current="page"/);
    assert.match(result.stdout, /class="kk-category-tree__branch"\s+data-kk-current-branch open/);
    assert.match(result.stdout, /Root &amp; Parent/);
    assert.match(result.stdout, /<span>Leaf &lt;script&gt;<\/span>/);
    assert.doesNotMatch(result.stdout, /data-kk-category-carousel/);
});

test('multiple categories reuse the scoped listing query and count zero results accurately', {skip: spawnSync('php', ['-v']).status !== 0}, () => {
    const source = path.resolve(__dirname, '../../Model/Presentation/CategoryScope.php');
    const php = `
        require $argv[1];
        use KramKit\\LayerNavigation\\Model\\Presentation\\CategoryScope;
        $picked = CategoryScope::selected('14,99,12,14,bad', [12, 14, 16]);
        $scope = new CategoryScope($picked, [12, 14, 16], false);
        $root = ['bool' => ['filter' => [['term' => ['category_ids' => 3]], ['term' => ['visibility' => 4]]]]];
        $body = $scope->build(['query' => $root], true);
        $scope->receive(['aggregations' => [CategoryScope::BUCKET => ['listing' => ['counts' => ['buckets' => [
            ['key' => 12, 'doc_count' => 4], ['key' => 14, 'doc_count' => 2], ['key' => 99, 'doc_count' => 80]
        ]]]]]]);
        echo json_encode([$picked, $scope->toggle(14), $body, $scope->counts,
            CategoryScope::selected(str_repeat('12,', 21), [12, 14])]);`;
    const result = spawnSync('php', ['-r', php, source], {encoding: 'utf8'});
    assert.equal(result.status, 0, result.stderr);
    const [selected, toggled, body, counts, excessive] = JSON.parse(result.stdout);
    assert.deepEqual(selected, [12, 14]);
    assert.deepEqual(toggled, [12]);
    assert.deepEqual(body.query.bool.filter, [{terms: {category_ids: [12, 14]}}]);
    const availability = body.aggregations.kk_category_tree_availability.aggs.listing;
    assert.deepEqual(availability.filter, body.query.bool.must[0]);
    assert.deepEqual(availability.aggs.counts.terms.include, [12, 14, 16]);
    assert.deepEqual(counts, {12: 4, 14: 2, 16: 0});
    assert.deepEqual(excessive, []);
});
