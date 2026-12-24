(function () {
    'use strict';

    const markerSelector = '[data-kk-navigation]';
    const filterSelector = '.sidebar-main #layered-filter-block, .sidebar-main [x-data="initLayeredNavigation"]';
    const topSelector = '[data-kk-top-filters]';
    const filterLinks = '[data-kk-link], [data-kk-group-link], .filter-options-content a, .filter-current a, .filter-actions a';
    const listingNodes = '#product-list, .toolbar-products, .products.wrapper, .message.empty, .message.notice, .search.results';
    const toolbarSelect = 'select[data-role="sorter"], select[data-role="limiter"], select.limiter-options';
    const toolbarControl = '[data-role="mode-switcher"], [data-role="direction-switcher"], .sorter-action';
    const formatParameter = 'kk_format';
    const listingFormat = formatParameter + '=listing';
    const lumaModules = new Set(['accordion', 'collapsible', 'catalogAddToCart', 'priceBox',
        'Magento_Swatches/js/swatch-renderer']);
    const navUrlAttributes = ['href', 'xlink:href', 'src', 'action', 'formaction', 'poster'];
    const unsupportedNodes = 'iframe, frame, object, embed, base, link, meta, template, foreignObject';
    const themeScripts = /function\s+(initToolbar_[a-zA-Z0-9_]+)\s*\(\s*\)[\s\S]*?options:\s*(\{"productListToolbarForm":\{[^\n]*?\}\})\.productListToolbarForm/;
    const alpineComponentScript = /^\s*function\s+(initProductItemImage|initPriceBox|initWishlist|initCompareOnProductList|initToolbar)\s*\(/;
    const emptyLumaFilter = /^\s*require\(\s*\[\s*'jquery'\s*\],\s*function\s*\(\$\)\s*\{\s*\$\('#layered-filter-block'\)\.addClass\('filter-no-options'\);\s*\}\);\s*$/;

    function sameOriginUrl(value, base) {
        try {
            const url = new URL(value, base);
            const current = new URL(base);
            return /^https?:$/.test(url.protocol) && url.origin === current.origin &&
                !url.username && !url.password ? url : null;
        } catch (error) {
            return null;
        }
    }

    function canonicalUrl(value, base) {
        const sameOrigin = sameOriginUrl(value, base);
        if (sameOrigin || !/^https:\/\/[^/\\\s]/i.test(value)) return sameOrigin;
        try {
            const url = new URL(value);
            return !url.username && !url.password ? url : null;
        } catch (error) {
            return null;
        }
    }

    function listingPath(pathname) {
        return pathname.replace(/\/$/, '').replace(/\/catalogsearch\/result\/index$/, '/catalogsearch/result');
    }

    function listingUrl(value, base, friendly = '') {
        const url = sameOriginUrl(value, base);
        if (!url || url.hash || url.searchParams.has(formatParameter)) return null;
        const path = listingPath(url.pathname);
        const current = listingPath(new URL(base).pathname);
        if (path === current) return url;
        if (!/^[a-z][a-z0-9-]{0,31}$/.test(friendly)) return null;
        const root = (name) => {
            const pivot = name.lastIndexOf('/' + friendly + '/');
            if (pivot < 1) return name;
            const suffix = name.slice(pivot + friendly.length + 2);
            if (/%(?:2f|5c|00)/i.test(suffix) || suffix.includes('//') || !suffix) return null;
            return name.slice(0, pivot);
        };
        return root(path) && root(path) === root(current) ? url : null;
    }

    function listingResponseUrl(value, base, friendly) {
        const url = sameOriginUrl(value, base);
        if (!url) return null;
        const query = url.search;
        // Fetch rejects redirects, so an echoed selector is the exact final field we appended.
        if (query === '?' + listingFormat || query.endsWith('&' + listingFormat)) {
            url.search = query.slice(0, -listingFormat.length - 1);
        }
        return listingUrl(url.href, base, friendly);
    }

    function sameSelection(first, second) {
        const left = new URL(first.href);
        const right = new URL(second.href);
        left.pathname = listingPath(left.pathname);
        right.pathname = listingPath(right.pathname);
        left.searchParams.sort();
        right.searchParams.sort();
        return left.href === right.href;
    }

    function filterUrl(link, shown, pending, page) {
        const target = new URL(link.href);
        target.searchParams.delete(page);
        if (sameSelection(shown, pending) || link.closest('.filter-actions')) {
            return target;
        }
        const result = new URL(pending.href);
        const keys = new Set([...shown.searchParams.keys(), ...target.searchParams.keys()]);
        const facet = link.closest('.kk-facet--multiple');
        keys.forEach((key) => {
            const before = shown.searchParams.getAll(key);
            const after = target.searchParams.getAll(key);
            if (JSON.stringify(before) === JSON.stringify(after)) {
                return;
            }
            result.searchParams.delete(key);
            const members = link.dataset.kkGroupLink?.split(',') || [link.dataset.kkValue];
            if (facet && facet.dataset.kkCode === key && members.every(Boolean)) {
                const values = new Set((pending.searchParams.get(key) || '').split(',').filter(Boolean));
                const remove = members.every((value) => values.has(value));
                members.forEach((value) => remove ? values.delete(value) : values.add(value));
                if (values.size) {
                    result.searchParams.set(key, [...values].sort((a, b) => Number(a) - Number(b)).join(','));
                }
            } else {
                after.forEach((value) => result.searchParams.append(key, value));
            }
        });
        result.searchParams.delete(page);
        return result;
    }

    function toolbarUrl(url, options, parameter, value, luma) {
        const next = new URL(url.href);
        const params = next.searchParams;
        const page = options.page || 'p';
        const currentPage = Number(params.get(page)) || 1;
        const key = options[parameter];
        if (parameter === 'limit' && currentPage > 1 && Number(value) > 0) {
            const currentLimit = Number(params.get(key) || options.limitDefault);
            const newPage = Math.floor(currentLimit * (currentPage - 1) / Number(value)) + 1;
            if (newPage > 1) {
                params.set(page, newPage);
            } else {
                params.delete(page);
            }
        }
        if (parameter === 'mode' && luma) {
            params.delete(page);
        }
        if (String(value) === String(options[parameter + 'Default'])) {
            params.delete(key);
        } else {
            params.set(key, value);
        }
        return next;
    }

    function readToolbar(root, luma, base, friendly = '') {
        const toolbar = root.querySelector('.toolbar-products');
        if (!toolbar) {
            return null;
        }
        let options;
        if (luma) {
            const declaration = toolbar.getAttribute('data-mage-init');
            options = declaration && JSON.parse(declaration).productListToolbarForm;
            if (!options && root.ownerDocument === document && window.jQuery) {
                const widget = window.jQuery(toolbar).data('mage-productListToolbarForm');
                options = widget && widget.options;
            }
        } else if (toolbar.getAttribute('x-data') === 'initToolbar') {
            // The CSP theme passes options as escaped JSON instead of an inline factory.
            options = validateJson(JSON.parse(toolbar.getAttribute('data-options')))?.productListToolbarForm;
        } else {
            const name = (toolbar.getAttribute('x-data') || '').replace(/\(\)$/, '');
            for (const script of root.querySelectorAll('script:not([src])')) {
                const match = themeScripts.exec(script.textContent);
                if (match && match[1] === name) {
                    options = JSON.parse(match[2]).productListToolbarForm;
                    break;
                }
            }
        }
        if (!options || options.post || !listingUrl(options.url, base, friendly) ||
            !['mode', 'direction', 'order', 'limit'].every((key) =>
                typeof options[key] === 'string' && /^[\w-]+$/.test(options[key]) &&
                ['string', 'number'].includes(typeof options[key + 'Default']))) {
            throw new Error('Unsupported catalogue toolbar');
        }
        return options;
    }

    function candidates(root) {
        return [...root.children].filter((node) => node.matches(listingNodes));
    }

    function resultCount(doc, main) {
        const marker = doc.querySelector(markerSelector);
        const amount = main.querySelector('.toolbar-amount');
        const numbers = amount && amount.querySelectorAll('.toolbar-number');
        const value = marker?.getAttribute('data-total') || numbers?.[numbers.length - 1]?.textContent.trim();
        if (typeof value === 'string' && /^\d+$/.test(value)) {
            return Number(value);
        }
        const products = main.querySelector('.products.wrapper');
        if (products) {
            return products.querySelectorAll('.product-item').length;
        }
        return 0;
    }

    function validateJson(value) {
        if (value && typeof value === 'object') {
            Object.keys(value).forEach((key) => {
                if (['__proto__', 'prototype', 'constructor', 'mixins'].includes(key)) {
                    throw new Error('Unsupported widget option');
                }
                validateJson(value[key]);
            });
        }
        return value;
    }

    function safeAlpine(name, value) {
        const fixed = {
            'x-data': /^(?:|initLayeredNavigation|initProductItemImage|(?:initPriceBox|initWishlist|initCompareOnProductList)(?:\(\))?)$/,
            'x-bind': /^eventListeners$/,
            'x-ref': /^LayeredNavigationMobileToggleIcon$/,
            'x-defer': /^intersect$/,
            '@click': /^toggleBlockOpen$/,
            '@click.prevent': /^(?:addToWishlist|addToCompare)(?:\(\d+\))?$/,
            ':disabled': /^isNotMobile$/,
            ':aria-expanded': /^blockOpen$/,
            ':data-open': /^blockOpen$/,
            'x-id': /^htmlPriceIdGroup$|^\['(?:product|old)\\u002Dprice\\u002D\d+'\]$/,
            ':id': /^htmlPriceId$|^\$id\('(?:product|old)\\u002Dprice\\u002D\d+'\)$/
        };
        return fixed[name]?.test(value) ||
            (/^@update-gallery-\d+\.window$/.test(name) && value === 'updateImage') ||
            (/^@update-prices-\d+\.window$/.test(name) && ['updatePrice', 'updatePrice($event.detail);'].includes(value));
    }

    function readWidgetConfig(value, inToolbar) {
        const config = validateJson(JSON.parse(value));
        if (!config || Array.isArray(config) || typeof config !== 'object') {
            throw new Error('Invalid widget declaration');
        }
        if (inToolbar) {
            delete config.productListToolbarForm;
        }
        if (Object.keys(config).some((name) => !lumaModules.has(name))) {
            throw new Error('Unsupported widget');
        }
        return config;
    }

    function importWidgets(scope) {
        scope.querySelectorAll('script[type="text/x-magento-init"]').forEach((script) => {
            const declarations = validateJson(JSON.parse(script.textContent));
            Object.entries(declarations).forEach(([selector, config]) => {
                if (selector === 'body' && Object.keys(config).every((name) => ['addToWishlist', 'requireCookie'].includes(name))) {
                    return;
                }
                if (!/^\[data-role=swatch-option-\d+\]$|^\[data-role=priceBox\]\[data-price-box=product-id-\d+\]$/.test(selector)) {
                    throw new Error('Unsupported widget target');
                }
                const target = scope.querySelector(selector);
                if (!target || target.hasAttribute('data-mage-init')) {
                    throw new Error('Invalid widget target');
                }
                target.setAttribute('data-mage-init', JSON.stringify(config));
            });
        });
    }

    function prepareFragment(node, base, luma, widgets) {
        const copy = node.cloneNode(true);
        if (luma) {
            importWidgets(copy);
        }
        copy.querySelectorAll('script').forEach((script) => {
            if (luma && copy.id === 'layered-filter-block' && !script.src && emptyLumaFilter.test(script.textContent)) {
                copy.classList.add('filter-no-options');
                script.remove();
                return;
            }
            if (script.src || (!luma && !themeScripts.test(script.textContent) && !alpineComponentScript.test(script.textContent)) ||
                (luma && script.type !== 'text/x-magento-init')) {
                throw new Error('Unsupported listing script');
            }
            script.remove();
        });
        if (copy.querySelector(unsupportedNodes)) {
            throw new Error('Unsupported listing element');
        }
        [copy, ...copy.querySelectorAll('*')].forEach((element) => {
            const toolbar = element.closest('.toolbar-products');
            [...element.attributes].forEach(({name, value}) => {
                if (/^on/i.test(name) || ['srcdoc', 'data-bind'].includes(name)) {
                    throw new Error('Unsupported listing behavior');
                }
                if (/^(?:x-|@|:)/.test(name)) {
                    if (toolbar && (name === 'x-data' || name === '@change' || name === '@click.prevent')) {
                        element.removeAttribute(name);
                    } else if (luma || !safeAlpine(name, value)) {
                        throw new Error('Unsupported Alpine behavior');
                    } else if (name === 'x-data' && value && typeof window[value.replace(/\(\)$/, '')] !== 'function') {
                        throw new Error('Alpine component unavailable');
                    }
                }
                if (navUrlAttributes.includes(name)) {
                    const url = new URL(value, base);
                    if (!/^https?:$/.test(url.protocol) ||
                        (['action', 'formaction'].includes(name) && !sameOriginUrl(value, base))) {
                        throw new Error('Unsupported listing URL');
                    }
                    element.setAttribute(name, value.startsWith('#') ? value : url.href);
                }
                if (name === 'data-mage-init') {
                    if (!luma) {
                        throw new Error('Unexpected Magento widget');
                    }
                    widgets.push([element, readWidgetConfig(value, !!toolbar)]);
                    element.removeAttribute(name);
                }
                if (name === 'data-post') {
                    const post = validateJson(JSON.parse(value));
                    if (!post.action || !sameOriginUrl(post.action, base)) {
                        throw new Error('Unsupported post URL');
                    }
                }
            });
        });
        return copy;
    }

    function listingEvent(name, detail) {
        document.dispatchEvent(new CustomEvent('kramkit:' + name, {detail: Object.freeze(detail)}));
    }

    function prepareScrollProducts(node, base, luma) {
        const widgets = [];
        const list = prepareFragment(node, base, luma, widgets);
        return {
            list,
            mount(cards, change) {
                if (luma) {
                    return new Promise((resolve, reject) => {
                        if (typeof window.require !== 'function') {
                            reject(new Error('Magento widgets unavailable'));
                            return;
                        }
                        let timedOut = false;
                        const timer = window.setTimeout(() => {
                            timedOut = true;
                            reject(new Error('Magento widgets timed out'));
                        }, 5000);
                        window.require(['mage/apply/main', 'jquery'], (mage) => {
                            window.clearTimeout(timer);
                            if (timedOut) {
                                return;
                            }
                            try {
                                change();
                                widgets.forEach(([target, config]) => {
                                    if (target.isConnected) {
                                        Object.entries(config).forEach(([name, options]) => mage.applyFor(target, options, name));
                                    }
                                });
                                resolve();
                            } catch (error) {
                                reject(error);
                            }
                        }, (error) => {
                            window.clearTimeout(timer);
                            reject(error);
                        });
                    });
                }
                if (!window.Alpine?.mutateDom || !window.Alpine?.initTree) {
                    return Promise.reject(new Error('Hyvä components unavailable'));
                }
                window.Alpine.mutateDom(() => {
                    change();
                    cards.forEach((card) => window.Alpine.initTree(card));
                });
                return Promise.resolve();
            }
        };
    }

    function setHyvaPanel(shell, open) {
        const panel = shell.querySelector('#filters-content');
        const button = shell.querySelector('#filters-heading button[aria-controls="filters-content"]');
        if (!panel || !button) return;
        const state = window.Alpine?.$data?.(shell);
        if (typeof state?.blockOpen === 'boolean' && state.blockOpen !== open) state.blockOpen = open;
        panel.setAttribute('data-open', String(open));
        button.setAttribute('aria-expanded', String(open));
    }

    // Preserve native Alpine behavior. Only supply the mobile toggle if registration failed.
    function bindHyvaPanel() {
        const shell = document.querySelector('[x-data="initLayeredNavigation"]');
        const button = shell?.querySelector('#filters-heading button[aria-controls="filters-content"]');
        const panel = shell?.querySelector('#filters-content');
        if (!button || !panel || typeof window.Alpine?.$data?.(shell)?.toggleBlockOpen === 'function') return;
        const mobile = window.matchMedia('(max-width: 767px)');
        const sync = () => {
            const icon = button.querySelector('[x-ref="LayeredNavigationMobileToggleIcon"]');
            const narrow = icon ? getComputedStyle(icon).display !== 'none' : mobile.matches;
            if (button.disabled === narrow) button.disabled = !narrow;
            setHyvaPanel(shell, panel.getAttribute('data-open') === 'true');
        };
        sync();
        window.addEventListener('resize', sync, {passive: true});
        button.addEventListener('click', (event) => {
            if (button.disabled) return;
            event.stopImmediatePropagation();
            setHyvaPanel(shell, panel.getAttribute('data-open') !== 'true');
        }, true);
    }

    // Prepare every replacement before committing an AJAX response. Never evaluate markup from a CMS block.
    function pageChanges(doc, base, main, luma, widgets) {
        const changes = [];
        const selectors = [
            'main h1.page-title', '.breadcrumbs', '.category-view', '.kk-brand-header',
            '[data-kk-page-content="top"]', '[data-kk-page-content="bottom"]',
            '[data-kk-page-content="description"]', '[data-kk-page-content="image"]',
            '[data-kk-page-content="top-block"]'
        ];
        selectors.forEach((selector) => {
            const lookup = (root) => [...root.querySelectorAll(selector)].find((node) =>
                !selector.startsWith('[data-kk-page-content') || !node.closest('.category-view'));
            const old = lookup(document);
            const next = lookup(doc);
            if (old?.isEqualNode(next || null) || (!old && !next)) return;
            const copy = next && prepareFragment(next, base, luma, widgets);
            changes.push(() => {
                if (old) {
                    if (!luma) window.Alpine?.destroyTree?.(old);
                    if (copy) old.replaceWith(copy);
                    else old.remove();
                } else if (selector === '.category-view') {
                    (main.closest('.columns') || main).before(copy);
                } else if (next.dataset.kkPageContent === 'bottom') {
                    main.append(copy);
                } else {
                    main.prepend(copy);
                }
                if (!luma && copy) window.Alpine?.initTree?.(copy);
            });
        });
        for (const name of ['description', 'keywords', 'robots']) {
            const selector = 'meta[name="' + name + '" i]';
            const content = doc.head.querySelector(selector)?.getAttribute('content');
            changes.push(() => {
                document.head.querySelectorAll(selector).forEach((node) => node.remove());
                if (content != null) {
                    const meta = document.createElement('meta');
                    meta.name = name;
                    meta.content = content;
                    document.head.append(meta);
                }
            });
        }
        for (const rel of ['canonical', 'prev', 'next']) {
            const selector = 'link[rel="' + rel + '"]';
            const raw = doc.head.querySelector(selector)?.getAttribute('href');
            const target = raw && (rel === 'canonical' ? canonicalUrl(raw, base) : sameOriginUrl(raw, base));
            if (raw && !target) throw new Error('Unexpected listing link');
            changes.push(() => {
                document.head.querySelectorAll(selector).forEach((node) => node.remove());
                if (target) {
                    const link = document.createElement('link');
                    link.rel = rel;
                    link.href = target.href;
                    document.head.append(link);
                }
            });
        }
        // Retain the live switcher widgets. Only their server-generated destinations change.
        for (const selector of ['.switcher-currency', '.switcher-store', '.switcher-language',
            '#store-switcher', '#currency-switcher', '#language-switcher']) {
            const find = (root) => root.querySelectorAll(selector + ' a');
            const incoming = find(doc);
            const current = find(document);
            if (current.length !== incoming.length) continue;
            current.forEach((node, index) => {
                const source = incoming[index];
                for (const attr of ['data-post', 'href']) {
                    const raw = source.getAttribute(attr);
                    if (!raw || raw === node.getAttribute(attr)) continue;
                    const post = attr === 'data-post' && validateJson(JSON.parse(raw));
                    const url = sameOriginUrl(post ? post.action : raw, base);
                    if (!url) throw new Error('Unexpected switcher destination');
                    changes.push(() => {
                        node.setAttribute(attr, raw);
                        if (post && luma) window.jQuery(node).removeData('post');
                    });
                }
            });
        }
        return () => changes.forEach((commit) => commit());
    }

    function replaceTree(tree, counts) {
        const prior = document.querySelector('[data-kk-category-tree]');
        const oldCounts = document.querySelector('[data-kk-category-counts]');
        const presentation = window.KramKitPresentation;
        if (prior && prior !== tree) {
            presentation?.disposeFlyout?.(prior);
            if (tree) prior.replaceWith(tree);
            else prior.remove();
        }
        if (oldCounts !== counts) {
            oldCounts?.remove();
            if (counts) document.body.append(counts);
        }
        if (tree && tree !== prior && tree.dataset.kkCategoryTree === 'flyout') presentation?.flyout?.(tree);
        presentation?.hydrateCounts?.();
    }

    // Only OR filters with an active selection can broaden the listing. Use the
    // URLs and availability Magento has already calculated for these options.
    function alternatives(main, marker, friendly) {
        main.querySelector('.kk-alternatives')?.remove();
        if (marker.dataset.total !== '0' || !marker.dataset.widenLabel || !marker.dataset.addLabel) return;
        const panel = document.createElement('section');
        panel.className = 'kk-alternatives';
        const title = document.createElement('h2');
        title.textContent = marker.dataset.widenLabel;
        panel.append(title);
        const seen = new Set();
        const current = new URL(window.location.href);
        const choices = document.createElement('div');
        for (const facet of document.querySelectorAll('.kk-facet[data-kk-widen]')) {
            const {kkWiden, kkCode} = facet.dataset;
            if (!kkWiden || !kkCode || seen.has(kkCode)) continue;
            const options = facet.querySelectorAll('[data-kk-option][data-kk-selected="0"]');
            let best;
            for (const row of options) {
                const link = row.querySelector('a[data-kk-link]');
                const name = row.dataset.kkLabel;
                if (!link || !name || !link.getAttribute('href')) continue;
                const count = row.querySelector('.kk-facet__count')?.textContent.trim();
                const score = count === undefined ? 1 : Number(count);
                if (!Number.isSafeInteger(score) || score <= 0 || (best && best.score >= score)) continue;
                const url = listingUrl(link.href, window.location.href, friendly);
                if (!url || sameSelection(url, current)) continue;
                best = {name, url, count, score};
                if (count === undefined) break;
            }
            if (!best) continue;
            const item = document.createElement('a');
            item.href = best.url.href;
            item.rel = 'nofollow';
            const attribute = document.createElement('small');
            attribute.textContent = kkWiden;
            item.append(attribute, ' ', marker.dataset.addLabel.replace('%1', () => best.name));
            if (best.count) item.append(' (' + best.count + ')');
            choices.append(item);
            seen.add(kkCode);
            if (seen.size === 3) break;
        }
        if (seen.size) {
            panel.append(choices);
            main.prepend(panel);
        }
    }

    function start(marker) {
        const friendly = marker.dataset.kkFriendly || '';
        let appliedTree = document.querySelector('[data-kk-category-tree]');
        let appliedCounts = document.querySelector('[data-kk-category-counts]');
        const queued = [];

        const main = document.querySelector('.column.main');
        if (main) alternatives(main, marker, friendly);
        const side = document.querySelector('.sidebar-main');
        let topFilter = document.querySelector(topSelector);
        const luma = !window.hyva && !document.querySelector('#product-list') && !document.querySelector('[x-data="initLayeredNavigation"]');
        if (!main || (!side && !topFilter) || !window.fetch || !window.AbortController || !window.DOMParser ||
            [marker.dataset.mode, marker.dataset.mobileMode].every((mode) => !['instant', 'apply'].includes(mode))) {
            return;
        }
        const initial = candidates(main);
        if (!initial.length) {
            return;
        }
        let applied = new URL(window.location.href);
        if (applied.searchParams.has(formatParameter)) return;
        let shown = applied;
        let draft = null;
        // Hold one validated preview only for its own Apply action. Never persist it or share it across tabs.
        const previewLifetime = 8000;
        let prepared = null;
        let previewVersion = 0;
        function discardPreview() {
            if (prepared) window.clearTimeout(prepared.timer);
            prepared = null;
            previewVersion++;
        }
        document.addEventListener('visibilitychange', discardPreview);
        document.addEventListener('submit', discardPreview, true);
        for (const event of ['pagehide', 'storage', 'private-content-loaded', 'reload-customer-section-data']) {
            window.addEventListener(event, discardPreview);
        }

        let pending = null;
        let listing = initial;
        let filter = document.querySelector(filterSelector);
        // Keep the live Alpine parent, bound toggle and mobile breakpoint listener across requests.
        const hyvaPanel = !luma && filter?.querySelector('#filters-content');
        const hyvaShell = hyvaPanel ? filter : null;
        function filterBody(root) {
            if (!hyvaShell || !root) return root;
            const content = root.querySelector('#filters-content');
            if (!content) throw new Error('Unexpected Hyva filter markup');
            const body = document.createElement('div');
            body.className = 'kk-navigation__body';
            body.append(...content.childNodes);
            return body;
        }
        if (hyvaShell) {
            filter = filterBody(hyvaShell);
            hyvaPanel.append(filter);
        }
        let appliedFilter = filter;
        let appliedTop = topFilter;
        let toolbarOptions;
        let total = resultCount(document, main);
        let request;
        let page = 'p';
        let mageApply;
        const mobile = window.matchMedia('(max-width: 767px)');
        const listingEnd = document.createComment('Product listing');
        initial[initial.length - 1].after(listingEnd);
        const topEnd = document.createComment('Top product filters');
        topFilter?.after(topEnd);
        const filterEnd = document.createComment('Product filters');
        if (filter) {
            filter.after(filterEnd);
        } else {
            (side || main).prepend(filterEnd);
        }

        const label = (key, fallback) => marker.dataset[key + 'Label'] || fallback;
        const element = (tag, className, content) => {
            const node = document.createElement(tag);
            node.className = className;
            node.textContent = content || '';
            return node;
        };
        const countLabel = (count) => label('results', 'Matching products: %1').replace(/%1|\{count\}/g, new Intl.NumberFormat().format(count));
        const mode = () => (mobile.matches ? marker.dataset.mobileMode : marker.dataset.mode) || marker.dataset.mode;
        const actions = element('div', 'kk-navigation__actions');
        const apply = element('button', 'action primary btn btn-primary kk-navigation__commit', label('apply', 'Update products'));
        const cancel = element('button', 'action secondary btn btn-secondary kk-navigation__discard', label('cancel', 'Discard changes'));
        const preview = element('div', 'kk-navigation__count');
        const status = element('div', 'kk-navigation__status');
        const message = element('span', 'kk-navigation__message');
        const fallback = element('a', 'kk-navigation__fallback', label('fallback', 'Open results page'));
        apply.type = cancel.type = 'button';
        message.setAttribute('role', 'status');
        message.setAttribute('aria-atomic', 'true');
        fallback.hidden = true;
        status.append(message, fallback);
        if (!main.hasAttribute('tabindex')) {
            main.tabIndex = -1;
        }
        listing[0].before(status);
        const controls = element('div', 'kk-navigation__buttons');
        controls.append(apply, cancel);
        actions.append(preview, controls);
        cancel.disabled = true;
        apply.disabled = true;
        actions.hidden = true;
        const topActions = topActionsFor(actions, topFilter);

        function topActionsFor(container, panel) {
            if (!panel) {
                return null;
            }
            const wrapper = container.cloneNode(true);
            return {
                wrapper,
                count: wrapper.querySelector('.kk-navigation__count'),
                apply: wrapper.querySelector('.kk-navigation__commit'),
                cancel: wrapper.querySelector('.kk-navigation__discard')
            };
        }

        function updatePreview(content) {
            preview.textContent = content;
            if (topActions) {
                topActions.count.textContent = content;
            }
        }

        function mountActions() {
            if (filter) {
                // Luma moves the page offscreen while its mobile drawer is open.
                const drawer = luma && mobile.matches && filter.querySelector('.filter-options');
                (drawer || filter.querySelector('.filter-content') || filter).append(actions);
            } else {
                filterEnd.before(actions);
            }
            const suggestions = main.querySelector('.kk-alternatives');
            if (suggestions) suggestions.hidden = !!draft;
            actions.hidden = mode() !== 'apply' || (!filter && (!draft || !!topFilter));
            if (topFilter && topActions) {
                const panel = topFilter.querySelector('.kk-top-filters__panel') || topFilter;
                panel.append(topActions.wrapper);
                topFilter.toggleAttribute('hidden', topFilter.dataset.kkPlacement === 'sidebar' ||
                    (!topFilter.querySelector('.kk-top-filters__group, .filter-current') && !draft));
                topActions.wrapper.hidden = mode() !== 'apply' || topFilter.dataset.kkPlacement === 'sidebar';
            }
        }

        function busy(active, onlyFilters) {
            main.toggleAttribute('data-kk-loading', active && !onlyFilters);
            listing.forEach((node) => node.setAttribute('aria-busy', String(active && !onlyFilters)));
            side?.setAttribute('aria-busy', String(active));
            topFilter?.setAttribute('aria-busy', String(active));
            apply.disabled = active || !draft;
            cancel.disabled = !draft;
            if (topActions) {
                topActions.apply.disabled = apply.disabled;
                topActions.cancel.disabled = cancel.disabled;
            }
        }

        function widgetInit(widgets, open, nextFilter) {
            if (luma) {
                document.body.classList.toggle('filter-active', !!nextFilter && open);
                widgets.forEach(([node, config]) => {
                    if (node === nextFilter && config.collapsible) {
                        config.collapsible.active = open;
                    }
                    Object.entries(config).forEach(([name, options]) => mageApply.applyFor(node, options, name));
                });
            } else if (hyvaShell) {
                setHyvaPanel(hyvaShell, open);
            } else if (open && nextFilter && window.Alpine?.$data) {
                window.Alpine.$data(nextFilter).blockOpen = true;
            }
        }

        function setFilters(next, nextTop, discard) {
            const previous = filter;
            if (previous !== next) {
                if (next) {
                    filterEnd.before(next);
                }
                previous?.remove();
                if (luma && discard && previous) {
                    window.jQuery(previous).remove();
                }
            }
            filter = next;
            if (hyvaShell) hyvaShell.hidden = !filter && !draft;
            if (topFilter !== nextTop) {
                if (nextTop) {
                    topEnd.before(nextTop);
                }
                topFilter?.remove();
                topFilter = nextTop;
            }
            mountActions();
        }

        function mutate(callback) {
            if (luma || !window.Alpine?.mutateDom) {
                callback();
            } else {
                window.Alpine.mutateDom(callback);
            }
        }

        function filterOpen() {
            return luma ? document.body.classList.contains('filter-active') :
                (hyvaPanel || filter?.querySelector('.filter-content'))?.getAttribute('data-open') === 'true';
        }

        function cancelDraft(moveFocus, fromTop) {
            discardPreview();
            if (!draft) {
                return;
            }
            queued.length = 0;
            request?.abort();
            request = null;
            pending = null;
            draft = null;
            shown = applied;
            replaceTree(appliedTree, appliedCounts);
            if (filter !== appliedFilter || topFilter !== appliedTop) {
                const open = filterOpen();
                mutate(() => {
                    if (!luma && filter) {
                        window.Alpine?.destroyTree?.(filter);
                    }
                    setFilters(appliedFilter, appliedTop, true);
                    if (!luma && filter) {
                        window.Alpine?.initTree?.(filter);
                    }
                    widgetInit([], open, filter);
                });
            }
            mountActions();
            busy(false, false);
            message.textContent = moveFocus ? countLabel(total) : '';
            fallback.hidden = true;
            updatePreview(countLabel(total));
            if (moveFocus) {
                const target = (fromTop && topFilter?.querySelector('.kk-top-filters__panel > summary')) ||
                    (hyvaShell || filter)?.querySelector('.filter-title [data-role="title"], #filters-heading button:not(:disabled)') ||
                    filter?.querySelector('details.filter-option summary, .filter-options-title[tabindex]') || main;
                target.focus({preventScroll: true});
            }
        }

        function renderResponse(responseDoc, url, operation) {
            const nextMain = responseDoc.querySelector('.column.main');
            const nextFilter = responseDoc.querySelector(filterSelector);
            const nextTop = responseDoc.querySelector(topSelector);
            const nextMarker = responseDoc.querySelector(markerSelector);
            if (!nextMain || !nextMarker || nextMarker.dataset.kkContext !== marker.dataset.kkContext ||
                nextMarker.dataset.kkFriendly !== marker.dataset.kkFriendly ||
                responseDoc.documentElement.lang !== document.documentElement.lang ||
                (nextFilter && nextFilter.matches('#layered-filter-block') !== luma)) {
                throw new Error('Unexpected catalogue document');
            }
            const count = resultCount(responseDoc, nextMain);
            const oldFilter = filter;
            const preserveFilter = operation === 'draft' && oldFilter === appliedFilter;
            const open = filterOpen();
            const filterKey = (group) => group.querySelector('[data-kk-special-code]')?.dataset.kkSpecialCode
                || group.querySelector('.filter-options-title')?.textContent.trim();
            const expanded = new Map([...oldFilter?.querySelectorAll('details.filter-option, .filter-options-item') || []]
                .map((group) => [filterKey(group), group.open ?? group.classList.contains('active')]));
            function newGroupOpen(group) {
                const expansion = group?.dataset.kkSpecialExpansion ||
                    group?.querySelector('[data-kk-special-expansion]')?.dataset.kkSpecialExpansion;
                return expansion ? !!window.KramKitPresentation?.initiallyOpen(expansion, !mobile.matches) : false;
            }
            const filterWidgets = [];
            // Only import the panel body. The existing heading and its Alpine scope stay mounted.
            const incomingFilter = nextFilter && prepareFragment(filterBody(nextFilter), url.href, luma, filterWidgets);
            const incomingTop = topEnd.isConnected && nextTop ? prepareFragment(nextTop, url.href, luma, filterWidgets) : null;
            const expandedTop = new Map([...topFilter?.querySelectorAll('[data-kk-filter-group]') || []]
                .map((detail) => [detail.dataset.kkFilterGroup, detail.open]));
            incomingTop?.querySelectorAll('[data-kk-filter-group]').forEach((detail) => {
                detail.open = expandedTop.get(detail.dataset.kkFilterGroup) ?? newGroupOpen(detail);
            });
            const panel = incomingTop?.querySelector('.kk-top-filters__panel');
            if (panel && topFilter) {
                panel.open = !!topFilter.querySelector('.kk-top-filters__panel')?.open;
            }
            incomingFilter?.querySelectorAll('details.filter-option').forEach((detail) => {
                detail.open = expanded.get(filterKey(detail)) ?? newGroupOpen(detail);
            });
            filterWidgets.forEach(([node, config]) => {
                if (config.accordion) {
                    config.accordion.active = [...node.querySelectorAll('.filter-options-item')].flatMap((group, index) =>
                        (expanded.get(filterKey(group)) ?? newGroupOpen(group)) ? [index] : []);
                }
            });
            const focusable = document.activeElement;
            const focusWasInAlternatives = !!focusable?.closest('.kk-alternatives');
            const focusedFacet = focusable?.closest('.kk-facet')?.dataset.kkCode;
            const focusWasInTop = topFilter?.contains(focusable);
            const focusWasInFilter = oldFilter?.contains(focusable) || focusWasInTop;
            const focusWasInList = listing.some((node) => node.contains(focusable));

            let incoming = [];
            let nextToolbar = toolbarOptions;
            const listingWidgets = [];
            const tree = responseDoc.querySelector('[data-kk-category-tree]');
            if (!!tree !== !!appliedTree) throw new Error('Category tree layout changed');
            const nextTree = tree && prepareFragment(tree, url.href, luma, filterWidgets);
            const counts = responseDoc.querySelector('[data-kk-category-counts]')?.dataset.kkCategoryCounts;
            const nextCounts = counts ? element('div', '') : null;
            if (nextCounts) {
                validateJson(JSON.parse(counts));
                nextCounts.hidden = true;
                nextCounts.dataset.kkCategoryCounts = counts;
            }
            let updatePage;
            if (operation !== 'draft') {
                const nextListing = candidates(nextMain);
                if (!nextListing.length) {
                    throw new Error('Catalogue listing missing');
                }
                nextToolbar = readToolbar(nextMain, luma, url.href, friendly);
                updatePage = pageChanges(responseDoc, url.href, main, luma, listingWidgets);
                incoming = nextListing.map((node) => prepareFragment(node, url.href, luma, listingWidgets));
            }
            mutate(() => {
                if (!luma && oldFilter) {
                    window.Alpine?.destroyTree?.(oldFilter);
                }
                setFilters(incomingFilter, incomingTop, !preserveFilter);
                replaceTree(nextTree, nextCounts);
                if (operation !== 'draft') {
                    if (luma && appliedFilter && appliedFilter !== oldFilter) {
                        window.jQuery(appliedFilter).remove();
                    }
                    const fragment = document.createDocumentFragment();
                    fragment.append(...incoming);
                    if (luma) {
                        window.jQuery(listing).remove();
                    } else {
                        listing.forEach((node) => {
                            window.Alpine.destroyTree(node);
                            node.remove();
                        });
                    }
                    listingEnd.before(fragment);
                    listing = incoming;
                    toolbarOptions = nextToolbar;
                    page = toolbarOptions?.page || page;
                    updatePage();
                    appliedTree = nextTree;
                    appliedCounts = nextCounts;
                    appliedFilter = filter;
                    appliedTop = topFilter;
                }
                if (!luma) {
                    if (filter) {
                        window.Alpine?.initTree?.(filter);
                    }
                    incoming.forEach((node) => window.Alpine.initTree(node));
                }
                widgetInit(filterWidgets.concat(listingWidgets), operation === 'apply' && mobile.matches ? false : open, filter);
            });
            updatePreview(countLabel(count));
            if (operation === 'draft') {
                shown = url;
                if (focusWasInFilter) {
                    const activePanel = focusWasInTop ? topFilter : filter;
                    const facet = [...activePanel?.querySelectorAll('.kk-facet') || []]
                        .find(node => node.dataset.kkCode === focusedFacet);
                    const valueKey = ['kkValue', 'kkGroupLink'].find(key => focusable.dataset[key] !== undefined);
                    const nextLink = valueKey && [...facet?.querySelectorAll('a[href]') || []]
                        .find(link => link.dataset[valueKey] === focusable.dataset[valueKey]);
                    const selectedActions = focusWasInTop ? topActions?.wrapper : actions;
                    const target = nextLink || activePanel?.querySelector('.kk-top-filters__panel > summary') ||
                        (selectedActions?.isConnected && !selectedActions.hidden &&
                            selectedActions.querySelector('.kk-navigation__discard')) || main;
                    target.focus();
                }
                return count;
            }
            if (operation !== 'history' && url.href !== window.location.href) {
                window.history.pushState(null, '', url.href);
            }
            applied = shown = url;
            total = count;
            draft = null;
            mountActions();
            marker.dataset.total = String(total);
            marker.dataset.kkSelection = nextMarker.dataset.kkSelection || '[]';
            alternatives(main, marker, friendly);
            document.title = responseDoc.title;
            const analytics = document.querySelector('[data-kk-analytics]');
            const nextAnalytics = responseDoc.querySelector('[data-kk-analytics]');
            if (analytics) {
                analytics.dataset.kkApplied = nextAnalytics?.dataset.kkApplied || '{}';
                analytics.dataset.kkOrderProof = nextAnalytics?.dataset.kkOrderProof || '';
            }
            listingEvent('listing-updated', {
                operation, path: url.pathname, total,
                scroll: Object.freeze({...responseDoc.querySelector('[data-kk-scroll]')?.dataset})
            });
            if (operation !== 'history') {
                const target = main.querySelector('#product-list') || main;
                if (focusWasInFilter || focusWasInList || operation === 'apply' || focusWasInAlternatives) {
                    // An explicit region keeps Luma's toolbar and product details out of the focus announcement.
                    const results = luma && incoming.find(node => node.matches(count === 0
                        ? '.message.empty' : 'div.products.wrapper'));
                    if (results && count > 0 && !results.hasAttribute('role')) {
                        results.setAttribute('role', 'region');
                        if (!results.hasAttribute('aria-label') && !results.hasAttribute('aria-labelledby')) {
                            results.setAttribute('aria-label', label('list', 'Product list'));
                        }
                    }
                    const destination = results || target;
                    if (!destination.hasAttribute('tabindex')) destination.tabIndex = -1;
                    const focusResults = () => {
                        destination.focus({preventScroll: true});
                        if (results && document.activeElement !== results) main.focus({preventScroll: true});
                    };
                    if (results && nextToolbar && window.requestAnimationFrame) {
                        // Allow the replacement toolbar to render before announcing the list.
                        const previousFocus = document.activeElement;
                        window.requestAnimationFrame(() => window.requestAnimationFrame(() => {
                            if (destination.isConnected && !request && document.activeElement === previousFocus) {
                                focusResults();
                            }
                        }));
                    } else {
                        focusResults();
                    }
                }
                if (['1', 'list', 'page'].includes(marker.dataset.scroll)) {
                    (marker.dataset.scroll === 'page' ? document.querySelector('main') || target : target)
                        .scrollIntoView({block: 'start'});
                }
            }
            return count;
        }

        async function navigate(url, operation) {
            listingEvent('listing-before', {operation, path: url.pathname});
            request?.abort();
            const controller = new AbortController();
            request = controller;
            pending = url;
            busy(true, operation === 'draft');
            fallback.hidden = true;
            message.textContent = label('loading', 'Updating products…');
            let unsupported = false;
            try {
                // A plain draft can render before Alpine. Recheck expiry and customer state after hydration.
                const previewReady = operation === 'apply' && prepared && await themeReady;
                if (request !== controller) return;
                const fromPreview = previewReady && draft === url && prepared?.href === url.href
                    && prepared.base === window.location.href && window.performance.now() < prepared.expires;
                const current = fromPreview ? prepared : null;
                discardPreview();
                const version = previewVersion;
                let finalUrl = url;
                let content, ready;
                let compact = false;
                if (current) {
                    content = current.content;
                    ready = true;
                } else {
                    const requestUrl = new URL(url.href);
                    requestUrl.search += (requestUrl.search ? '&' : '?') + listingFormat;
                    const response = await window.fetch(requestUrl.href, {
                        credentials: 'same-origin', redirect: 'error', signal: controller.signal,
                        headers: {Accept: 'text/html', 'X-Requested-With': 'XMLHttpRequest'}
                    });
                    if (!response.ok) {
                        throw new Error('Catalogue request failed');
                    }
                    finalUrl = listingResponseUrl(response.url || url.href, applied.href, friendly);
                    if (!finalUrl || !response.headers.get('Content-Type')?.includes('text/html')) {
                        unsupported = true;
                        throw new Error('Unexpected catalogue response');
                    }
                    // A Hyvä draft imports only plain filter controls. Product cards still require Alpine.
                    const plainDraft = operation === 'draft' && !!hyvaShell;
                    [content, ready] = await Promise.all([response.text(), plainDraft || themeReady]);
                    compact = response.headers.get('X-KramKit-Listing') === 'compact';
                }
                if (request !== controller) {
                    return;
                }
                if (!ready) {
                    unsupported = true;
                    throw new Error('Catalogue theme unavailable');
                }
                try {
                    const responseDoc = new DOMParser().parseFromString(content, 'text/html');
                    const count = renderResponse(responseDoc, finalUrl, operation);
                    if (operation === 'draft' && version === previewVersion && compact && content.length <= 524288
                        && finalUrl.href === url.href && draft === url && marker.isConnected) {
                        prepared = {
                            content, href: url.href, base: window.location.href,
                            expires: window.performance.now() + previewLifetime,
                            timer: window.setTimeout(discardPreview, previewLifetime)
                        };
                    }
                    message.textContent = countLabel(count);
                } catch (error) {
                    unsupported = true;
                    throw error;
                }
                while (queued.length) {
                    const [code, value, group] = queued.shift();
                    const link = [...document.querySelectorAll('a[data-kk-value], a[data-kk-group-link]')].find((item) =>
                        item.closest('.kk-facet')?.dataset.kkCode === code && item.dataset.kkValue === value &&
                        item.dataset.kkGroupLink === group);
                    if (link) {
                        request = null;
                        pending = null;
                        busy(false, false);
                        link.click();
                        break;
                    }
                }
            } catch (error) {
                if (request !== controller) {
                    return;
                }
                queued.length = 0;
                if (operation === 'history' || (unsupported && operation !== 'draft')) {
                    if (operation !== 'history') {
                        listingEvent('listing-leaving', {operation, url: url.href});
                    }
                    window.location.assign(url.href);
                    return;
                }
                message.textContent = label('error', 'Could not update the product list.');
                fallback.href = url.href;
                fallback.hidden = false;
                if (operation === 'draft') {
                    updatePreview(message.textContent);
                }
            } finally {
                if (request === controller) {
                    request = null;
                    pending = null;
                    busy(false, false);
                    listingEvent('listing-settled', {operation, path: url.pathname});
                }
            }
        }

        function onToolbar(event, target) {
            if (!main.contains(target) || !target.closest('.toolbar-products')) {
                return;
            }
            try {
                toolbarOptions = toolbarOptions || readToolbar(main, luma, applied.href, friendly);
            } catch (error) {
                // Magento can consume data-mage-init before the toolbar widget is attached.
                return;
            }
            if (!toolbarOptions) {
                return;
            }
            page = toolbarOptions.page || page;
            const parameter = target.matches('[data-role="sorter"]') ? 'order' :
                target.matches('[data-role="limiter"], .limiter-options') ? 'limit' :
                target.matches('[data-role="mode-switcher"]') ? 'mode' : 'direction';
            const value = target.tagName === 'SELECT' ? target.value : target.dataset.value ||
                (target.classList.contains('sort-asc') ? 'desc' : 'asc');
            if (!value) {
                return;
            }
            event.preventDefault();
            event.stopImmediatePropagation();
            cancelDraft(false);
            const url = toolbarUrl(pending || applied, toolbarOptions, parameter, value, luma);
            if (mode() === 'off') {
                listingEvent('listing-leaving', {operation: 'toolbar', url: url.href});
                window.location.assign(url.href);
            } else {
                navigate(url, 'instant');
            }
        }

        function click(event) {
            if (event.defaultPrevented || event.button !== 0 || event.ctrlKey || event.metaKey || event.altKey || event.shiftKey) {
                return;
            }
            const control = event.target.closest(toolbarControl);
            if (control) {
                onToolbar(event, control);
                return;
            }
            const link = event.target.closest('a[href]');
            if (!link || link.hasAttribute('download') || link.getAttribute('href').startsWith('#') ||
                (link.target && link.target !== '_self') ||
                link.getAttribute('aria-disabled') === 'true' || mode() === 'off') {
                return;
            }
            if (main.contains(link) && link.closest('.kk-alternatives')) {
                const target = listingUrl(link.href, applied.href, friendly);
                if (target && !draft) {
                    event.preventDefault();
                    event.stopImmediatePropagation();
                    navigate(target, 'instant');
                }
                return;
            }
            const filterAction = ((filter?.contains(link) || topFilter?.contains(link)) && link.matches(filterLinks)) ||
                !!link.closest('[data-kk-category-tree]') && link.matches('[data-kk-category-selected], [data-kk-clear-categories]');
            const pagerAction = main.contains(link) && link.closest('.toolbar-products .pages');
            if ((!filterAction && !pagerAction) || !listingUrl(link.href, applied.href, friendly)) {
                return;
            }
            event.preventDefault();
            event.stopImmediatePropagation();
            if (filterAction && request && friendly) {
                // Path tokens can represent groups or aliases. Rebase fast clicks on the server-rendered options.
                const code = link.closest('.kk-facet')?.dataset.kkCode;
                if (code && (link.dataset.kkValue || link.dataset.kkGroupLink) && queued.length < 32) {
                    queued.push([code, link.dataset.kkValue, link.dataset.kkGroupLink]);
                    return;
                }
            }
            if (filterAction) {
                const base = draft || pending || applied;
                const url = filterUrl(link, shown, base, page);
                if (mode() === 'apply') {
                    if (sameSelection(url, applied)) {
                        cancelDraft(false);
                    } else {
                        draft = url;
                        mountActions();
                        updatePreview(label('loading', 'Updating products…'));
                        navigate(url, 'draft');
                    }
                } else {
                    navigate(url, 'instant');
                }
            } else {
                cancelDraft(false);
                navigate(new URL(link.href), 'instant');
            }
        }

        function setup() {
            try {
                toolbarOptions = readToolbar(main, luma, applied.href, friendly);
            } catch (error) {
                // Facet links and pagination use native URLs without a toolbar widget.
            }
            page = toolbarOptions?.page || page;
            mountActions();
            updatePreview(countLabel(total));
            document.addEventListener('click', click, true);
            document.addEventListener('kramkit:navigate', (event) => {
                const url = typeof event.detail?.url === 'string' ? listingUrl(event.detail.url, applied.href, friendly) : null;
                if (!url || mode() === 'off' || event.defaultPrevented || !event.cancelable) {
                    return;
                }
                event.preventDefault();
                navigate(url, 'integration');
            });
            document.addEventListener('change', (event) => {
                if (event.target.matches(toolbarSelect)) {
                    onToolbar(event, event.target);
                }
            }, true);
            apply.addEventListener('click', () => {
                if (draft) {
                    navigate(draft, 'apply');
                }
            });
            cancel.addEventListener('click', () => cancelDraft(true));
            if (topActions) {
                topActions.apply.addEventListener('click', () => {
                    if (draft) {
                        navigate(draft, 'apply');
                    }
                });
                topActions.cancel.addEventListener('click', () => cancelDraft(true, true));
            }
            mobile.addEventListener('change', () => {
                if (mode() !== 'apply') {
                    cancelDraft(false);
                }
                mountActions();
            });
            window.addEventListener('popstate', () => {
                queued.length = 0;
                cancelDraft(false);
                const url = listingUrl(window.location.href, applied.href, friendly);
                if (url && !sameSelection(url, applied)) {
                    if (mode() === 'off') {
                        window.location.reload();
                    } else {
                        navigate(url, 'history');
                    }
                } else if (url && request) {
                    request.abort();
                    request = null;
                    pending = null;
                    busy(false, false);
                    message.textContent = '';
                }
            });
        }

        const themeReady = new Promise((resolve) => {
            if (luma) {
                if (typeof window.require !== 'function') {
                    resolve(false);
                    return;
                }
                window.require(['mage/apply/main', 'jquery'], (applyModule, jquery) => {
                    jquery?.(document).on('customer-data-invalidate customer-data-reload', discardPreview);
                    mageApply = applyModule;
                    resolve(true);
                }, () => resolve(false));
            } else if (window.Alpine?.mutateDom) {
                resolve(true);
            } else {
                const timeout = window.setTimeout(() => resolve(false), 5000);
                document.addEventListener('alpine:initialized', () => {
                    window.clearTimeout(timeout);
                    resolve(!!window.Alpine?.mutateDom);
                }, {once: true});
            }
        });
        // Bind Apply immediately. Defer DOM replacement until the theme can hydrate the response.
        setup();
    }

    if (typeof module !== 'undefined' && module.exports) {
        module.exports = {readToolbar, listingUrl, filterUrl, sameSelection, toolbarUrl, readWidgetConfig, safeAlpine, pageChanges, start};
    } else {
        window.KramKitListing = Object.freeze({prepareScrollProducts});
        const init = () => {
            bindHyvaPanel();
            const marker = document.querySelector(markerSelector);
            if (marker && !marker.dataset.kkInitialized) {
                marker.dataset.kkInitialized = '1';
                start(marker);
            }
        };
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', init, {once: true});
        } else {
            init();
        }
    }
}());
