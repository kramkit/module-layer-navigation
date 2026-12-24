define(['mage/translate'], function ($t) {
    'use strict';

    function node(tag, text) {
        const element = document.createElement(tag);
        if (text) element.textContent = text;
        return element;
    }

    function button(label, action) {
        const element = node('button', label);
        element.type = 'button';
        element.className = 'action-default';
        element.addEventListener('click', action);
        return element;
    }

    function field(label, input) {
        const wrapper = node('div');
        wrapper.className = 'admin__field';
        const control = node('label');
        control.append(node('span', label), input);
        wrapper.append(control);
        return wrapper;
    }

    function text(value, maxLength, type = 'text') {
        const input = node('input');
        input.type = type;
        input.className = 'admin__control-text';
        input.value = value ?? '';
        input.maxLength = maxLength;
        return input;
    }

    function select(options, value, multiple = false) {
        const element = node('select');
        element.className = multiple ? 'admin__control-multiselect' : 'admin__control-select';
        element.multiple = multiple;
        const selected = multiple ? new Set(value.map(String)) : new Set([value]);
        Object.entries(options).forEach(([id, label]) => {
            const option = node('option', label);
            option.value = id;
            option.selected = selected.has(id);
            element.append(option);
        });
        return element;
    }

    function checkbox(checked) {
        const input = node('input');
        input.type = 'checkbox';
        input.checked = checked;
        return input;
    }

    function parse(value) {
        const data = JSON.parse(value.trim() || '{}');
        if (!data || typeof data !== 'object' || Array.isArray(data) ||
            Object.entries(data).some(([key, row]) => !/^[a-z][a-z0-9_-]{0,47}$/.test(key) ||
                !row || !Array.isArray(row.members))) {
            throw new Error('Invalid groups');
        }
        return data;
    }

    function update(data, original, code, row) {
        if (!/^[a-z][a-z0-9_-]{0,47}$/.test(code) || (code !== original && Object.hasOwn(data, code))) {
            throw new Error($t('Enter a unique group code starting with a lowercase letter.'));
        }
        if (!row.label || !row.attribute || row.members.length < 2 || row.members.length > 32) {
            throw new Error($t('Enter a label and pick 2 to 32 options from one attribute.'));
        }
        if (!/^[\p{L}\p{N}_-]{1,48}$/u.test(row.alias) || !Number.isSafeInteger(row.position) || row.position < 0) {
            throw new Error($t('Enter an alias using letters, numbers, hyphens or underscores and a nonnegative position.'));
        }
        if ((row.color && !/^#[\da-f]{6}$/i.test(row.color)) || (row.color && row.swatch_text)) {
            throw new Error($t('Enter a swatch color in #RRGGBB format or enter swatch text.'));
        }
        const conflict = Object.entries(data).some(([key, item]) => key !== original &&
            row.enabled && item.enabled !== false && item.attribute === row.attribute &&
            ((item.alias ?? key) === row.alias || row.members.some((id) => item.members.includes(id))));
        if (conflict) {
            throw new Error($t('An enabled group already uses this alias or one of these options on the attribute.'));
        }
        if (original) delete data[original];
        data[code] = row;
        return JSON.stringify(data);
    }

    function init(config, host) {
        const input = document.getElementById(config.field);
        if (!input) return;
        const locked = () => input.disabled || input.readOnly;
        const list = node('div');
        const editor = node('div');
        const status = node('p');
        status.setAttribute('role', 'status');
        host.append(list, editor, status);

        function save(value) {
            input.value = value;
            input.dispatchEvent(new Event('change', {bubbles: true}));
            status.textContent = $t('Save Config to apply your group changes.');
        }

        function edit(original, record) {
            const snapshot = input.value;
            const code = text(original, 48);
            const label = text(record.label, 120);
            const alias = text(record.alias, 48);
            const position = text(record.position ?? 0, 10, 'number');
            position.min = '0';
            const color = text(record.color, 7);
            color.placeholder = '#RRGGBB';
            const swatch = text(record.swatch_text, 24);
            const enabled = checkbox(record.enabled !== false);
            const featured = checkbox(Boolean(record.featured));
            const available = Object.entries(config.attributes).map(([key, attribute]) => [key, attribute.name]);
            if (record.attribute && !Object.hasOwn(config.attributes, record.attribute)) {
                available.push([record.attribute, record.attribute]);
            }
            const attribute = select(Object.fromEntries([['', $t('Select an attribute')], ...available]),
                record.attribute ?? '');
            const memberField = node('div');
            let members;
            function setOptions(selected) {
                const options = {...config.attributes[attribute.value]?.options};
                selected.forEach((id) => {
                    if (!Object.hasOwn(options, id)) options[id] = id;
                });
                members = select(options, selected, true);
                memberField.replaceChildren(field($t('Values to combine'), members));
            }
            attribute.addEventListener('change', () => setOptions([]));
            setOptions(record.members ?? []);
            const labels = node('details');
            labels.append(node('summary', $t('Names by store view')));
            const translations = Object.keys({...record.labels, ...config.stores}).map((store) => {
                const value = text(record.labels?.[store], 120);
                labels.append(field(config.stores[store] ?? store, value));
                return [store, value];
            });
            const membersSection = node('fieldset');
            const presentation = node('fieldset');
            const placement = node('fieldset');
            for (const section of [membersSection, presentation, placement]) section.className = 'admin__fieldset';
            membersSection.append(node('legend', $t('Combine attribute values')), field($t('Attribute'), attribute), memberField);
            presentation.append(node('legend', $t('Group appearance')),
                field($t('Group name'), label), labels, field($t('Swatch color'), color), field($t('Swatch text'), swatch));
            placement.append(node('legend', $t('Group visibility and links')), field($t('Enabled'), enabled),
                field($t('Featured'), featured), field($t('Position'), position), field($t('Group code'), code), field($t('Custom path segment'), alias));
            editor.replaceChildren(
                membersSection, presentation, placement,
                button($t('Apply group'), () => {
                    if (locked() || snapshot !== input.value) return;
                    try {
                        save(update(parse(snapshot), original, code.value.trim(), {
                            label: label.value.trim(), attribute: attribute.value,
                            members: Array.from(members.selectedOptions, (option) => Number(option.value)),
                            alias: alias.value.trim() || code.value.trim(), position: Number(position.value),
                            color: color.value.trim(), swatch_text: swatch.value.trim(), enabled: enabled.checked,
                            featured: featured.checked, labels: Object.fromEntries(translations.map(
                                ([store, value]) => [store, value.value.trim()]
                            ).filter(([, value]) => value)),
                        }));
                    } catch (error) {
                        status.textContent = error.message;
                    }
                }),
                button($t('Cancel'), () => editor.replaceChildren())
            );
            (original ? label : attribute).focus();
        }

        function render() {
            list.replaceChildren();
            editor.replaceChildren();
            status.textContent = '';
            const snapshot = input.value;
            let data;
            try {
                data = parse(snapshot);
            } catch {
                status.textContent = $t('The saved option groups could not be loaded.');
                return;
            }
            const groups = Object.entries(data);
            const table = node('table');
            table.className = 'admin__table-secondary';
            const heading = table.createTHead().insertRow();
            [$t('Select'), $t('Code'), $t('Label'), $t('Attribute'), $t('Status'), $t('Actions')].forEach(
                (label) => heading.append(node('th', label))
            );
            const body = table.createTBody();
            const selected = new Set();
            const add = button($t('Add group'), () => edit('', {}));
            add.disabled = locked() || groups.length >= 12;
            const remove = button($t('Remove selected rows'), () => {
                if (locked() || !selected.size) return;
                if (input.value !== snapshot) {
                    render();
                    return;
                }
                if (!window.confirm($t('Remove the selected groups?'))) return;
                selected.forEach((key) => delete data[key]);
                save(JSON.stringify(data));
            });
            remove.disabled = true;
            groups.forEach(([key, row]) => {
                const line = body.insertRow();
                const mark = checkbox(false);
                mark.disabled = locked();
                mark.setAttribute('aria-label', key);
                mark.addEventListener('change', () => {
                    if (mark.checked) selected.add(key);
                    else selected.delete(key);
                    remove.disabled = !selected.size;
                });
                line.insertCell().append(mark);
                line.insertCell().textContent = key;
                line.insertCell().textContent = row.label;
                line.insertCell().textContent = config.attributes[row.attribute]?.name ?? row.attribute;
                line.insertCell().textContent = row.enabled === false ? $t('Disabled') : $t('Enabled');
                const change = button($t('Edit'), () => {
                    if (input.value === snapshot) edit(key, row);
                    else render();
                });
                change.disabled = locked();
                line.insertCell().append(change);
            });
            list.append(table, add, remove);
        }

        input.addEventListener('change', render);
        new MutationObserver(render).observe(input, {attributes: true, attributeFilter: ['disabled', 'readonly']});
        render();
    }

    return init;
});
