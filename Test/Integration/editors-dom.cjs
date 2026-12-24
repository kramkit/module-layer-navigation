/** Offline admin DOM regression tests. Run with jsdom 26 available to Node. */
const assert = require('node:assert/strict');
const fs = require('node:fs');
const test = require('node:test');
const {JSDOM} = require('jsdom');

const settle = () => new Promise((resolve) => setImmediate(resolve));
const color = {value: 'color', label: 'Color'};
const price = {value: 'price', label: 'Price'};
const categories = [
    {value: 2, label: 'Catalog', path: '1/2', level: 1},
    {value: 4, label: 'Shoes', path: '1/2/4', level: 2},
];
const catalog = '/backend/kk-content/content/catalog/key/scope-key/?scope_store=en';
const data = {
    attributes: [color], filters: [color, price], categories,
    brandAttributes: [], blocks: [], media: '', stores: [{value: 2, label: 'English'}],
};

function environment(t, module, stored, config = {}, options = {}) {
    const {window} = new JSDOM(`<!doctype html><form><input name="form_key" value="csrf-key">
        <div class="value"><div id="editor"></div><textarea name="settings[value]"></textarea></div>
        <label><input type="checkbox" name="settings[inherit]" value="1">Use Default</label></form>`, {
        url: 'https://admin.example/backend/system_config/edit/', runScripts: 'outside-only',
    });
    t.after(() => window.close());
    const {document} = window;
    const host = document.getElementById('editor');
    const field = document.querySelector('textarea');
    field.id = module === 'profiles' ? 'kramkit_navigation_profiles_attributes' : 'settings';
    field.value = JSON.stringify(stored);
    const inherit = document.querySelector('input[type=checkbox]');
    inherit.checked = field.disabled = options.inherit ?? false;
    inherit.addEventListener('click', () => {
        // Mirrors Magento's configuration scope toggle across the value cell.
        document.querySelectorAll('.value select, .value input, .value textarea, .value button')
            .forEach((control) => { control.disabled = inherit.checked; });
    });
    window.confirm = () => true;
    const jquery = (element) => ({on: (type, handle) => element.addEventListener(type, handle)});
    const dependencies = {'mage/translate': (label) => label, jquery};
    function load(name) {
        const key = 'KramKit_LayerNavigation/js/' + name;
        window.define = (keys, factory) => { dependencies[key] = factory(...keys.map((id) => dependencies[id])); };
        window.eval(fs.readFileSync(require.resolve('../../view/adminhtml/web/js/' + name + '.js'), 'utf8'));
        return dependencies[key];
    }
    window.fetch = async (url, request) => {
        const target = new URL(url, window.location.href);
        const content = options.fetch ? options.fetch(target, request) : target.searchParams.has('attribute')
            ? {choices: [{value: '7', label: 'Black'}, {value: '9', label: 'Brown'}]} : data;
        return {ok: true, json: async () => content};
    };
    if (module === 'policies') load('records');
    load(module)({field: field.id, catalog, ...config}, host);
    const change = (control, value) => {
        if (control.type === 'checkbox') control.checked = value;
        else if (control.multiple) {
            for (const option of control.options) option.selected = value.includes(option.value);
        } else control.value = value;
        control.dispatchEvent(new window.Event('change', {bubbles: true}));
    };
    return {host, field, inherit, change, submitted: () => new window.FormData(field.form), read: () => JSON.parse(field.value)};
}

function button(root, label) {
    const item = [...root.querySelectorAll('button')].find((item) => item.textContent === label);
    assert.ok(item, `Button ${label} is available`);
    assert.equal(item.type, 'button');
    return item;
}

function control(root, label) {
    const item = [...root.querySelectorAll('label')].find((item) => {
        if (item.closest('[hidden]')) return false;
        const copy = item.cloneNode(true);
        copy.querySelector('input, select, textarea')?.remove();
        return copy.textContent.trim() === label;
    });
    assert.ok(item?.control, `Control ${label} has an associated label`);
    return item.control;
}

function section(root, heading) {
    const item = [...root.querySelectorAll('legend')].find((item) => item.textContent === heading);
    assert.ok(item, `Group ${heading} is available`);
    return item.parentElement;
}

test('Panel arrangement submits panel edits through the native scope field and gates global eligibility', async (t) => {
    const env = environment(t, 'profiles', {}, {
        placement: 'sidebar', editEligibility: false,
        attributes: [{...color, input: 'select', position: 10, eligible: {category: 1, search: 0}, locked: []}],
        special: [], eligibilityUrl: '/backend/kk-profiles/profile/eligibility/key/scope-key/',
    }, {inherit: true, fetch: () => ({options: [{value: 7, label: 'Black'}]})});
    assert.equal(env.submitted().has('settings[value]'), false);
    assert.equal(env.submitted().get('settings[inherit]'), '1');
    assert.ok(section(env.host, 'Arrange storefront filters').disabled);
    env.inherit.click();
    await settle();
    const sidebar = env.host.querySelector('[data-kk-panel=sidebar]');
    button(sidebar, 'Add to Across the Product List Header').click();
    assert.equal(env.read().color.placement, 'both');
    button(env.host.querySelector('[data-kk-panel=top]'), 'Edit').click();
    await settle();
    assert.ok(control(env.host, 'Use in layered navigation').disabled);
    assert.ok(control(env.host, 'Use in search results layered navigation').disabled);
    env.change(control(env.host, 'Options to put first'), ['7']);
    const saved = JSON.parse(env.submitted().get('settings[value]'));
    assert.deepEqual(saved.color.featured, [7]);
    assert.equal(saved.color.top_position, 10);
    env.inherit.click();
    await settle();
    assert.equal(env.submitted().has('settings[value]'), false);
});

test('Panel arrangement saves global eligibility separately with the current form key and previous values', async (t) => {
    const calls = [];
    const endpoint = '/backend/kk-profiles/profile/eligibility/key/scope-key/';
    const env = environment(t, 'profiles', {}, {
        attributes: [{...color, input: 'select', eligible: {category: 1, search: 0}, locked: ['is_filterable']}],
        special: [], placement: 'sidebar', editEligibility: true, eligibilityUrl: endpoint,
    }, {fetch(url, request) {
        calls.push([url.pathname, request.method, Object.fromEntries(request.body)]);
        return request.body.get('operation') === 'options' ? {options: []} : {eligible: {category: 1, search: 1}};
    }});
    button(env.host, 'Edit').click();
    await settle();
    const enabled = control(env.host, 'Use in search results layered navigation');
    assert.ok(control(env.host, 'Use in layered navigation').disabled);
    env.change(enabled, '1');
    button(env.host, 'Save global eligibility').click();
    await settle();
    assert.deepEqual(calls[1], [endpoint, 'POST', {
        form_key: 'csrf-key', operation: 'save', attribute: 'color', category: '1', search: '1',
        previous_category: '1', previous_search: '0',
    }]);
    assert.ok(button(env.host, 'Save global eligibility').disabled);
    assert.equal(env.submitted().get('settings[value]'), '{}');
});

test('option groups persist scoped labels, member IDs and explicit clearing', async (t) => {
    const env = environment(t, 'groups', {}, {
        attributes: {color: {name: 'Color', options: {7: 'Black', 9: 'Brown'}}}, stores: {en: 'English'},
    }, {inherit: true});
    assert.ok(button(env.host, 'Add group').disabled);
    env.inherit.click();
    await settle();
    button(env.host, 'Add group').click();
    env.change(control(env.host, 'Group code'), 'dark');
    env.change(control(env.host, 'Group name'), 'Dark');
    env.change(control(env.host, 'English'), 'Dark colors');
    env.change(control(env.host, 'Attribute'), 'color');
    env.change(control(env.host, 'Values to combine'), ['7', '9']);
    button(env.host, 'Apply group').click();
    assert.deepEqual(JSON.parse(env.submitted().get('settings[value]')), {dark: {
        label: 'Dark', attribute: 'color', members: [7, 9], alias: 'dark', position: 0, color: '', swatch_text: '',
        enabled: true, featured: false, labels: {en: 'Dark colors'},
    }});
    env.change(env.host.querySelector('input[aria-label=dark]'), true);
    const updated = env.read();
    updated.dark.label = 'New label';
    env.field.value = JSON.stringify(updated);
    button(env.host, 'Remove selected rows').click();
    assert.equal(env.read().dark.label, 'New label');
    assert.match(env.host.querySelector('tbody').textContent, /New label/);
    env.change(env.host.querySelector('input[aria-label=dark]'), true);
    button(env.host, 'Remove selected rows').click();
    assert.equal(env.submitted().get('settings[value]'), '{}');
    assert.equal(env.submitted().has('settings[inherit]'), false);
});

test('composition preserves false and explicit empty values while omitting disabled drafts', async (t) => {
    const stored = {source_attributes: ['color'], title_joiner: ' | ', metadata: {source_attributes: [], title_joiner: ''},
        use_category_description: false};
    const env = environment(t, 'policies', stored, {mode: 'composition'});
    await settle();
    const content = section(env.host, 'Listing content');
    env.change(control(content, 'Use all matching attributes'), true);
    env.change(control(content, 'Set a custom separator'), false);
    assert.ok(control(content, 'Filters that contribute page text and media').disabled);
    assert.ok(control(content, 'Page heading separator').disabled);
    button(env.host, 'Apply settings').click();
    assert.deepEqual(JSON.parse(env.submitted().get('settings[value]')), {
        metadata: stored.metadata, use_category_description: false,
    });
    env.field.value = '{"title_joiner":" / "}';
    button(env.host, 'Apply settings').click();
    await settle();
    assert.deepEqual(env.read(), {title_joiner: ' / '});
    assert.equal(control(section(env.host, 'Listing content'), 'Page heading separator').value, ' / ');
});

test('SEO rules preserve mixed boolean, inherited and automatic settings in the scope payload', async (t) => {
    const env = environment(t, 'policies', {nofollow: 'auto', pagination_links: false, attributes: {
        color: {single: 'INDEX,FOLLOW', nofollow: false},
    }}, {mode: 'seo'}, {inherit: true});
    assert.equal(env.host.querySelector('select'), null);
    env.inherit.click();
    await settle();
    env.change(control(env.host, 'All Products listing'), 'pure');
    env.change(control(env.host, 'Put the page number in the search title'), 'true');
    env.change(control(env.host, 'Output a canonical on noindex pages'), 'false');
    env.change(control(env.host, 'Prefer the matched page rule for titles, metadata and robots'), 'true');
    button(env.host, 'Apply settings').click();
    assert.deepEqual(JSON.parse(env.submitted().get('settings[value]')), {
        nofollow: 'auto', pagination_links: false, title_page_number: true, canonical_on_noindex: false,
        prefer_listing_rules: true,
        canonical_by_context: {all_products: 'pure'}, attributes: {color: {single: 'INDEX,FOLLOW', nofollow: false}},
    });
    env.inherit.click();
    await settle();
    assert.equal(env.host.querySelector('select'), null);
    assert.equal(env.submitted().has('settings[value]'), false);
});

test('URL policies retain scoped option aliases and exclude stale alias text', async (t) => {
    const calls = [];
    const env = environment(t, 'policies', {attributes: {color: 'shade'}, option_aliases: {color: {7: 'black'}}}, {
        mode: 'url',
    }, {
        fetch(url) {
            calls.push(url);
            return url.searchParams.has('attribute') ? {choices: [{value: '7', label: 'Black'}]} : data;
        },
    });
    await settle();
    const rules = section(env.host, 'Link format by attribute');
    env.change(control(rules, 'Link format'), 'query');
    assert.ok(control(rules, 'Attribute alias').disabled);
    button(env.host, 'Apply settings').click();
    assert.equal(env.read().attributes.color, false);
    assert.deepEqual(env.read().option_aliases, {color: {7: 'black'}});
    assert.equal(calls.length, 2);
    assert.equal(calls[1].searchParams.get('attribute'), 'color');
    assert.equal(calls[1].searchParams.get('scope_store'), 'en');
    assert.equal(calls[1].pathname, '/backend/kk-content/content/catalog/key/scope-key/');
});

test('landing editor preserves multiple price ranges and updates the legacy category schema', async (t) => {
    const env = environment(t, 'records', {shoes: {
        category: 4, title: 'Shoes', stores: [2], conditions: {color: [7], price: ['10-20', '30-']},
        inherit_category_description: false, strict: false,
    }}, {landing: true});
    button(env.host, 'Edit').click();
    await settle();
    assert.equal(control(env.host, 'Price ranges, one per line').value, '10-20\n30-');
    assert.ok(control(env.host, 'Shoes').checked);
    env.change(control(env.host, 'Title'), 'Filtered shoes');
    button(env.host, 'Apply record').click();
    const {shoes} = JSON.parse(env.submitted().get('settings[value]'));
    assert.equal(shoes.title, 'Filtered shoes');
    assert.deepEqual(shoes.categories, [4]);
    assert.deepEqual(shoes.stores, [2]);
    assert.deepEqual(shoes.conditions, {color: [7], price: ['10-20', '30-']});
    assert.equal(shoes.strict, false);
    assert.equal(shoes.inherit_category_description, false);
});

test('the record editor links existing CMS blocks to the available editor', async (t) => {
    const liveview = '/backend/liveview/editor/index/type/cms_block/id/21/key/editor-key/';
    const native = '/backend/cms/block/edit/block_id/10/key/block-key/';
    const env = environment(t, 'records', {shoes: {
        category: 4, title: 'Shoes', stores: [2], top_block: 'hero', bottom_block: 'guide',
    }}, {landing: true}, {fetch: () => ({...data, blocks: [
        {value: 'hero', label: 'Hero', liveview, edit: '/backend/cms/block/edit/block_id/21/'},
        {value: 'guide', label: 'Guide', edit: native},
        {value: 'localized', label: 'Localized', ambiguous: true},
    ]})});
    button(env.host, 'Edit').click();
    await settle();

    const links = () => [...env.host.querySelectorAll('a[href]')];
    assert.deepEqual(links().map((link) => [link.textContent, link.getAttribute('href')]), [
        ['Open in Hyvä CMS Liveview', liveview], ['Open CMS block in Magento', native],
    ]);
    assert.ok(links().every((link) => link.rel === 'noopener' && link.target === '_blank'));

    env.change(control(env.host, 'CMS block above products'), 'localized');
    assert.deepEqual(links().map((link) => link.getAttribute('href')), [native]);
    const guidance = [...env.host.querySelectorAll('p:not([hidden])')].map((p) => p.textContent);
    assert.ok(guidance.includes('Choose a store view to edit this CMS block.'));
    env.change(control(env.host, 'CMS block below products'), '');
    assert.deepEqual(links(), []);
});

test('option content retains a zero-valued option, existing markup and explicit false flags', async (t) => {
    const env = environment(t, 'records', {false_value: {
        attribute: 'color', option: 0, title: 'Unavailable', top: '<strong>Details</strong>', featured: true, pdp: true,
    }}, {landing: false}, {fetch(url) {
        return url.searchParams.has('attribute') ? {choices: [{value: '0', label: 'No'}]} : data;
    }});
    button(env.host, 'Edit').click();
    await settle();
    assert.equal(control(env.host, 'Option').value, '0');
    env.change(control(env.host, 'Featured option'), false);
    env.change(control(env.host, 'Place the option image beside the product name'), false);
    button(env.host, 'Apply record').click();
    const {false_value: saved} = JSON.parse(env.submitted().get('settings[value]'));
    assert.equal(saved.option, 0);
    assert.equal(saved.top, '<strong>Details</strong>');
    assert.equal(saved.featured, false);
    assert.equal(saved.pdp, false);
});

test('decimal range edits reject invalid values and synchronize with later backing values', (t) => {
    const env = environment(t, 'decimal-ranges', {weight: {min: '-2', max: '7'}, depth: []}, {
        attributes: {weight: 'Weight', depth: 'Depth', width: 'Width'},
    });
    const weight = section(env.host, 'Weight');
    const max = control(weight, 'Maximum');
    env.change(max, '-4');
    assert.equal(max.value, '7');
    env.change(control(weight, 'Amount per slider step'), '1e-6');
    assert.equal(env.read().weight.step, undefined);
    env.change(control(weight, 'Amount per slider step'), '0.0001');
    env.change(control(weight, 'Minimum'), '');
    env.change(control(section(env.host, 'Depth'), 'Drop decimal zeros from whole numbers'), false);
    assert.deepEqual(JSON.parse(env.submitted().get('settings[value]')), {
        weight: {max: '7', step: '0.0001'}, depth: {hide_zero_fraction: false},
    });
    env.field.value = '{"width":{"min":"1"}}';
    env.change(max, '8');
    assert.deepEqual(env.read(), {width: {min: '1'}});
    button(section(env.host, 'Width'), 'Remove attribute').click();
    assert.equal(env.submitted().get('settings[value]'), '{}');
});
