define(['mage/translate'], function ($t) {
    'use strict';

    const prefix = 'kramkit_navigation_';

    function node(tag, text, className) {
        const result = document.createElement(tag);
        if (text) result.textContent = text;
        if (className) result.className = className;
        return result;
    }

    function words(text) {
        return text.toLocaleLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '')
            .replace(/[_-]+/g, ' ').trim().split(/\s+/);
    }

    // Keep Magento's fieldsets, form submission, dependencies and scope handling intact.
    return function () {
        const first = document.getElementById(prefix + 'general');
        const host = first?.closest('.entry-edit');
        if (!host || host.querySelector('.kk-workspace')) return;
        const sections = [...host.querySelectorAll('fieldset.config[id^="' + prefix + '"]')];
        const topics = new Map([
            ['brands_enabled', $t('Directory setup')],
            ['brands_link_label', $t('Menu and account links')],
            ['brands_popup', $t('Menu picker')],
            ['brands_show_listing_logo', $t('Product cards')],
            ['brands_show_product_title', $t('Product details and recommendations')],
            ['brands_tooltip_template', $t('Help text by location')],
            ['brands_sitemap', $t('Sitemap and indexing')],
            ['scroll_mobile', $t('Loading limits and behavior')],
            ['scroll_show_counter', $t('Progress and page breaks')],
            ['scroll_next_label', $t('Button labels and colors')],
            ['scroll_loader_path', $t('Theme integration')]
        ]);
        const groups = sections.map(section => {
            const toggle = document.getElementById(section.id + '-head');
            const title = toggle?.textContent.trim();
            const rows = [...section.querySelectorAll('tr[id^="row_' + prefix + '"]')];
            let topic = '';
            const fields = rows.map(row => {
                const code = row.id.slice(prefix.length + 4);
                if (topics.has(code)) {
                    topic = topics.get(code);
                    const divider = node('tr', null, 'kk-topic');
                    const cell = node('td');
                    cell.colSpan = [...row.cells].reduce((width, item) => width + item.colSpan, 0) || 1;
                    cell.append(node('h3', topic));
                    divider.append(cell);
                    row.before(divider);
                }
                const name = row.querySelector('td.label label')?.textContent.trim();
                const note = row.querySelector('.note')?.textContent || '';
                return {name, row, index: words([title, topic, name, note, code].join(' ')).join(' ')};
            }).filter(field => field.name);
            return {section, toggle, title, fields};
        }).filter(group => group.title);
        if (!groups.length) return;

        const bar = node('section', null, 'kk-workspace');
        const heading = node('h2', $t('Navigation settings'));
        const search = node('input');
        search.type = 'search';
        search.autocomplete = 'off';
        search.placeholder = $t('Search settings');
        search.setAttribute('aria-label', $t('Search navigation settings'));
        const results = node('div', null, 'kk-workspace__results');
        const status = node('span');
        status.setAttribute('role', 'status');
        const shortcuts = node('div', null, 'kk-workspace__links');
        const head = node('div', null, 'kk-workspace__head');
        head.append(heading, search);
        bar.append(head, shortcuts, status, results);
        host.prepend(bar);
        host.classList.add('kk-configuration');

        function jump(group, field) {
            const state = document.getElementById(group.section.id + '-state');
            if (state?.value === '0' || (!state && !group.section.getClientRects().length)) group.toggle.click();
            // Hidden dependent fields stay hidden. Take the user to the containing section instead.
            const target = field?.row.getClientRects().length ? field.row : group.toggle;
            host.querySelector('.kk-setting-target')?.classList.remove('kk-setting-target');
            target.classList.add('kk-setting-target');
            if (target !== group.toggle) target.tabIndex = -1;
            target.focus({preventScroll: true});
            target.scrollIntoView({block: 'center'});
        }

        function shortcut(group, field) {
            const button = node('button', field ? field.name : group.title);
            button.type = 'button';
            if (field) button.append(node('small', group.title));
            button.addEventListener('click', () => jump(group, field));
            return button;
        }

        for (const id of ['general', 'profiles', 'range', 'content', 'brands', 'analytics']) {
            const group = groups.find(item => item.section.id === prefix + id);
            if (group) shortcuts.append(shortcut(group));
        }

        function filter() {
            const query = words(search.value).filter(Boolean);
            shortcuts.hidden = query.length > 0;
            results.replaceChildren();
            status.textContent = '';
            if (!query.length) return;
            for (const group of groups) {
                for (const field of group.fields) {
                    if (query.every(word => field.index.includes(word))) results.append(shortcut(group, field));
                }
            }
            const count = results.childElementCount;
            status.textContent = count ? $t('Results (%1)').replace('%1', count) :
                $t('No matching settings.');
        }

        search.addEventListener('input', filter);
        search.addEventListener('keydown', event => {
            if (event.key === 'Enter') {
                event.preventDefault();
                results.firstElementChild?.click();
            } else if (event.key === 'Escape') {
                event.preventDefault();
                search.value = '';
                filter();
            }
        });
    };
});
