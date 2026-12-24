(function () {
    'use strict';

    // A second asset execution must not install another observer or event handler.
    if (window.kramKitFacetsInitialized) {
        return;
    }
    window.kramKitFacetsInitialized = true;

    var states = new WeakMap();
    var labels = new WeakMap();
    var maxTypoLength = 32;
    var numberFormat = new Intl.NumberFormat();

    function normalize(value) {
        return value.toLowerCase().normalize('NFD')
            .replace(/(\p{Script=Latin})\p{M}+/gu, '$1')
            .normalize('NFC').replace(/\s+/gu, ' ').trim();
    }

    function optionLabel(option) {
        var value = option.dataset.kkLabel || '';
        var label = labels.get(option);
        if (!label || value !== label.value) {
            label = {value: value, normalized: normalize(value)};
            labels.set(option, label);
        }
        return label;
    }

    function oneEdit(left, right) {
        if (Math.abs(left.length - right.length) > 1) return false;
        if (left.length > right.length) return oneEdit(right, left);

        var at = 0;
        while (at < left.length && left[at] === right[at]) at += 1;
        if (at === left.length) return left.length !== right.length;

        var start = at;
        var offset = Number(right.length > left.length);
        if (!offset) {
            var swapped = left[at] === right[at + 1] && left[at + 1] === right[at];
            start += swapped ? 2 : 1;
        }
        for (var index = start; index < left.length; index += 1) {
            if (left[index] !== right[index + offset]) return false;
        }
        return true;
    }

    function suggest(options, query) {
        if (query.length > maxTypoLength * 2 || !/^\p{L}[\p{L}\p{M} ]*$/u.test(query)
            || (query.match(/\p{L}/gu) || []).length < 4) {
            return [];
        }
        var characters = Array.from(query);
        if (characters.length > maxTypoLength) return [];

        var phrase = query.indexOf(' ') !== -1;
        var tested = new Map();
        return options.filter(function (option) {
            var label = optionLabel(option);
            if (!label.terms) {
                label.terms = label.normalized.match(/[\p{L}\p{M}\p{N}]+/gu) || [];
            }
            var candidates = phrase ? [label.normalized] : label.terms;
            return candidates.some(function (candidate) {
                if (candidate.length > (maxTypoLength + 1) * 2 || /[^\p{L}\p{M} ]/u.test(candidate)) {
                    return false;
                }
                if (!tested.has(candidate)) {
                    tested.set(candidate, oneEdit(characters, Array.from(candidate)));
                }
                return tested.get(candidate);
            });
        });
    }

    function render(state) {
        if (state.searchBox && state.searchBox.hidden) state.search.value = '';
        var hasInput = state.search.value !== '';
        var query = normalize(state.search.value);
        var direct = query ? state.options.filter(function (option) {
            return optionLabel(option).normalized.indexOf(query) !== -1;
        }) : [];
        var suggestions = query && !direct.length ? suggest(state.options, query) : [];
        var matches = new Set(direct.length ? direct : suggestions);
        var focused = document.activeElement;
        var focusHidden = false;
        var unselected = 0;
        var truncated = 0;
        var chosen = 0;
        var selectedOnly = !query && state.selectedOnly;

        state.options.forEach(function (option) {
            var selected = option.dataset.kkSelected === '1';
            var matchesQuery = !query || matches.has(option);
            var visible = selected || (matchesQuery && !selectedOnly);
            if (selected) chosen += 1;

            if (!query && !selected && option.dataset.kkFeatured !== '1') {
                unselected += 1;
                if (state.featuredOnly || (state.limit > 0 && unselected > state.limit)) {
                    truncated += 1;
                    visible = state.expanded && !selectedOnly;
                }
            }
            if (option.hidden === visible) {
                if (!visible && focused && option.contains(focused)) focusHidden = true;
                option.hidden = !visible;
            }
            if (suggestions.length && matchesQuery) {
                if (!option.dataset.kkSuggested) option.dataset.kkSuggested = '1';
            } else if (option.dataset.kkSuggested) {
                delete option.dataset.kkSuggested;
            }
        });

        state.clear.hidden = !hasInput;
        var message = '';
        if (direct.length && state.empty.dataset.kkMatches) {
            message = state.empty.dataset.kkMatches.replace('%1', numberFormat.format(direct.length));
        } else if (query && !direct.length) {
            message = suggestions.length ? state.empty.dataset.kkSuggestions : state.empty.dataset.kkNoMatches;
        }
        if (state.empty.textContent !== message) state.empty.textContent = message;
        if (state.only) {
            state.only.hidden = !!query || !chosen || chosen === state.options.length;
            state.only.setAttribute('aria-pressed', String(state.selectedOnly));
        }
        state.more.hidden = !!query || !truncated || state.selectedOnly;
        state.more.setAttribute('aria-expanded', state.expanded ? 'true' : 'false');
        var moreLabel = state.expanded ? state.more.dataset.kkLessLabel
            : state.more.dataset.kkMoreLabel.replace('%1', String(truncated));
        if (state.more.textContent !== moreLabel) state.more.textContent = moreLabel;
        if (focusHidden) (query ? state.search : state.more.hidden ? state.only : state.more)?.focus();
    }

    function initialize(facet) {
        var height = Number(facet.dataset.kkHeight);
        if (Number.isInteger(height) && height >= 80 && height <= 1200) {
            var list = facet.querySelector('.kk-facet__options');
            if (list) list.style.maxHeight = height + 'px';
        }
        var previous = states.get(facet);
        var options = Array.prototype.slice.call(facet.querySelectorAll('[data-kk-option]'));
        if (previous && previous.search === facet.querySelector('[data-kk-facet-search]')
            && previous.clear === facet.querySelector('[data-kk-facet-clear]')
            && previous.empty === facet.querySelector('[data-kk-empty]')
            && previous.more === facet.querySelector('[data-kk-more]')
            && previous.options.length === options.length
            && previous.options.every(function (option, index) { return option === options[index]; })) {
            return;
        }
        var state = {
            search: facet.querySelector('[data-kk-facet-search]'),
            searchBox: facet.querySelector('[data-kk-search-box]'),
            clear: facet.querySelector('[data-kk-facet-clear]'),
            empty: facet.querySelector('[data-kk-empty]'),
            more: facet.querySelector('[data-kk-more]'),
            options: options,
            limit: Math.max(0, Number(facet.dataset.kkLimit) || 0),
            featuredOnly: facet.hasAttribute('data-kk-featured-only'),
            selectedOnly: false,
            only: facet.querySelector('[data-kk-only]'),
            expanded: false
        };
        if (!state.search || !state.clear || !state.empty || !state.more) {
            return;
        }
        if (previous && state.search === previous.search) {
            state.selectedOnly = previous.selectedOnly;
            state.expanded = previous.expanded;
        }
        var threshold = Number(facet.dataset.kkSearchThreshold) || 0;
        if (state.searchBox) {
            state.searchBox.hidden = threshold <= 0 || state.options.length < threshold;
        }
        states.set(facet, state);
        render(state);
    }

    function collectFacets(node, facets) {
        if (node.nodeType !== 1 && node.nodeType !== 9) {
            return;
        }
        if (node.matches && node.matches('.kk-facet')) {
            facets.add(node);
        } else if (node.closest) {
            var parentFacet = node.closest('.kk-facet');
            if (parentFacet) {
                facets.add(parentFacet);
            }
        }
        node.querySelectorAll('.kk-facet').forEach(function (facet) { facets.add(facet); });
    }

    function clearSearch(state) {
        state.search.value = '';
        state.search.focus();
        render(state);
    }

    function start() {
        var initial = new Set();
        collectFacets(document, initial);
        initial.forEach(initialize);
        function searchChanged(event) {
            if (event.isComposing || !event.target.matches('[data-kk-facet-search]')) {
                return;
            }
            var facet = event.target.closest('.kk-facet');
            var state = facet && states.get(facet);
            if (state) {
                render(state);
            }
        }
        document.addEventListener('input', searchChanged);
        document.addEventListener('compositionend', searchChanged);
        document.addEventListener('keydown', function (event) {
            if (event.key !== 'Escape' || event.isComposing || !event.target.matches('[data-kk-facet-search], [data-kk-facet-clear]')) {
                return;
            }
            var facet = event.target.closest('.kk-facet');
            var state = facet && states.get(facet);
            if (state && state.search.value) {
                event.preventDefault();
                event.stopPropagation();
                clearSearch(state);
            }
        }, true);
        document.addEventListener('click', function (event) {
            var control = event.target.closest('[data-kk-facet-clear], [data-kk-more], [data-kk-only]');
            var facet = control && control.closest('.kk-facet');
            var state = facet && states.get(facet);
            if (!state) {
                return;
            }
            if (control.hasAttribute('data-kk-facet-clear')) {
                clearSearch(state);
                return;
            } else if (control === state.only) {
                state.selectedOnly = !state.selectedOnly;
            } else {
                state.expanded = !state.expanded;
            }
            render(state);
        });
        // Native anchor activation remains intact, including modifier keys and new tabs.
        new MutationObserver(function (mutations) {
            var affected = new Set();
            mutations.forEach(function (mutation) {
                // Removed options have no attached ancestor; refresh their former parent.
                if (Array.prototype.some.call(mutation.removedNodes, function (node) { return node.nodeType === 1; })) {
                    collectFacets(mutation.target, affected);
                }
                mutation.addedNodes.forEach(function (node) { collectFacets(node, affected); });
            });
            affected.forEach(initialize);
        }).observe(document.documentElement, {childList: true, subtree: true});
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', start, {once: true});
    } else {
        start();
    }
}());
