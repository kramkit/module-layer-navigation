/* KramKit.com • Saved views belong to the shopper's current store and listing. */
(function () {
    'use strict';

    const maximum = 5;
    const nameLimit = 180;
    const reserved = /^(?:sid|form_key|token|key|password|email|uenc|return_url|p|ref|gclid|fbclid|utm_.*|product_list_.*)$/i;
    const allowed = /^[a-z][a-z0-9_]{0,63}$/i;

    function publicValue(key, value, search) {
        if (key === 'q') return search;
        if (!allowed.test(key) || reserved.test(key)) return false;
        if (key === 'kk_stock') return /^(?:in|out)(?:,(?:in|out))*$/.test(value);
        return /^(?=.*[0-9])[0-9.,|-]+$/.test(value);
    }

    function root(path, friendly, listing) {
        if (listing && path === listing) return listing;
        if (!/^[a-z][a-z0-9-]{0,31}$/.test(friendly)) return path;
        const pivot = path.lastIndexOf('/' + friendly + '/');
        if (pivot < 1) return path;
        const suffix = path.slice(pivot + friendly.length + 2);
        if (!suffix || suffix.startsWith('/') || suffix.includes('//')) return null;
        return path.slice(0, pivot);
    }

    // Keep public filter values and the search term. Campaign, session, paging
    // and arbitrary request parameters never enter the clipboard or storage.
    function currentView(marker, href) {
        const source = new URL(href);
        const target = new URL(source.origin);
        target.pathname = source.pathname;
        const selection = JSON.parse(marker.kkSelection || '[]');
        const labels = [];
        const search = marker.kkContext.split('|')[1] === 'catalogsearch_result_index';
        if (search && source.searchParams.has('q')) {
            target.searchParams.set('q', source.searchParams.get('q'));
        }
        for (const [key, values] of Object.entries(selection)) {
            if (!allowed.test(key) || reserved.test(key) || !Array.isArray(values)) continue;
            const params = source.searchParams.getAll(key);
            if (key === 'q' || params.some(value => !publicValue(key, value, search))) continue;
            labels.push(...values.filter(value => typeof value === 'string'));
            for (const value of params) target.searchParams.append(key, value);
        }
        target.searchParams.sort();
        const name = labels.join(' · ');
        const title = search ? [target.searchParams.get('q'), name].filter(Boolean).join(' — ') : name;
        return {url: target.href, title: title.slice(0, nameLimit), active: labels.length > 0};
    }

    function safeEntries(value, href, friendly, search = false, listing = '') {
        const page = new URL(href);
        const entries = [];
        const scope = root(page.pathname, friendly, listing);
        if (!scope) return entries;
        try {
            for (const entry of JSON.parse(value || '[]')) {
                if (!entry || typeof entry.url !== 'string' || typeof entry.title !== 'string' ||
                    !entry.title || entry.title.length > nameLimit || entry.url.length > 4096) continue;
                let url;
                try { url = new URL(entry.url); } catch { continue; }
                if (url.origin !== page.origin || url.hash || url.username || url.password ||
                    !/^https?:$/.test(url.protocol) || /%(?:2f|5c|00)/i.test(url.pathname) ||
                    root(url.pathname, friendly, listing) !== scope ||
                    [...url.searchParams].some(([key, val]) => !publicValue(key, val, search)) ||
                    entries.some(item => item.url === url.href)) continue;
                entries.push({url: url.href, title: entry.title});
                if (entries.length === maximum) break;
            }
        } catch {
            // Ignore malformed browser data. Browsing must also work with storage disabled.
        }
        return entries;
    }

    function mount(panel, marker, main) {
        const find = name => panel.querySelector('[data-view-' + name + ']');
        const save = find('save');
        const copy = find('copy');
        const undo = find('undo');
        const manual = find('link');
        const menu = panel.querySelector('details');
        const summary = menu.querySelector('summary');
        const list = find('list');
        const status = panel.querySelector('[role=status]');
        const friendly = marker.dataset.kkFriendly;
        const search = marker.dataset.kkContext.split('|')[1] === 'catalogsearch_result_index';
        const listing = marker.dataset.kkBase ? new URL(marker.dataset.kkBase, location.origin).pathname : '';
        const key = 'kk:views:1:' + marker.dataset.kkContext + ':' + root(location.pathname, friendly, listing);
        let storage;
        let entries = [];
        let current;
        let previous;
        let editor;
        const read = value => safeEntries(value, location.href, friendly, search, listing);
        try {
            storage = window.localStorage;
            entries = read(storage.getItem(key));
        } catch {
            storage = null;
        }

        function write(change, confirmation) {
            try {
                entries = read(storage.getItem(key));
                const next = change(entries);
                if (next.length) storage.setItem(key, JSON.stringify(next));
                else storage.removeItem(key);
                entries = next;
            } catch {
                storage = null;
                render();
                status.textContent = panel.dataset.storageError;
                return;
            }
            render();
            status.textContent = confirmation;
        }

        function button(label) {
            const element = document.createElement('button');
            element.type = 'button';
            element.textContent = label;
            return element;
        }

        function focusFallback() {
            const target = !menu.hidden ? summary : !save.hidden ? save : !copy.hidden ? copy
                : !undo.hidden ? undo : main.querySelector('.products a[href], .products button:not(:disabled)') || main;
            if (target === main && !main.hasAttribute('tabindex')) main.tabIndex = -1;
            target.focus();
        }

        function finishEdit(url) {
            const row = list.children[entries.findIndex(item => item.url === url)];
            const edit = row?.querySelector('[data-view-edit]');
            if (edit) edit.focus();
            else focusFallback();
        }

        function startEdit(url, title, row) {
            if (editor) {
                editor = undefined;
                render();
                row = list.children[entries.findIndex(item => item.url === url)];
            }
            const input = document.createElement('input');
            input.type = 'text';
            input.autocomplete = 'off';
            input.spellcheck = false;
            input.value = title;
            input.maxLength = nameLimit;
            input.setAttribute('aria-label', panel.dataset.nameLabel);
            input.setAttribute('aria-describedby', 'kk-view-name-error');
            const confirm = button(panel.dataset.saveName);
            const cancel = button(panel.dataset.cancelName);
            const error = document.createElement('span');
            error.id = 'kk-view-name-error';
            error.className = 'kk-views__name-error';
            error.setAttribute('role', 'alert');
            error.hidden = true;
            const close = () => {
                editor = undefined;
                render();
                finishEdit(url);
            };
            const rename = () => {
                const name = input.value.replace(/[\s\u0000-\u001f\u007f-\u009f]+/g, ' ').trim();
                if (!name || name.length > nameLimit) {
                    input.setAttribute('aria-invalid', 'true');
                    error.hidden = false;
                    error.textContent = panel.dataset.nameError;
                    input.focus();
                    return;
                }
                editor = undefined;
                write(latest => latest.map(item => item.url === url ? {...item, title: name} : item), panel.dataset.renamed);
                finishEdit(url);
            };
            input.addEventListener('input', () => {
                input.removeAttribute('aria-invalid');
                error.textContent = '';
                error.hidden = true;
            });
            row.addEventListener('keydown', event => {
                if (event.isComposing || event.keyCode === 229) return;
                if (event.key === 'Escape' || (event.key === 'Enter' && event.target === input)) {
                    event.preventDefault();
                    event.stopPropagation();
                    if (event.key === 'Escape') close();
                    else rename();
                }
            });
            confirm.addEventListener('click', rename);
            cancel.addEventListener('click', close);
            editor = {url, row};
            row.classList.add('kk-views__editor');
            row.replaceChildren(input, confirm, cancel, error);
            input.focus();
            input.select();
        }

        function renderList() {
            const focused = document.activeElement;
            const focusedRow = focused?.closest('[data-view-url]');
            const focusedControl = focused?.matches('[data-view-edit]') ? '[data-view-edit]'
                : focused?.matches('[data-view-remove]') ? '[data-view-remove]' : 'a[href]';
            const lostEditor = editor && (!storage || !entries.some(item => item.url === editor.url));
            const restoreFocus = lostEditor && editor.row.contains(document.activeElement);
            if (lostEditor) editor = undefined;
            for (const row of [...list.children]) {
                if (row !== editor?.row) row.remove();
            }
            let before = editor?.row || null;
            for (const {url, title} of entries) {
                if (url === editor?.url) {
                    before = null;
                    continue;
                }
                const row = document.createElement('li');
                row.dataset.viewUrl = url;
                const link = document.createElement('a');
                link.href = url;
                link.textContent = title;
                if (current.url === url) link.setAttribute('aria-current', 'page');
                row.append(link);
                if (storage) {
                    const edit = button(panel.dataset.edit);
                    edit.dataset.viewEdit = '';
                    edit.setAttribute('aria-label', panel.dataset.editLabel.replace('%1', () => title));
                    edit.addEventListener('click', () => startEdit(url, title, row));
                    const remove = button('×');
                    remove.dataset.viewRemove = '';
                    remove.setAttribute('aria-label', panel.dataset.remove.replace('%1', () => title));
                    remove.addEventListener('click', () => {
                        const index = entries.findIndex(item => item.url === url);
                        write(latest => latest.filter(item => item.url !== url), panel.dataset.removed);
                        const neighbor = list.children[index] || list.children[index - 1];
                        const target = neighbor?.querySelector('[data-view-remove], input');
                        if (target) target.focus();
                        else focusFallback();
                    });
                    row.append(edit, remove);
                }
                list.insertBefore(row, before);
                if (menu.open && focusedRow?.dataset.viewUrl === url && !restoreFocus) {
                    row.querySelector(focusedControl)?.focus();
                }
            }
            if (restoreFocus) focusFallback();
        }

        function render(clearLink = false) {
            const focused = document.activeElement;
            const hadFocus = panel.contains(focused);
            const saved = entries.some(item => item.url === current.url);
            panel.hidden = !current.active && !entries.length && !previous;
            find('title').textContent = current.active ? current.title : '';
            save.hidden = !storage || !current.active || current.url.length > 4096;
            save.classList.toggle('is-saved', saved);
            save.querySelector('[data-save-label]').hidden = saved;
            save.querySelector('[data-saved-label]').hidden = !saved;
            copy.hidden = !current.active;
            if (clearLink || copy.hidden) manual.hidden = true;
            undo.hidden = !previous;
            if (previous) undo.href = previous.url;
            else undo.removeAttribute('href');
            menu.hidden = !entries.length;
            if (menu.hidden) menu.open = false;
            find('count').textContent = String(entries.length);
            renderList();
            if (hadFocus && (focused.closest('[hidden]') ||
                (!focused.isConnected && document.activeElement === document.body))) {
                focusFallback();
            }
        }

        save.addEventListener('click', () => {
            if (!storage || !current.active) return;
            const wasSaved = entries.some(item => item.url === current.url);
            write(latest => {
                const rest = latest.filter(entry => entry.url !== current.url);
                if (wasSaved) return rest;
                return rest.length === latest.length
                    ? [{url: current.url, title: current.title}, ...latest].slice(0, maximum)
                    : latest;
            }, wasSaved ? panel.dataset.removed : panel.dataset.saved);
        });
        copy.addEventListener('click', async () => {
            const view = current;
            const focused = document.activeElement;
            try {
                await navigator.clipboard.writeText(view.url);
                if (current.url === view.url) {
                    if (document.activeElement === manual) copy.focus();
                    manual.hidden = true;
                    status.textContent = panel.dataset.copied;
                }
            } catch {
                if (current.url !== view.url) return;
                manual.value = view.url;
                manual.hidden = false;
                if (document.activeElement === focused || document.activeElement === copy) {
                    manual.focus();
                    manual.select();
                } else {
                    status.textContent = manual.getAttribute('aria-label');
                }
            }
        });
        manual.addEventListener('keydown', event => {
            if (event.key !== 'Escape' || event.isComposing) return;
            event.preventDefault();
            event.stopPropagation();
            copy.focus();
            manual.hidden = true;
            status.textContent = '';
        });
        function update(event) {
            const next = currentView(marker.dataset, location.href);
            if (event?.detail?.operation === 'history') previous = null;
            else if (current && current.url !== next.url) previous = current;
            const changed = current?.url !== next.url;
            if (changed) status.textContent = '';
            current = next;
            render(changed);
        }
        document.addEventListener('kramkit:listing-updated', update);
        window.addEventListener('storage', event => {
            if (storage && (!event.storageArea || event.storageArea === storage) &&
                (event.key === key || event.key === null)) {
                entries = read(event.newValue);
                render();
            }
        });
        main.prepend(panel, status);
        update();
    }

    if (typeof module !== 'undefined' && module.exports) {
        module.exports = {currentView, safeEntries, mount};
    } else {
        const panel = document.querySelector('[data-kk-views]');
        const marker = document.querySelector('[data-kk-navigation]');
        const main = document.querySelector('.column.main');
        if (panel && marker && main) mount(panel, marker, main);
    }
}());
