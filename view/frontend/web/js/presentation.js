(function () {
    'use strict';

    const flyouts = new WeakMap();

    function targetIndex(index, direction, visible, count, loop) {
        const last = Math.max(0, count - visible);
        if (loop && direction < 0 && index === 0) {
            return last;
        }
        if (loop && direction > 0 && index >= last) {
            return 0;
        }
        return Math.max(0, Math.min(last, index + direction * visible));
    }

    function carousel(element) {
        const controls = element.querySelector('[data-kk-carousel-controls]');
        const list = element.querySelector('[data-kk-carousel-items]');
        const buttons = [...controls.querySelectorAll('button')];
        const items = [...list.children];
        const size = Number(element.dataset.kkPageSize);
        const loop = element.dataset.kkLoop === '1';
        let visible = size;

        const currentIndex = () => {
            const left = list.getBoundingClientRect();
            const rtl = getComputedStyle(list).direction === 'rtl';
            const edge = (rect) => rtl ? rect.right : rect.left;
            const index = items.findIndex((item) => Math.abs(edge(item.getBoundingClientRect()) - edge(left)) < 5);
            return index >= 0 ? index : Math.round(visible * Math.abs(list.scrollLeft) / Math.max(list.clientWidth, 1));
        };
        const update = () => {
            const last = items.length - visible;
            controls.hidden = last <= 0;
            const index = currentIndex();
            buttons[0].disabled = !loop && index <= 0;
            buttons[1].disabled = !loop && index >= last;
        };
        const resize = () => {
            visible = Math.max(1, Math.min(size, Math.floor(list.clientWidth / 120)));
            list.style.setProperty('--kk-category-columns', visible);
            update();
        };
        element.setAttribute('data-kk-carousel-ready', '');
        list.addEventListener('scroll', update, {passive: true});
        controls.addEventListener('click', (event) => {
            const button = event.target.closest('[data-kk-carousel-step]');
            if (button && !button.disabled) {
                const direction = Number(button.dataset.kkCarouselStep);
                items[targetIndex(currentIndex(), direction, visible, items.length, loop)]
                    .scrollIntoView({block: 'nearest', inline: 'start'});
            }
        });
        if (window.ResizeObserver) {
            new ResizeObserver(resize).observe(list);
        } else {
            window.addEventListener('resize', resize, {passive: true});
        }
        resize();
    }

    function onlyOne(event) {
        const group = event.target;
        if (!group.open || !group.matches('details.kk-top-filters__group, .sidebar-main details.filter-option') ||
            !document.querySelector('[data-kk-top-filters][data-kk-accordion="1"]')) {
            return;
        }
        [...group.parentElement.children].forEach((other) => {
            if (other !== group && other.matches('details.kk-top-filters__group, details.filter-option')) {
                other.open = false;
            }
        });
    }

    function initiallyOpen(expansion, desktop) {
        return expansion === 'always' || (expansion === 'desktop' && desktop);
    }

    function openSpecialGroups() {
        const desktop = window.matchMedia('(min-width: 768px)').matches;
        const accordionGroups = new Map();
        document.querySelectorAll('[data-kk-special-expansion]').forEach((marker) => {
            if (!initiallyOpen(marker.dataset.kkSpecialExpansion, desktop)) return;
            const details = marker.closest('details.filter-option, details.kk-top-filters__group');
            if (details) {
                details.open = true;
                return;
            }
            const item = marker.closest('.filter-options-item');
            const accordion = item?.parentElement;
            if (accordion) {
                const entries = accordionGroups.get(accordion) || [];
                entries.push(item);
                accordionGroups.set(accordion, entries);
            }
        });
        accordionGroups.forEach((items, accordion) => {
            const init = accordion.getAttribute('data-mage-init');
            if (init) {
                const config = JSON.parse(init);
                if (config.accordion) {
                    config.accordion.active = items.map((item) => [...accordion.children].indexOf(item));
                    accordion.setAttribute('data-mage-init', JSON.stringify(config));
                    return;
                }
            }
            window.require?.(['jquery', 'mage/accordion'], ($) => {
                const apply = () => {
                    items.forEach((item) => $(item).collapsible('instance')?.activate());
                };
                if ($(accordion).accordion('instance')) {
                    apply();
                } else {
                    $(accordion).one('accordioncreate', apply);
                }
            });
        });
    }

    function hydrateCounts() {
        const source = document.querySelector('[data-kk-category-counts]');
        if (!source) {
            return;
        }
        const counts = JSON.parse(source.dataset.kkCategoryCounts);
        const format = new Intl.NumberFormat(document.documentElement.lang || undefined);
        document.querySelectorAll('[data-kk-category-count]').forEach((node) => {
            const value = counts[node.dataset.kkCategoryCount];
            if (Number.isSafeInteger(value) && value >= 0) {
                node.textContent = '(' + format.format(value) + ')';
                node.hidden = false;
            }
        });
    }

    function flyout(tree) {
        if (flyouts.has(tree)) return;
        const desktop = window.matchMedia('(min-width: 768px)');
        const branches = [...tree.querySelectorAll('details.kk-category-tree__branch')];
        const events = new AbortController();
        const listeners = {signal: events.signal};
        function position(branch) {
            if (!desktop.matches || !branch.open) {
                return;
            }
            const list = branch.querySelector(':scope > ul');
            branch.classList.remove('kk-category-tree__branch--opposite');
            const rect = list.getBoundingClientRect();
            if (rect.right > document.documentElement.clientWidth || rect.left < 0) {
                branch.classList.add('kk-category-tree__branch--opposite');
            }
        }
        branches.forEach((branch) => {
            branch.addEventListener('toggle', () => position(branch), listeners);
            if (!desktop.matches && branch.hasAttribute('data-kk-current-branch')) {
                branch.open = true;
            }
            position(branch);
        });
        const resize = () => branches.forEach(position);
        desktop.addEventListener('change', resize, listeners);
        flyouts.set(tree, events);
        tree.addEventListener('keydown', (event) => {
            if (event.key !== 'Escape' || !desktop.matches) {
                return;
            }
            const branch = event.target.closest('.kk-category-tree__branch[open]');
            if (branch) {
                event.preventDefault();
                branch.open = false;
                branch.querySelector('summary').focus();
            }
        }, listeners);
    }

    function disposeFlyout(tree) {
        flyouts.get(tree)?.abort();
        flyouts.delete(tree);
    }

    function start() {
        openSpecialGroups();
        document.addEventListener('toggle', onlyOne, true);
        document.querySelectorAll('[data-kk-category-carousel]').forEach(carousel);
        document.querySelectorAll('[data-kk-category-tree="flyout"]').forEach(flyout);
        hydrateCounts();
    }

    if (typeof module !== 'undefined' && module.exports) {
        module.exports = {targetIndex, onlyOne, initiallyOpen};
    } else {
        window.KramKitPresentation = Object.freeze({initiallyOpen, hydrateCounts, flyout, disposeFlyout});
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', start, {once: true});
        } else {
            start();
        }
    }
}());
