(function () {
    'use strict';

    function normalize(text) {
        return text.normalize('NFD').replace(/\p{M}/gu, '').toLocaleLowerCase().trim();
    }

    function matches(label, initial, text, letter) {
        return (!letter || initial === letter) && normalize(label).includes(normalize(text));
    }

    function listing(root, controls) {
        const search = controls.querySelector('[data-kk-brands-search]');
        const initial = controls.querySelector('[data-kk-brand-initial]');
        const brands = [...root.querySelectorAll('[data-kk-brand-item]')];
        const empty = root.querySelector('[data-kk-brand-empty]');

        function render() {
            let visible = 0;
            brands.forEach((brand) => {
                const show = matches(brand.dataset.kkLabel, brand.dataset.kkInitial, search?.value || '', initial?.value || '');
                brand.hidden = !show;
                visible += Number(show);
            });
            empty.hidden = visible > 0;
        }

        controls.hidden = false;
        search?.addEventListener('input', render);
        initial?.addEventListener('change', render);
        render();
    }

    function slider(root, controls) {
        const list = root.querySelector('[data-kk-brand-items]');
        const previous = controls.querySelector('[data-kk-brand-step="-1"]');
        const next = controls.querySelector('[data-kk-brand-step="1"]');
        const page = controls.querySelector('[data-kk-brand-page]');
        const pause = controls.querySelector('[data-kk-brand-autoplay-toggle]');
        const reduced = window.matchMedia('(prefers-reduced-motion: reduce)');
        const loop = root.dataset.kkBrandLoop === '1';
        const autoDelay = Number(root.dataset.kkBrandAutoplay) * 1000;
        let paused = false;
        let pointerOver = false;
        let timer;

        function update() {
            const maximum = list.scrollWidth - list.clientWidth;
            const position = Math.abs(list.scrollLeft);
            controls.hidden = maximum < 2;
            if (previous) {
                previous.disabled = !loop && position < 2;
            }
            if (next) {
                next.disabled = !loop && maximum - position < 2;
            }
            const total = Math.max(1, Math.ceil(maximum / Math.max(list.clientWidth, 1)) + 1);
            const current = maximum - position < 2 ? total : Math.floor(position / Math.max(list.clientWidth, 1)) + 1;
            if (page) {
                page.textContent = page.dataset.kkPageLabel.replace('%1', current).replace('%2', total);
            }
            if (pause) {
                pause.hidden = reduced.matches;
            }
        }

        function move(step) {
            const maximum = list.scrollWidth - list.clientWidth;
            const position = Math.abs(list.scrollLeft);
            const direction = getComputedStyle(list).direction === 'rtl' ? -1 : 1;
            const behavior = reduced.matches ? 'auto' : 'smooth';
            if (loop && ((step < 0 && position < 2) || (step > 0 && maximum - position < 2))) {
                list.scrollTo({left: step < 0 ? direction * maximum : 0, behavior});
            } else {
                list.scrollBy({left: step * direction * list.clientWidth, behavior});
            }
        }

        function schedule() {
            window.clearInterval(timer);
            if (autoDelay > 0 && !reduced.matches && !paused && !pointerOver && !controls.hidden &&
                !root.contains(document.activeElement) && !document.hidden) {
                timer = window.setInterval(() => {
                    move(1);
                }, autoDelay);
            }
        }

        function resize() {
            const columns = Math.max(1, Math.min(Number(root.dataset.kkBrandColumns), Math.floor(list.clientWidth / 128)));
            list.style.setProperty('--kk-brand-columns', columns);
            update();
            schedule();
        }
        controls.addEventListener('click', (event) => {
            const button = event.target.closest('[data-kk-brand-step]');
            if (button && !button.disabled) {
                move(Number(button.dataset.kkBrandStep));
            }
        });
        if (pause) {
            pause.addEventListener('click', () => {
                paused = !paused;
                pause.setAttribute('aria-pressed', String(paused));
                schedule();
            });
            root.addEventListener('pointerenter', () => { pointerOver = true; schedule(); });
            root.addEventListener('pointerleave', () => { pointerOver = false; schedule(); });
            root.addEventListener('focusin', schedule);
            root.addEventListener('focusout', () => window.setTimeout(schedule, 0));
            document.addEventListener('visibilitychange', schedule);
            reduced.addEventListener('change', () => { update(); schedule(); });
        }
        if (root.dataset.kkBrandDrag === '1') {
            drag(list);
        }
        list.addEventListener('scroll', update, {passive: true});
        if (window.ResizeObserver) {
            new ResizeObserver(resize).observe(list);
        } else {
            window.addEventListener('resize', resize, {passive: true});
        }
        resize();
    }

    function drag(list) {
        let start;
        let moved = false;
        list.addEventListener('pointerdown', (event) => {
            if (event.pointerType === 'mouse' && event.button === 0) {
                start = {x: event.clientX, scroll: list.scrollLeft, id: event.pointerId};
                moved = false;
            }
        });
        list.addEventListener('pointermove', (event) => {
            if (start?.id !== event.pointerId || (!moved && Math.abs(start.x - event.clientX) < 6)) {
                return;
            }
            if (!moved) {
                list.setPointerCapture(event.pointerId);
                list.classList.add('kk-brands__items--dragging');
                moved = true;
            }
            list.scrollLeft = start.scroll + start.x - event.clientX;
        });
        const end = () => {
            start = null;
            list.classList.remove('kk-brands__items--dragging');
        };
        list.addEventListener('pointerup', end);
        list.addEventListener('pointercancel', end);
        list.addEventListener('pointerleave', () => {
            if (!moved) {
                end();
            }
        });
        list.addEventListener('dragstart', (event) => event.preventDefault());
        list.addEventListener('click', (event) => {
            if (moved && event.detail > 0) {
                event.preventDefault();
                moved = false;
            }
        }, true);
    }

    function localUrl(value, base) {
        if (!value) {
            return null;
        }
        try {
            const url = new URL(value, base);
            return /^https?:$/.test(url.protocol) && url.origin === new URL(base).origin &&
                !url.username && !url.password ? url : null;
        } catch (error) {
            return null;
        }
    }

    function menuActivation(anchor, event, directory) {
        const activate = event.type === 'keydown'
            ? !event.repeat && !event.isComposing && (event.key === 'Enter' || event.key === ' ')
            : event.button === 0;
        if (!anchor || event.defaultPrevented || !activate || event.metaKey || event.ctrlKey ||
            event.shiftKey || event.altKey || anchor.hasAttribute('download') || (anchor.target && anchor.target !== '_self')) {
            return false;
        }
        const url = localUrl(anchor.href, directory.href);
        const path = (value) => value.replace(/\/$/, '');
        return !!url && !url.search && !url.hash && path(url.pathname) === path(directory.pathname);
    }

    function popup(dialog) {
        const directory = localUrl(dialog.dataset.kkBrandPopup, window.location.href);
        if (!directory || typeof dialog.showModal !== 'function' || !window.fetch || !window.DOMParser ||
            !window.AbortController) {
            return;
        }
        const nav = '.kk-brand-menu-item, nav[data-action="navigation"], [x-data^="initMenuDesktop"] nav, ' +
            '[x-data^="initMobileMenu"] nav';
        const results = dialog.querySelector('[data-kk-popup-items]');
        const status = dialog.querySelector('[data-kk-popup-status]');
        const input = dialog.querySelector('[data-kk-popup-search]');
        const filter = dialog.querySelector('[data-kk-popup-filter]');
        const alphabet = dialog.querySelector('[data-kk-popup-letters]');
        const close = dialog.querySelector('[autofocus]');
        const endpoint = new URL(directory.href);
        endpoint.searchParams.set('kk_brand_popup', '1');
        let brands;
        let trigger;
        let controller;

        function render() {
            if (!brands) {
                return;
            }
            let shown = 0;
            brands.forEach(({row, label, initial}) => {
                const visible = matches(label, initial, input.value, alphabet?.value || '');
                row.hidden = !visible;
                shown += Number(visible);
            });
            status.textContent = shown > 0 ? '' : dialog.dataset.kkEmpty;
        }

        function readBrands(html) {
            const source = new DOMParser().parseFromString(html, 'text/html');
            return [...source.querySelectorAll('[data-kk-brand-popup-source] [data-kk-brand-item]')].flatMap((item) => {
                const anchor = item.querySelector('a[href]');
                const link = localUrl(anchor?.getAttribute('href'), directory.href);
                if (!link || !item.dataset.kkLabel) {
                    return [];
                }
                const row = document.createElement('li');
                const tile = document.createElement('a');
                const label = document.createElement('span');
                tile.href = link.href;
                tile.className = 'kk-brands__tile';
                label.textContent = item.dataset.kkLabel;
                const image = item.querySelector('img');
                const src = localUrl(image?.getAttribute('src'), directory.href);
                if (dialog.dataset.kkPopupLogos === '1' && src) {
                    const logo = document.createElement('img');
                    logo.src = src.href;
                    logo.alt = image.getAttribute('alt') || '';
                    logo.loading = 'lazy';
                    logo.width = Number(dialog.dataset.kkPopupLogoWidth);
                    logo.height = Number(dialog.dataset.kkPopupLogoHeight);
                    logo.style.inlineSize = logo.width + 'px';
                    logo.style.blockSize = logo.height + 'px';
                    tile.append(logo);
                }
                tile.append(label);
                if (dialog.dataset.kkPopupCounts === '1' && /^\d+$/.test(item.dataset.kkCount || '')) {
                    const count = document.createElement('span');
                    count.textContent = '(' + item.dataset.kkCount + ')';
                    tile.append(count);
                }
                row.append(tile);
                return [{row, label: item.dataset.kkLabel, initial: item.dataset.kkInitial}];
            });
        }

        function addLetters() {
            if (!alphabet || !brands.length) {
                return;
            }
            const present = new Set(brands.map((brand) => brand.initial).filter(Boolean));
            const letters = alphabet.dataset.kkEmptyLetters === '1' ? [...'ABCDEFGHIJKLMNOPQRSTUVWXYZ', ...present] : [...present];
            const options = [...new Set(letters)].map((letter) => {
                const option = document.createElement('option');
                option.value = letter;
                option.textContent = letter;
                option.disabled = !present.has(letter);
                return option;
            });
            alphabet.append(...options);
        }

        async function load() {
            const request = new AbortController();
            controller = request;
            status.textContent = dialog.dataset.kkLoading;
            try {
                const response = await window.fetch(endpoint.href, {credentials: 'same-origin', redirect: 'error',
                    headers: {Accept: 'text/html'}, signal: request.signal});
                if (!response.ok || !response.headers.get('Content-Type')?.includes('text/html')) {
                    throw new Error('Brand directory unavailable');
                }
                const html = await response.text();
                if (controller !== request || !dialog.open) {
                    return;
                }
                brands = readBrands(html);
                results.replaceChildren(...brands.map((brand) => brand.row));
                filter.hidden = brands.length === 0;
                addLetters();
                render();
                if (brands.length && document.activeElement === close) {
                    input.focus();
                }
            } catch (error) {
                if (controller === request && dialog.open) {
                    status.textContent = dialog.dataset.kkError;
                }
            }
        }

        document.querySelectorAll('a[href]').forEach((anchor) => {
            if (anchor.closest(nav) && menuActivation(anchor, {button: 0}, directory)) {
                anchor.setAttribute('aria-haspopup', 'dialog');
            }
        });
        function openFromMenu(event) {
            const anchor = event.target.closest?.('a[href]');
            if (!anchor?.closest(nav) || !menuActivation(anchor, event, directory) || dialog.open) {
                return;
            }
            try {
                dialog.showModal();
            } catch (error) {
                return;
            }
            event.preventDefault();
            // The Luma menu also handles Enter and Space. Only consume a key
            // when this dialog opened successfully for the focused brand link.
            if (event.type === 'keydown') event.stopPropagation();
            trigger = anchor;
            if (brands) {
                (brands.length ? input : close).focus();
            } else {
                load();
            }
        }
        document.addEventListener('click', openFromMenu, true);
        document.addEventListener('keydown', openFromMenu, true);
        input.addEventListener('input', render);
        alphabet?.addEventListener('change', render);
        dialog.addEventListener('close', () => {
            if (dialog.open) {
                return;
            }
            controller?.abort();
            controller = null;
            if (trigger?.isConnected) {
                trigger.focus({preventScroll: true});
            }
            trigger = null;
        });
    }

    function start() {
        document.querySelectorAll('[data-kk-brand-popup]').forEach(popup);
        document.querySelectorAll('[data-kk-brands]').forEach((root) => {
            const controls = root.querySelector('[data-kk-brands-controls]');
            if (controls) {
                (root.dataset.kkBrandMode === 'slider' ? slider : listing)(root, controls);
            }
        });
    }

    if (typeof module !== 'undefined' && module.exports) {
        module.exports = {matches, localUrl, menuActivation, popup};
    } else if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', start, {once: true});
    } else {
        start();
    }
}());
