(function () {
    'use strict';

    function numberFormat(locale) {
        try {
            return new Intl.NumberFormat(locale, {useGrouping: false, maximumFractionDigits: 4});
        } catch (error) {
            return new Intl.NumberFormat('en', {useGrouping: false, maximumFractionDigits: 4});
        }
    }

    function parseBound(text, formatter, signed) {
        let value = text.trim().replace(/[\u061c\u200e\u200f]/g, '').replace(/\u2212/g, '-');
        if (!value) {
            return null;
        }
        for (let digit = 0; digit < 10; digit += 1) {
            value = value.split(formatter.format(digit)).join(String(digit));
        }
        const separator = formatter.formatToParts(1.1).find((part) => part.type === 'decimal')?.value;
        if (separator && separator !== '.') {
            value = value.replace(separator, '.');
        }
        if (!/^-?(?:\d{1,12}(?:\.\d{1,4})?|\.\d{1,4})$/.test(value)) {
            return NaN;
        }
        const number = Number(value);
        return signed || number >= 0 ? number : NaN;
    }

    function parameter(from, to, rate) {
        if (Number.isNaN(from) || Number.isNaN(to) || !Number.isFinite(rate) || rate <= 0) {
            return null;
        }
        if (from === null && to === null) {
            return '';
        }
        if (from !== null && to !== null && from > to) {
            [from, to] = [to, from];
        }
        const indexed = [from, to].map((value) => value === null ? null : value / rate);
        if (indexed.some((value) => value !== null && (!Number.isFinite(value) || Math.abs(value) >= 1e12))) {
            return null;
        }
        return indexed.map((value) => value === null ? '' : String(Number(value.toFixed(4)))).join('-');
    }

    function selectionUrl(base, page, code, value) {
        try {
            const url = new URL(base, page);
            if (url.origin !== new URL(page).origin || !/^https?:$/.test(url.protocol) || url.username || url.password) {
                return null;
            }
            if (value) {
                url.searchParams.set(code, value);
            } else {
                url.searchParams.delete(code);
            }
            return url;
        } catch (error) {
            return null;
        }
    }

    function initialize(panel) {
        panel.hidden = false;
        const color = panel.dataset.kkColor;
        if (/^#[a-f0-9]{6}$/i.test(color)) panel.style.setProperty('--kk-range-color', color);
        const formatter = numberFormat(panel.dataset.kkLocale);
        const signed = panel.dataset.kkPrice !== '1';
        const rate = Number(panel.dataset.kkRate);
        const inputs = ['from', 'to'].map((bound) => panel.querySelector('[data-kk-bound="' + bound + '"]'));
        const sliders = ['from', 'to'].map((bound) => panel.querySelector('[data-kk-slider="' + bound + '"]'));
        const outputs = sliders.map((slider) => slider?.parentElement.querySelector('output'));
        const apply = panel.querySelector('[data-kk-range-apply]');
        const error = panel.querySelector('[data-kk-range-error]');
        if (inputs.some((input) => !input) || !apply || !error) {
            return;
        }

        const union = panel.querySelector('[data-kk-union]');
        const min = panel.dataset.kkInputMin === '' ? -Infinity : Number(panel.dataset.kkInputMin);
        const max = panel.dataset.kkInputMax === '' ? Infinity : Number(panel.dataset.kkInputMax);
        const unit = panel.dataset.kkUnit;
        const currency = panel.dataset.kkCurrency;
        const displayOptions = {
            minimumFractionDigits: panel.dataset.kkHideZeroFraction === '1' ? 0 : 2,
            maximumFractionDigits: currency ? 2 : 4,
        };
        if (currency) Object.assign(displayOptions, {style: 'currency', currency});
        const display = new Intl.NumberFormat(formatter.resolvedOptions().locale, displayOptions);
        function label(value) {
            const number = display.format(value);
            if (!unit) return number;
            return panel.dataset.kkUnitPosition === 'before' ? unit + ' ' + number : number + ' ' + unit;
        }
        union?.addEventListener('change', update);
        function update() {
            const values = inputs.map((input) => {
                const value = parseBound(input.value, formatter, signed);
                return value !== null && (value < min || value > max) ? NaN : value;
            });
            let value = parameter(values[0], values[1], rate);
            if (union?.checked && value !== null) {
                const intervals = union.dataset.kkUnion.split('|');
                if (value) intervals.push(value);
                value = Array.from(new Set(intervals)).join('|');
            }
            const url = value === null ? null :
                selectionUrl(panel.dataset.kkUrl, window.location.href, panel.dataset.kkCode, value);
            inputs.forEach((input, index) => {
                const invalid = Number.isNaN(values[index]);
                input.setAttribute('aria-invalid', invalid ? 'true' : 'false');
                if (sliders[index] && !invalid) {
                    const slider = sliders[index];
                    slider.value = values[index] ?? (index === 0 ? slider.min : slider.max);
                    const displayed = label(Number(slider.value));
                    slider.setAttribute('aria-valuetext', displayed);
                    if (outputs[index]) outputs[index].textContent = displayed;
                }
            });
            apply.setAttribute('aria-disabled', url ? 'false' : 'true');
            error.textContent = url ? '' : panel.dataset.kkInvalid;
            if (url) {
                apply.href = url.href;
            }
        }

        inputs.forEach((input, index) => {
            if (input.value !== '') {
                input.value = formatter.format(Number(input.value));
            }
            input.addEventListener('input', update);
            input.addEventListener('keydown', (event) => {
                if (event.key === 'Enter') {
                    event.preventDefault();
                    apply.click();
                }
            });
            const slider = sliders[index];
            if (slider) {
                slider.addEventListener('input', () => {
                    const other = parseBound(inputs[1 - index].value, formatter, signed);
                    const value = Number(slider.value);
                    const bounded = Number.isFinite(other) ? (index === 0 ? Math.min(value, other) :
                        Math.max(value, other)) : value;
                    input.value = formatter.format(bounded);
                    update();
                });
            }
        });
        apply.addEventListener('click', (event) => {
            if (apply.getAttribute('aria-disabled') === 'true') {
                event.preventDefault();
                event.stopPropagation();
            }
        });
        update();
    }

    function start() {
        const panels = new WeakSet();
        const scan = () => document.querySelectorAll('[data-kk-range]').forEach((panel) => {
            if (!panels.has(panel)) {
                panels.add(panel);
                initialize(panel);
            }
        });
        scan();
        new MutationObserver(scan).observe(document.body, {childList: true, subtree: true});
    }

    if (typeof module !== 'undefined' && module.exports) {
        module.exports = {numberFormat, parseBound, parameter, selectionUrl};
    } else if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', start, {once: true});
    } else {
        start();
    }
}());
