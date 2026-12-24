(function () {
    'use strict';

    const storageKey = 'kramkit-navigation-usage';
    const limit = 32;

    function selections(url, codes, applied = {}) {
        const current = new Map();
        codes.forEach((code) => {
            const values = Array.isArray(applied[code])
                ? [applied[code].join(',')] : url.searchParams.getAll(code);
            if (values.length !== 1) {
                return;
            }
            const ids = values[0].split(',').filter((value) => /^[1-9][0-9]{0,9}$/.test(value)).map(Number);
            current.set(code, new Set(ids));
        });
        return current;
    }

    function added(previous, current) {
        const result = [];
        current.forEach((options, attribute) => {
            options.forEach((option) => {
                if (!previous.get(attribute)?.has(option) && result.length < limit) {
                    result.push({attribute, option});
                }
            });
        });
        return result;
    }

    function sameOrigin(value, base) {
        try {
            const url = new URL(value, base);
            return /^https?:$/.test(url.protocol) && url.origin === new URL(base).origin &&
                !url.username && !url.password ? url : null;
        } catch (error) {
            return null;
        }
    }

    function formKey() {
        const cookie = document.cookie.match(/(?:^|;\s*)form_key=([a-zA-Z0-9]{16})(?:;|$)/);
        const key = cookie?.[1] || window.FORM_KEY || '';
        return /^[a-zA-Z0-9]{16}$/.test(key) ? key : '';
    }

    function dailyToken(store, day, storage, create) {
        const key = 'kk-facet-tab-' + store;
        const saved = storage.getItem(key);
        if (saved?.startsWith(day + ':') && /^[0-9a-f]{32}$/.test(saved.slice(11))) return saved.slice(11);
        const token = create();
        storage.setItem(key, day + ':' + token);
        return token;
    }

    function randomToken() {
        const id = window.crypto.getRandomValues(new Uint8Array(16));
        return Array.from(id, (byte) => byte.toString(16).padStart(2, '0')).join('');
    }

    function start() {
        const marker = document.querySelector('[data-kk-analytics]');
        const endpoint = marker && sameOrigin(marker.dataset.kkAnalytics, window.location.href);
        if (!endpoint) {
            return;
        }
        const codes = new Set();
        function updateCodes() {
            document.querySelectorAll('.kk-facet[data-kk-code]').forEach((node) => {
                const code = node.dataset.kkCode;
                if (/^[a-z][a-z0-9_]{0,59}$/.test(code)) {
                    codes.add(code);
                }
            });
        }
        updateCodes();
        function active(sourceCodes, includeApplied = false) {
            let applied = {};
            try {
                applied = JSON.parse(marker.dataset.kkApplied || '{}') || {};
            } catch (error) {
                // A missing server marker still allows ordinary query parameters.
            }
            const activeCodes = includeApplied ? new Set([...sourceCodes, ...Object.keys(applied).filter(
                (code) => /^[a-z][a-z0-9_]{0,59}$/.test(code)
            )]) : sourceCodes;
            return selections(new URL(window.location.href), activeCodes, applied);
        }
        let previous = active(codes);

        function record(options, emptyResult) {
            const key = formKey();
            if (!options.length || !key) {
                return;
            }
            const receipt = randomToken();
            const selected = active(new Set([...codes, ...options.map((row) => row.attribute)]), emptyResult);
            const all = added(new Map(), selected);
            const complete = options.every((row) => all.some((item) =>
                row.attribute === item.attribute && row.option === item.option));
            const body = new URLSearchParams({
                form_key: key, receipt, options: JSON.stringify(options),
                selection: JSON.stringify(complete ? all : options), category: marker.dataset.kkCategory || '0'
            });
            if (emptyResult) {
                body.set('empty_result', '1');
            } else if (marker.dataset.kkOrderProof) {
                body.set('order_proof', marker.dataset.kkOrderProof);
            }
            if (marker.dataset.kkSessions === '1') {
                try {
                    body.set('session_token', dailyToken(
                        marker.dataset.kkAnalyticsStore, new Date().toISOString().slice(0, 10), sessionStorage, randomToken
                    ));
                } catch (error) {
                    // Storage restrictions must not prevent a filter or aggregate usage report.
                }
            }
            window.fetch(endpoint.href, {
                method: 'POST', mode: 'same-origin', credentials: 'same-origin',
                redirect: 'error', keepalive: true, body
            }).catch(() => {});
        }

        function saveNavigation(target, sourceCodes, link) {
            const url = sameOrigin(target, window.location.href);
            if (!url) {
                return;
            }
            const destination = selections(url, sourceCodes);
            const attribute = link?.closest('.kk-facet')?.dataset.kkCode;
            if (attribute && !destination.has(attribute) && link.getAttribute('aria-current') !== 'true') {
                const raw = link.dataset.kkGroupLink || link.dataset.kkValue || '';
                destination.set(attribute, new Set(raw.split(',').filter((id) => /^[1-9][0-9]{0,9}$/.test(id)).map(Number)));
            }
            const options = added(previous, destination);
            if (!options.length) {
                return;
            }
            try {
                sessionStorage.setItem(storageKey, JSON.stringify({
                    endpoint: endpoint.pathname, store: marker.dataset.kkAnalyticsStore,
                    expires: Date.now() + 60000, options
                }));
            } catch (error) {
                // Storefront navigation still proceeds when session storage is unavailable.
            }
        }

        try {
            const prior = sessionStorage.getItem(storageKey);
            sessionStorage.removeItem(storageKey);
            const pending = JSON.parse(prior || 'null');
            if (pending?.endpoint === endpoint.pathname && pending.store === marker.dataset.kkAnalyticsStore &&
                pending.expires >= Date.now() &&
                Array.isArray(pending.options) && pending.options.length <= limit) {
                const currentCodes = new Set(pending.options.map((row) => row.attribute).filter(
                    (code) => typeof code === 'string' && /^[a-z][a-z0-9_]{0,59}$/.test(code)
                ));
                const selected = active(currentCodes);
                if (pending.options.every((row) => selected.get(row.attribute)?.has(row.option))) {
                    record(pending.options, marker.dataset.kkEmptyResult === '1');
                }
            }
        } catch (error) {
            // An expired or invalid handoff is discarded.
        }

        document.addEventListener('click', (event) => {
            if (event.defaultPrevented || event.button !== 0 || event.ctrlKey || event.metaKey ||
                event.altKey || event.shiftKey) {
                return;
            }
            const link = event.target.closest?.('a[data-kk-link][data-kk-value], a[data-kk-group-link]');
            const code = link?.closest('.kk-facet[data-kk-code]')?.dataset.kkCode;
            if (code && codes.has(code) && (!link.target || link.target === '_self')) {
                saveNavigation(link.href, new Set([code]), link);
            }
        });

        document.addEventListener('kramkit:listing-leaving', (event) => {
            if (['instant', 'apply'].includes(event.detail?.operation)) {
                saveNavigation(event.detail.url, codes);
            }
        });
        document.addEventListener('kramkit:listing-updated', (event) => {
            updateCodes();
            const current = active(codes);
            if (['instant', 'apply'].includes(event.detail?.operation) && event.detail.path === window.location.pathname) {
                record(added(previous, current), event.detail.total === 0);
            }
            previous = current;
        });
    }

    if (typeof module !== 'undefined' && module.exports) {
        module.exports = {selections, added, sameOrigin, dailyToken};
    } else if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', start, {once: true});
    } else {
        start();
    }
}());
