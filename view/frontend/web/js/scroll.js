(function () {
    'use strict';

    const markerSelector = '[data-kk-scroll]';
    const defaultListSelector = '#product-list .products.wrapper > :is(ul,ol), .column.main .products.wrapper > ol.product-items';
    function batchLimit(value, fallback, minimum = 1) {
        const limit = Number(value);
        return Number.isInteger(limit) && limit >= minimum && limit <= 50 ? limit : fallback;
    }

    function pageUrl(base, key, page) {
        const url = new URL(base);
        url.hash = '';
        url.searchParams.delete(key);
        if (page > 1) {
            url.searchParams.set(key, String(page));
        }
        return url;
    }

    function sameListing(first, second, key) {
        function comparable(input) {
            const url = pageUrl(input, key, 1);
            url.pathname = url.pathname.replace(/\/$/, '').replace(/\/catalogsearch\/result\/index$/, '/catalogsearch/result');
            url.searchParams.sort();
            return url.href;
        }
        return comparable(first) === comparable(second);
    }

    function automatic(mode, manual, auto, transition, saveData, limit) {
        if (saveData || auto >= batchLimit(limit, Math.max(4, transition))) {
            return false;
        }
        return mode === 'auto' || (mode === 'auto_to_button' && auto < transition)
            || (mode === 'button_to_auto' && manual >= transition);
    }

    function productKey(node, base) {
        const link = node.querySelector('a.product-item-link, a.product-item-photo');
        if (link?.getAttribute('href')) {
            try {
                const url = new URL(link.getAttribute('href'), base);
                if (url.origin === new URL(base).origin && /^https?:$/.test(url.protocol)) {
                    return url.pathname;
                }
            } catch (error) {
                return null;
            }
        }
        const sku = node.querySelector('[data-sku], [data-product-sku]');
        return sku?.dataset.sku || sku?.dataset.productSku || null;
    }

    function uniqueCards(cards, keys, base) {
        const unique = new Map();
        cards.forEach((card) => {
            const key = productKey(card, base);
            if (key === null) {
                throw new Error('Unsupported product card');
            }
            if (!keys.has(key) && !unique.has(key)) {
                unique.set(key, card);
            }
        });
        return unique;
    }

    function readMarker(marker) {
        const current = Number(marker?.current);
        const last = Number(marker?.last);
        const total = Number(marker?.total);
        const pageKey = marker?.pageKey;
        if (!Number.isSafeInteger(current) || !Number.isSafeInteger(last) || !Number.isSafeInteger(total)
            || current < 1 || last < current || total < 1 || !/^[a-z][a-z0-9_]*$/i.test(pageKey || '')) {
            return null;
        }
        return {...marker, current, last, total, pageKey};
    }

    function visibleRange(first, pageSize, loaded, total) {
        const start = (first - 1) * pageSize + 1;
        return [start, Math.min(total, start + loaded - 1), total];
    }

    function restoreRange(record, href, current, last, pageLimit = 12) {
        if (record?.href !== href || !Number.isSafeInteger(record.first) || !Number.isSafeInteger(record.last)
            || record.first < 1 || record.first > current || record.last < current || record.last > last
            || record.last - record.first >= pageLimit) {
            return null;
        }
        return record;
    }

    function element(tag, name, label) {
        const node = document.createElement(tag);
        node.className = name;
        if (label) {
            node.textContent = label;
        }
        return node;
    }

    function send(name, detail) {
        document.dispatchEvent(new CustomEvent('kramkit:' + name, {detail: Object.freeze(detail)}));
    }

    function mount(configuration) {
        const details = readMarker(configuration);
        const listSelector = details?.listSelector || defaultListSelector;
        const pageLimit = batchLimit(details?.pageLimit, 12, 2);
        let lists;
        let footer;
        try {
            lists = document.querySelectorAll(listSelector);
            footer = document.querySelector(details?.footerSelector || 'footer.page-footer, .page-footer, [role="contentinfo"], body > footer');
        } catch (error) {
            return null;
        }
        if (!details || lists.length !== 1 || [details.desktop, details.mobile].every((mode) => mode === 'off')) {
            return null;
        }
        const list = lists[0];
        const href = window.location.href;
        let keys;
        try {
            keys = new Set(uniqueCards([...list.children], new Set(), href).keys());
        } catch (error) {
            return null;
        }
        if (!keys.size || keys.size >= details.total) {
            return null;
        }

        const mobile = window.matchMedia('(max-width: 767px)');
        const luma = !list.closest('#product-list');
        const config = {...details, transition: Math.max(1, Math.min(8, Number(details.transition) || 3))};
        const prevBox = element('div', 'kk-scroll kk-scroll--previous');
        const nextBox = element('div', 'kk-scroll kk-scroll--next');
        const sentinel = element('span', 'kk-scroll__sentinel');
        const previous = element('a', 'kk-scroll__action', details.previous);
        const next = element('a', 'kk-scroll__action', details.next);
        const status = element('p', 'kk-scroll__status');
        const meter = element('span', 'kk-scroll__meter');
        const top = element('button', 'kk-scroll__top', details.top);
        const info = element('div', 'kk-scroll__info');
        const markerNodes = new Map();
        const pageSize = Number(details.pageSize) || keys.size;
        const amounts = [...document.querySelectorAll('.column.main .toolbar-amount')]
            .map((amount) => [...amount.querySelectorAll('.toolbar-number')])
            .filter((nodes) => nodes.length === 3);

        [prevBox, nextBox].forEach((node) => {node.dataset.appearance = details.appearance;});
        status.setAttribute('role', 'status');
        meter.setAttribute('aria-live', 'polite');
        sentinel.setAttribute('aria-hidden', 'true');
        top.type = 'button';
        for (const box of [prevBox, nextBox]) {
            for (const [key, value] of Object.entries({
                background: config.background, text: config.textColor, border: config.borderColor
            })) {
                if (/^#[a-f0-9]{6}$/i.test(value || '')) box.style.setProperty('--kk-scroll-' + key, value);
            }
        }
        const loader = element('img', 'kk-scroll__loader');
        if (config.loader && /^https?:\/\//i.test(config.loader)) {
            loader.src = config.loader;
            loader.alt = '';
            loader.hidden = true;
            loader.width = loader.height = 24;
            nextBox.append(loader);
        }
        prevBox.append(previous);
        info.append(meter, top);
        nextBox.append(next, status, info);
        list.before(prevBox);
        list.after(sentinel, nextBox);

        let range = {first: config.current, last: config.current};
        let manual = 0;
        let auto = 0;
        let stalled = false;
        let fetching = null;
        let destroyed = false;
        let restoring = false;
        let paused = false;
        let wasActive = true;
        let intersection;
        let scrollTimer;

        const mode = () => mobile.matches ? config.mobile : config.desktop;
        const saveData = () => window.navigator.connection?.saveData === true;
        let footerReached = false;
        let automaticRequest;
        const pauseAtFooter = () => {
            footerReached = true;
            intersection?.disconnect();
            automaticRequest?.abort();
        };
        const autoMode = () => !footerReached && automatic(mode(), manual, auto, config.transition, saveData(), config.automaticLimit);
        const remaining = () => range.last - range.first + 1 < pageLimit;

        function mark(page, before) {
            if (config.markers !== '1' || markerNodes.has(page)) {
                return null;
            }
            const label = config.pageLabel.replace('%1', String(page));
            const node = element('li', 'kk-scroll__page', label);
            node.dataset.markerStyle = config.markerStyle;
            node.dataset.kkPageMarker = String(page);
            node.tabIndex = -1;
            if (before) {
                before.before(node);
            } else {
                list.append(node);
            }
            markerNodes.set(page, node);
            return node;
        }

        function writeHistory() {
            if (destroyed || restoring || href !== window.location.href) {
                return;
            }
            try {
                window.history.replaceState({
                    ...window.history.state,
                    kkScroll: {href, ...range, manual, auto, y: window.scrollY}
                }, '', href);
            } catch (error) {
                // Standard navigation remains available where history storage is unavailable.
            }
        }

        function update() {
            const active = mode() !== 'off';
            prevBox.hidden = !active || range.first <= 1;
            nextBox.hidden = !active;
            previous.href = pageUrl(href, config.pageKey, range.first - 1).href;
            next.href = pageUrl(href, config.pageKey, range.last + 1).href;
            next.hidden = range.last >= config.last;
            const infoStyle = mobile.matches ? config.mobileInfo : config.desktopInfo;
            info.hidden = infoStyle === 'off';
            info.dataset.style = infoStyle;
            if (range.first !== range.last) {
                const values = visibleRange(range.first, pageSize, keys.size, config.total);
                const format = new Intl.NumberFormat(document.documentElement.lang || undefined);
                amounts.forEach((nodes) => nodes.forEach((node, i) => {
                    node.textContent = format.format(values[i]);
                }));
            }
            meter.hidden = config.counter !== '1';
            meter.textContent = config.count
                .replace('%1', new Intl.NumberFormat().format(keys.size))
                .replace('%2', new Intl.NumberFormat().format(Math.max(config.total, keys.size)));
            if (!active) {
                status.textContent = '';
            }
            [previous, next].forEach((anchor) => anchor.setAttribute('aria-disabled', String(!!fetching)));
            loader.hidden = !fetching;
            list.setAttribute('aria-busy', String(!!fetching));
            if (intersection) {
                intersection.disconnect();
                if (active && !paused && !fetching && !restoring && !stalled && remaining()
                    && range.last < config.last && autoMode()) {
                    intersection.observe(sentinel);
                }
            }
        }

        async function load(direction, trigger) {
            const page = direction === 'previous' ? range.first - 1 : range.last + 1;
            if (fetching || paused || destroyed || stalled || page < 1 || page > config.last || !remaining()) {
                return false;
            }
            const url = pageUrl(href, config.pageKey, page);
            const controller = new AbortController();
            automaticRequest = trigger === 'automatic' ? controller : null;
            fetching = controller;
            status.classList.remove('kk-scroll__sr-only');
            status.textContent = config.loading;
            update();
            send('scroll-before', {direction, page, path: url.pathname});
            try {
                const response = await window.fetch(url.href, {
                    credentials: 'same-origin', redirect: 'error', headers: {Accept: 'text/html'}, signal: controller.signal
                });
                const target = new URL(response.url || url.href);
                if (!response.ok || !sameListing(target.href, url.href, config.pageKey) ||
                    (Number(target.searchParams.get(config.pageKey)) || 1) !== page ||
                    !response.headers.get('Content-Type')?.includes('text/html')) {
                    throw new Error('Unexpected product listing');
                }
                const source = await response.text();
                const incoming = new DOMParser().parseFromString(source, 'text/html');
                const incomingDetails = readMarker(incoming.querySelector(markerSelector)?.dataset);
                const containers = incoming.querySelectorAll(listSelector);
                if (destroyed || controller.signal.aborted || fetching !== controller) {
                    return false;
                }
                if (incoming.documentElement.lang !== document.documentElement.lang || containers.length !== 1
                    || !incomingDetails || incomingDetails.current !== page) {
                    throw new Error('Unexpected product listing');
                }

                const fragment = window.KramKitListing.prepareScrollProducts(containers[0], url.href, luma);
                const fresh = uniqueCards([...fragment.list.children], keys, url.href);
                if (!fresh.size) throw new Error('Page contains no additional products');
                const cards = [...fresh.values()];
                const before = direction === 'previous' ? list.firstElementChild : null;
                const originalTop = before?.getBoundingClientRect().top;
                let pageMarker;
                let entered = false;
                await fragment.mount(cards, () => {
                    if (destroyed || controller.signal.aborted || fetching !== controller) {
                        return;
                    }
                    entered = true;
                    const products = document.createDocumentFragment();
                    products.append(...cards);
                    pageMarker = mark(page, before);
                    if (before) {
                        before.before(products);
                    } else {
                        list.append(products);
                    }
                });
                if (!entered || destroyed) {
                    return false;
                }
                fresh.forEach((_card, key) => keys.add(key));
                range[direction === 'previous' ? 'first' : 'last'] = page;
                config.last = incomingDetails.last;
                config.total = incomingDetails.total;
                manual += trigger === 'manual' && direction === 'next' ? 1 : 0;
                auto += trigger === 'automatic' ? 1 : 0;
                if (before && trigger !== 'restore') {
                    window.scrollBy(0, before.getBoundingClientRect().top - originalTop);
                }
                if (trigger === 'manual' && (pageMarker || cards[0])) {
                    const focus = pageMarker || cards[0];
                    focus.tabIndex = -1;
                    focus.focus({preventScroll: true});
                }
                meter.textContent = config.count
                    .replace('%1', new Intl.NumberFormat().format(keys.size))
                    .replace('%2', new Intl.NumberFormat().format(Math.max(config.total, keys.size)));
                status.textContent = meter.hidden || info.hidden ? meter.textContent : '';
                status.classList.add('kk-scroll__sr-only');
                writeHistory();
                send('scroll-updated', {direction, page, firstPage: range.first, lastPage: range.last,
                    loaded: keys.size, total: config.total, path: url.pathname});
                return true;
            } catch (error) {
                if (!destroyed && !controller.signal.aborted) {
                    stalled = true;
                    status.classList.remove('kk-scroll__sr-only');
                    status.textContent = config.error;
                    (direction === 'previous' ? previous : next).textContent = config.openPage;
                }
                return false;
            } finally {
                if (!destroyed && fetching === controller) {
                    if (automaticRequest === controller) automaticRequest = null;
                    fetching = null;
                    update();
                }
            }
        }

        function click(event, direction) {
            if (event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey
                || mode() === 'off' || stalled || !remaining()) {
                return;
            }
            event.preventDefault();
            if (!fetching && !restoring) {
                void load(direction, 'manual');
            }
        }

        function resize() {
            if (wasActive && mode() === 'off') {
                fetching?.abort();
            }
            wasActive = mode() !== 'off';
            update();
        }

        function saveAfterScroll() {
            window.clearTimeout(scrollTimer);
            if (!paused && !restoring) {
                scrollTimer = window.setTimeout(writeHistory, 160);
            }
        }

        async function restore(record) {
            if (!record || mode() === 'off') {
                return;
            }
            restoring = true;
            while (!destroyed && range.first > record.first && await load('previous', 'restore')) { /* previous pages */ }
            while (!destroyed && range.last < record.last && await load('next', 'restore')) { /* next pages */ }
            restoring = false;
            manual = Number.isSafeInteger(record.manual) ? Math.max(0, record.manual) : 0;
            auto = Number.isSafeInteger(record.auto) ? Math.max(0, record.auto) : 0;
            if (!destroyed && Number.isFinite(record.y) && record.y >= 0) {
                window.requestAnimationFrame(() => window.scrollTo(0, record.y));
            }
            update();
        }

        footer?.addEventListener('focusin', pauseAtFooter);
        footer?.addEventListener('pointerdown', pauseAtFooter);
        previous.addEventListener('click', (event) => click(event, 'previous'));
        next.addEventListener('click', (event) => click(event, 'next'));
        top.addEventListener('click', () => {
            list.tabIndex = -1;
            list.focus({preventScroll: true});
            list.scrollIntoView({block: 'start'});
        });
        mobile.addEventListener('change', resize);
        window.addEventListener('scroll', saveAfterScroll, {passive: true});
        if ('IntersectionObserver' in window) {
            intersection = new IntersectionObserver((entries) => {
                if (footer && footer.getBoundingClientRect().top < window.innerHeight) {
                    pauseAtFooter();
                    return;
                }
                if (entries.some((entry) => entry.isIntersecting) && autoMode() && !restoring) {
                    void load('next', 'automatic');
                }
            }, {rootMargin: '150px 0px'});
        }
        mark(config.current, list.firstElementChild);
        const saved = restoreRange(window.history.state?.kkScroll, href, config.current, config.last, pageLimit);
        update();
        void restore(saved);
        return {
            save: writeHistory,
            pending() {
                paused = true;
                fetching?.abort();
                update();
            },
            resume() {
                paused = false;
                update();
            },
            destroy() {
                fetching?.abort();
                destroyed = true;
                intersection?.disconnect();
                footer?.removeEventListener('focusin', pauseAtFooter);
                footer?.removeEventListener('pointerdown', pauseAtFooter);
                mobile.removeEventListener('change', resize);
                window.removeEventListener('scroll', saveAfterScroll);
                window.clearTimeout(scrollTimer);
                prevBox.remove();
                nextBox.remove();
                sentinel.remove();
                markerNodes.forEach((marker) => marker.remove());
            }
        };
    }

    function init() {
        const marker = document.querySelector(markerSelector);
        if (!marker || !window.KramKitListing || !window.fetch || !window.AbortController || !window.DOMParser) {
            return;
        }
        let scroll = mount(marker.dataset);
        document.addEventListener('kramkit:listing-before', (event) => {
            if (event.detail.operation !== 'draft') {
                scroll?.save();
                scroll?.pending();
            }
        });
        document.addEventListener('kramkit:listing-updated', (event) => {
            scroll?.destroy();
            scroll = mount(event.detail.scroll);
        });
        document.addEventListener('kramkit:listing-settled', () => scroll?.resume());
        window.addEventListener('pagehide', () => scroll?.save());
        document.addEventListener('click', (event) => {
            if (event.target.closest?.('a.product-item-link, a.product-item-photo')) {
                scroll?.save();
            }
        }, true);
    }

    if (typeof module !== 'undefined' && module.exports) {
        module.exports = {pageUrl, sameListing, automatic, uniqueCards, readMarker, restoreRange, visibleRange};
    } else if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init, {once: true});
    } else {
        init();
    }
}());
