/** Search runs on the native form so field dependency and scope handling stay in Magento. */
const {JSDOM} = require('jsdom');
const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const source = fs.readFileSync(require.resolve('../../view/adminhtml/web/js/workspace.js'), 'utf8');

function page(t, extra = '') {
    const {window} = new JSDOM('<form><div class="entry-edit"><div class="section-config">' +
        '<a id="kramkit_navigation_general-head" href="#group">Général</a>' +
        '<input id="kramkit_navigation_general-state" value="0">' +
        '<fieldset class="config" id="kramkit_navigation_general" hidden><table>' +
        '<tr id="row_kramkit_navigation_general_visible_limit"><td class="label"><label>Options affichées</label></td>' +
        '<td><input name="limit" value="6"><p class="note">Catalogue</p></td></tr>' +
        '<tr id="row_kramkit_navigation_general_inherit" hidden><td class="label"><label>Inherited</label></td></tr>' +
        extra + '</table></fieldset></div></div></form>', {runScripts: 'outside-only'});
    t.after(() => window.close());
    const {document} = window;
    const group = document.querySelector('fieldset');
    const header = document.querySelector('a');
    const state = document.querySelector('input');
    const target = document.querySelector('tr');
    const query = selector => document.querySelector(selector);
    window.HTMLElement.prototype.scrollIntoView = () => {};
    target.getClientRects = () => group.hidden ? [] : [{}];
    header.addEventListener('click', event => {
        event.preventDefault();
        group.hidden = !group.hidden;
        state.value = group.hidden ? '0' : '1';
    });
    window.define = (modules, factory) => factory(message => message)();
    window.eval(source);
    window.eval(source);
    const search = query('input[type=search]');
    function filter(text) {
        search.value = text;
        search.dispatchEvent(new window.Event('input'));
    }
    const key = name => search.dispatchEvent(new window.KeyboardEvent('keydown', {key: name, cancelable: true}));
    return {window, document, filter, query, key, header, target, group};
}

test('settings index preserves native field values and finds accented labels, codes and notes', t => {
    const {window, document, filter, query, key, target, group} = page(t);
    assert.equal(document.querySelectorAll('.kk-workspace').length, 1);
    for (const text of ['general affichees', 'visible_limit', 'catalogue']) {
        filter(text);
        assert.equal(query('[role=status]').textContent, 'Results (1)');
        assert.equal(query('.kk-workspace__results button').type, 'button');
    }
    assert.equal(key('Enter'), false);
    assert.equal(group.hidden, false);
    assert.equal(document.activeElement, target);
    assert.deepEqual([...new window.FormData(query('form'))], [['limit', '6']]);
    filter('missing');
    assert.equal(query('[role=status]').textContent, 'No matching settings.');
    key('Escape');
    assert.equal(query('input[type=search]').value, '');
    assert.equal(query('.kk-workspace__links').hidden, false);
});

test('a dependent hidden result focuses its section without forcing visibility', t => {
    const {document, filter, key, header, query} = page(t);
    filter('inherited');
    key('Enter');
    assert.equal(query('tr[hidden]').hidden, true);
    assert.equal(document.activeElement, header);
});

test('topic headings index their own settings without modifying form submissions', t => {
    const rows = ['brands_popup', 'brands_popup_logo_width', 'brands_sitemap'].map(code =>
        '<tr id="row_kramkit_navigation_' + code + '"><td class="label"><label>' + code +
        '</label></td><td colspan="2"><input name="' + code + '" value="1"></td></tr>').join('');
    const {window, document, filter, query} = page(t, rows);
    assert.equal(document.querySelectorAll('.kk-topic').length, 2);
    assert.equal(query('.kk-topic td').colSpan, 3);
    filter('picker');
    assert.equal(document.querySelectorAll('.kk-workspace__results button').length, 2);
    filter('indexing');
    assert.match(query('.kk-workspace__results button').textContent, /brands_sitemap/);
    assert.equal(new window.FormData(query('form')).get('brands_popup_logo_width'), '1');
});
