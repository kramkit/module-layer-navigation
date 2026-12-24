define(['mage/translate'], function ($t) {
    'use strict';

    const decimal = /^-?\d{1,12}(?:\.\d{1,4})?$/;

    function element(tag, text) {
        const node = document.createElement(tag);
        if (text) node.textContent = text;
        return node;
    }

    function choice(options, value) {
        const select = element('select');
        select.className = 'admin__control-select';
        Object.entries(options).forEach(([key, label]) => {
            const option = element('option', label);
            option.value = key;
            option.selected = key === value;
            select.append(option);
        });
        return select;
    }

    function input(type, value) {
        const control = element('input');
        control.type = type;
        if (type === 'checkbox') {
            control.checked = value;
        } else {
            control.className = 'admin__control-text';
            control.value = value ?? '';
            if (type === 'number') control.step = 'any';
        }
        return control;
    }

    function labelled(label, control) {
        const field = element('div');
        field.className = 'admin__field';
        const wrapper = element('label');
        wrapper.append(element('span', label), control);
        field.append(wrapper);
        return field;
    }

    function action(label, disabled, invoke) {
        const button = element('button', label);
        button.type = 'button';
        button.className = 'action-default';
        button.disabled = disabled;
        button.addEventListener('click', invoke);
        return button;
    }

    return function (config, host) {
        const stored = document.getElementById(config.field);
        if (!stored) return;
        const locked = () => stored.disabled || stored.readOnly;
        const fields = element('div');
        const status = element('p');
        status.setAttribute('role', 'status');
        host.append(fields, status);
        let value = stored.value;

        function render(message = '') {
            fields.replaceChildren();
            status.textContent = message;
            value = stored.value;
            let snapshot = value;
            let rows;
            try {
                rows = JSON.parse(value.trim() || '{}');
                if (!rows || typeof rows !== 'object' || Array.isArray(rows) ||
                    Object.values(rows).some((row) => !row || typeof row !== 'object' ||
                        (Array.isArray(row) && row.length !== 0))) {
                    throw new Error('Invalid range settings');
                }
            } catch {
                status.textContent = $t('The saved decimal range settings could not be loaded.');
                return;
            }

            function persist(redraw = false) {
                snapshot = value = stored.value = JSON.stringify(rows);
                stored.dispatchEvent(new Event('input', {bubbles: true}));
                stored.dispatchEvent(new Event('change', {bubbles: true}));
                const message = $t('Save Config to apply your decimal range changes.');
                if (redraw) render(message);
                else status.textContent = message;
            }

            function canEdit() {
                if (locked()) return false;
                if (snapshot === stored.value) return true;
                render();
                return false;
            }

            Object.entries(rows).forEach(([code, saved]) => {
                // Older configuration values can represent empty settings as an empty array.
                const row = rows[code] = {...saved};
                const group = element('fieldset');
                group.className = 'admin__fieldset';
                group.disabled = locked();
                group.append(element('legend', config.attributes[code] ?? code));
                const controls = [
                    ['mode', $t('How shoppers enter a range'), choice({
                        slider_fields: $t('Drag Handles and Enter Bounds'), intervals: $t('Choose a Preset Range'),
                        fields: $t('Enter Bounds'), slider: $t('Drag Handles'),
                    }, row.mode ?? 'slider_fields')],
                    ['min', $t('Minimum'), input('number', row.min)],
                    ['max', $t('Maximum'), input('number', row.max)],
                    ['step', $t('Amount per slider step'), input('number', row.step ?? 0.1)],
                    ['unit', $t('Unit'), input('text', row.unit)],
                    ['unit_position', $t('Unit placement'), choice({
                        before: $t('Before the number'), after: $t('After the number'),
                    }, row.unit_position ?? 'after')],
                    ['hide_zero_fraction', $t('Drop decimal zeros from whole numbers'), input('checkbox', row.hide_zero_fraction ?? true)],
                ];
                controls.forEach(([key, label, control]) => {
                    if (key === 'unit') control.maxLength = 48;
                    if (key === 'step') control.min = '0.0001';
                    group.append(labelled(label, control));
                    control.addEventListener('change', () => {
                        if (!canEdit()) return;
                        if (control.type === 'number') {
                            const next = control.value;
                            const invalid = control.validity.badInput || (next !== '' && (
                                !decimal.test(next) ||
                                (key === 'step' && Number(next) <= 0) ||
                                (key === 'min' && row.max != null && Number(next) >= Number(row.max)) ||
                                (key === 'max' && row.min != null && Number(next) <= Number(row.min))
                            ));
                            if (invalid) {
                                control.value = row[key] ?? (key === 'step' ? '0.1' : '');
                                status.textContent = $t('Use ordered numeric bounds and a positive step with up to four decimal places.');
                                return;
                            }
                        }
                        if (control.type === 'number' && control.value === '') delete row[key];
                        else row[key] = control.type === 'checkbox' ? control.checked : control.value;
                        persist();
                    });
                });
                group.append(action($t('Remove attribute'), locked(), () => {
                    if (!canEdit()) return;
                    delete rows[code];
                    persist(true);
                }));
                fields.append(group);
            });

            const available = Object.fromEntries(Object.entries(config.attributes).filter(
                ([code]) => !Object.hasOwn(rows, code)
            ));
            const attribute = choice(available, null);
            const disabled = locked() || Object.keys(available).length === 0 || Object.keys(rows).length >= 30;
            attribute.disabled = disabled;
            fields.append(labelled($t('Decimal attribute'), attribute), action($t('Add attribute'), disabled, () => {
                if (!canEdit() || !attribute.value) return;
                rows[attribute.value] = {};
                persist(true);
            }));
        }

        const sync = () => { if (stored.value !== value) render(); };
        stored.addEventListener('input', sync);
        stored.addEventListener('change', sync);
        new MutationObserver(() => render()).observe(stored, {attributes: true, attributeFilter: ['disabled', 'readonly']});
        render();
    };
});
