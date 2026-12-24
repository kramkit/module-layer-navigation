/** Offline DOM regression tests. Run with jsdom 26 available to Node. */
const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {JSDOM} = require('jsdom');

const source = fs.readFileSync(path.join(__dirname, '../../view/frontend/web/js/facets.js'), 'utf8');

async function setup(labels) {
    const {window} = new JSDOM(`<section class="kk-facet" data-kk-search-threshold="2" data-kk-limit="1">
        <div data-kk-search-box hidden><input type="search" data-kk-facet-search><button data-kk-facet-clear hidden>Clear</button></div>
        <p data-kk-empty role="status" aria-live="polite" data-kk-no-matches="No matching options."
            data-kk-matches="Matching options: %1"
            data-kk-suggestions="Similar options are marked as suggestions."></p>
        <button data-kk-only hidden>Only selected</button>
        <ul>${labels.map((label, index) => `<li data-kk-option data-kk-selected="${Number(index === 0)}" data-kk-label="${label}">
            <a href="/sale?color=${index}">${label}</a><span class="kk-facet__suggestion">Suggested match</span>
        </li>`).join('')}</ul>
        <button data-kk-more hidden data-kk-more-label="See %1 more choices" data-kk-less-label="Show fewer choices"></button>
    </section>`, {runScripts: 'outside-only', url: 'https://store.example/sale'});
    const {document} = window;
    const query = (selector) => document.querySelector(selector);
    const search = query('[data-kk-facet-search]');
    const input = (value, options = {}) => {
        search.value = value;
        search.dispatchEvent(new window.InputEvent('input', {bubbles: true, ...options}));
    };
    const visible = () => [...document.querySelectorAll('[data-kk-option]:not([hidden])')].map(row => row.dataset.kkLabel);
    await new Promise(resolve => document.addEventListener('DOMContentLoaded', resolve, {once: true}));
    window.eval(source);
    return {window, document, query, search, input, visible};
}

test('discloses suggestions without acting on them and restores the browse controls on Escape', async () => {
    const {window, document, query, search, input, visible} = await setup(['Selected', 'Café', 'Deep Blue', 'Navy']);
    try {
        const status = query('[role="status"]');
        const more = query('[data-kk-more]');
        const only = query('[data-kk-only]');
        const clear = query('[data-kk-facet-clear]');
        let activations = 0;
        document.querySelector('ul').addEventListener('click', event => {
            activations++;
            event.preventDefault();
        });
        more.click();
        only.click();
        assert.deepEqual(visible(), ['Selected']);
        search.focus();
        input('bule');
        assert.deepEqual(visible(), ['Selected', 'Deep Blue']);
        assert.equal(status.textContent, 'Similar options are marked as suggestions.');
        assert.equal(status.getAttribute('aria-live'), 'polite');
        assert.equal(query('[data-kk-suggested] .kk-facet__suggestion').textContent, 'Suggested match');
        assert.equal(query('[data-kk-suggested] a').getAttribute('href'), '/sale?color=2');
        assert.equal(document.activeElement, search);
        assert.equal(activations, 0);
        assert.equal(only.hidden, true);
        assert.equal(more.hidden, true);

        input('bulex');
        assert.equal(status.textContent, 'No matching options.');
        assert.deepEqual(visible(), ['Selected']);
        clear.focus();
        const escape = new window.KeyboardEvent('keydown', {key: 'Escape', bubbles: true, cancelable: true});
        clear.dispatchEvent(escape);
        assert.equal(escape.defaultPrevented, true);
        assert.equal(search.value, '');
        assert.equal(document.activeElement, search);
        assert.equal(status.textContent, '');
        assert.equal(clear.hidden, true);
        assert.equal(only.getAttribute('aria-pressed'), 'true');
        assert.deepEqual(visible(), ['Selected']);
        only.click();
        assert.equal(more.getAttribute('aria-expanded'), 'true');
        assert.deepEqual(visible(), ['Selected', 'Café', 'Deep Blue', 'Navy']);
    } finally {
        window.close();
    }
});

test('composition leaves choices in place until the query is committed', async () => {
    const {window, query, search, input, visible} = await setup(['Selected', '東京', '大阪']);
    try {
        input('大阪', {isComposing: true});
        assert.deepEqual(visible(), ['Selected', '東京']);
        search.dispatchEvent(new window.CompositionEvent('compositionend', {bubbles: true}));
        assert.deepEqual(visible(), ['Selected', '大阪']);
        assert.equal(query('[role=status]').textContent, 'Matching options: 1');
    } finally {
        window.close();
    }
});

test('hiding the focused option returns focus to the list expansion control', async () => {
    const {window, document, query} = await setup(['Selected', 'Tokyo', 'Osaka']);
    try {
        const more = query('[data-kk-more]');
        const option = query('[data-kk-label="Osaka"] a');
        more.click();
        option.focus();
        more.click();
        assert.equal(option.parentElement.hidden, true);
        assert.equal(document.activeElement, more);
    } finally {
        window.close();
    }
});

test('long facets reuse normalized labels and avoid rewriting unchanged rows', async () => {
    const labels = ['Selected', ...Array.from({length: 1200}, (_, index) => `Merchant item ${index}`), 'Sapphire'];
    const {window, document, input, visible} = await setup(labels);
    try {
        input('sappihre');
        const normalize = window.String.prototype.normalize;
        let calls = 0;
        window.String.prototype.normalize = function (...args) {
            calls++;
            return normalize.apply(this, args);
        };
        const observer = new window.MutationObserver(() => {});
        observer.observe(document.querySelector('ul'), {
            attributes: true, subtree: true, attributeFilter: ['hidden', 'data-kk-suggested']
        });
        input('sapphyre');
        assert.deepEqual(visible(), ['Selected', 'Sapphire']);
        assert.equal(calls, 2);
        assert.equal(observer.takeRecords().length, 0);
        observer.disconnect();
    } finally {
        window.close();
    }
});
