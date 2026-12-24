define(['jquery', 'mage/translate'], function ($, $t) {
    'use strict';

    const panels = {sidebar: $t('Beside the Product List'), top: $t('Across the Product List Header')};
    const position = {sidebar: 'side_position', top: 'top_position'};
    const options = (items) => Object.entries(items).map(([value, label]) => [value, label]);
    const inherit = $t('Use general setting');
    const yesNo = {inherit, yes: $t('Yes'), no: $t('No')};
    const visibility = {
        show: $t('Whenever eligible'), hide: $t('Never show'),
        hide_single: $t('Hide if one option has results'), hide_redundant: $t('Hide an unselected filter if its only matching option covers every result')
    };
    const eligible = {
        0: $t('No'), 1: $t('Filterable (with results)'), 2: $t('Filterable (no results)')
    };
    const inputNames = {select: $t('Dropdown'), multiselect: $t('Multiple select'), boolean: $t('Yes/No')};
    const generic = $t('The request failed. Please try again.');

    function element(tag, text, className) {
        const node = document.createElement(tag);
        if (text) node.textContent = text;
        if (className) node.className = className;
        return node;
    }

    function button(label, handle, disabled = false) {
        const control = element('button', label, 'action-default');
        control.type = 'button';
        control.disabled = disabled;
        control.addEventListener('click', handle);
        return control;
    }

    function select(choices, value, handle) {
        const input = element('select', null, 'admin__control-select');
        choices.forEach(([id, label]) => input.add(new Option(label, id)));
        input.value = value;
        input.addEventListener('change', () => handle(input.value));
        return input;
    }

    function label(title, control) {
        const node = element('label');
        node.append(element('span', title), control);
        return node;
    }

    function parse(text) {
        const map = JSON.parse(text.trim() || '{}');
        if (!map || Array.isArray(map) || typeof map !== 'object' ||
            Object.values(map).some((val) => !val || typeof val !== 'object' || Array.isArray(val))) {
            throw new Error('Invalid profiles');
        }
        return Object.assign(Object.create(null), map);
    }

    function inPanels(item, row, defaultPlacement) {
        const enabled = item.special
            ? row.enabled === 'yes' || (row.enabled !== 'no' && item.enabled)
            : (item.eligible.category || item.eligible.search) && row.visibility !== 'hide';
        if (!enabled) return [];
        const placement = !row.placement || row.placement === 'inherit' ? defaultPlacement : row.placement;
        return placement === 'both' ? Object.keys(panels) : [placement];
    }

    function panelOrder(items, map, panel, defaultPlacement) {
        const order = (item) => {
            const row = map[item.value] || {};
            return row[position[panel]] ?? row.position ?? item.position ?? Infinity;
        };
        return items.filter((item) => inPanels(item, map[item.value] || {}, defaultPlacement).includes(panel))
            .sort((a, b) => order(a) - order(b) || (a.special ? 1 : 0) - (b.special ? 1 : 0))
            .map((item) => item.value);
    }

    function place(map, item, from, to, before, items, defaultPlacement) {
        if (from === to && before === item.value) return;
        const row = map[item.value] ??= {};
        const next = new Set(inPanels(item, row, defaultPlacement));
        next.delete(from);
        if (to) next.add(to);
        if (from !== to) {
            if (next.size) {
                row.placement = next.size === 2 ? 'both' : next.values().next().value;
                if (item.special && !inPanels(item, row, defaultPlacement).length) row.enabled = 'yes';
                if (!item.special && row.visibility === 'hide') delete row.visibility;
            } else {
                row[item.special ? 'enabled' : 'visibility'] = item.special ? 'no' : 'hide';
            }
        }

        if (to) {
            const order = panelOrder(items, map, to, defaultPlacement).filter((code) => code !== item.value);
            const index = order.indexOf(before);
            order.splice(index < 0 ? order.length : index, 0, item.value);
            order.forEach((code, index) => {
                (map[code] ??= {})[position[to]] = 10 * (index + 1);
            });
        }
    }

    function setOptional(row, key, value, numeric) {
        if (value === '') {
            delete row[key];
        } else {
            row[key] = numeric ? Number(value) : value;
        }
    }

    function ids(value) {
        return value.trim().split(/[\s,]+/).filter(Boolean).map(Number);
    }

    function init(config, root) {
        const field = document.getElementById(config.field);
        if (!field) return;
        const initial = field.value;
        const initiallyDisabled = field.disabled;
        const items = [...config.attributes, ...config.special.map((item) => ({...item, special: true}))];
        const byCode = new Map(items.map((item) => [item.value, item]));
        const placementField = document.getElementById(config.field.replace(/profiles_attributes$/, 'presentation_placement'));
        const defaultPlacement = () => placementField?.value || config.placement || 'sidebar';
        const main = element('fieldset', null, 'kk-profile-controls');
        const board = element('div');
        const source = element('details', null, 'kk-profile-json');
        const status = element('p');
        status.setAttribute('role', 'status');
        source.append(element('summary', $t('Advanced JSON')));
        field.before(source);
        source.append(field);
        root.classList.add('kk-profile-board');
        root.append(status, main);
        const form = field.form;
        let selected = '';
        let dragged = null;
        let query = '';
        let submitting = false;
        let map;
        const eligibilityDrafts = new Map();
        const eligibilitySaves = new Set();
        const optionCache = new Map();

        function dirty() {
            return eligibilityDrafts.size > 0 || eligibilitySaves.size > 0 || field.disabled !== initiallyDisabled ||
                (!field.disabled && field.value !== initial);
        }

        function updateStatus() {
            status.textContent = dirty() ? $t('You have unsaved filter changes.') : '';
        }

        function sync(render = false) {
            field.value = JSON.stringify(map);
            updateStatus();
            if (render) draw();
        }

        async function request(operation, item, data = {}) {
            const formKey = form?.querySelector('input[name="form_key"]')?.value || window.FORM_KEY;
            const response = await fetch(config.eligibilityUrl, {
                method: 'POST',
                headers: {'X-Requested-With': 'XMLHttpRequest'},
                body: new URLSearchParams({form_key: formKey, operation, attribute: item.value, ...data})
            });
            const result = await response.json();
            if (!response.ok) throw new Error(result.error || generic);
            return result;
        }

        function changePanel(item, from, to, before, focusPanel = true) {
            if (to && !item.special && !item.eligible.category && !item.eligible.search) {
                open(item.value);
                document.getElementById('kk-filter-eligibility')?.focus();
                return;
            }
            place(map, item, from, to, before, items, defaultPlacement());
            if (focusPanel) selected = '';
            sync(true);
            const cards = [...main.querySelectorAll('[data-kk-filter-card]')];
            (cards.find((node) => node.dataset.kkFilterCard === item.value &&
                node.closest('[data-kk-panel]')?.dataset.kkPanel === (to || 'available'))
                ?.querySelector('button') || main.querySelector('input[type="search"]'))?.focus();
        }

        function open(code) {
            selected = code;
            draw();
            main.querySelector('.kk-profile-editor h3')?.focus();
        }

        function eligibility(item, editor) {
            const display = element('fieldset', null, 'kk-profile-eligibility');
            display.id = 'kk-filter-eligibility';
            display.tabIndex = -1;
            display.append(element('legend', $t('Magento filter eligibility')));
            const values = eligibilityDrafts.get(item.value) || item.eligible;
            const category = select(options(eligible), values.category, modified);
            const search = select([['0', $t('No')], ['1', $t('Yes')]], values.search, modified);
            const categoryLocked = !config.editEligibility || item.locked.includes('is_filterable');
            const searchLocked = !config.editEligibility || item.locked.includes('is_filterable_in_search');
            category.disabled = categoryLocked || eligibilitySaves.has(item.value);
            search.disabled = searchLocked || eligibilitySaves.has(item.value);

            const outcome = element('p');
            outcome.setAttribute('role', 'status');
            const save = button($t('Save global eligibility'), async () => {
                const payload = {
                    category: category.value, search: search.value,
                    previous_category: item.eligible.category, previous_search: item.eligible.search
                };
                eligibilitySaves.add(item.value);
                save.disabled = true;
                category.disabled = search.disabled = true;
                let message;
                try {
                    const result = await request('save', item, payload);
                    item.eligible = result.eligible;
                    message = $t('Magento filter eligibility saved.');
                    eligibilityDrafts.delete(item.value);
                } catch (error) {
                    outcome.textContent = error instanceof SyntaxError ? generic : error.message;
                } finally {
                    eligibilitySaves.delete(item.value);
                    updateStatus();
                }
                if (message) {
                    draw();
                    const result = main.querySelector('.kk-profile-eligibility [role="status"]');
                    if (result) result.textContent = message;
                    return;
                }
                category.disabled = categoryLocked;
                search.disabled = searchLocked;
                modified();
            }, !eligibilityDrafts.has(item.value) || eligibilitySaves.has(item.value));

            function modified() {
                const values = {category: Number(category.value), search: Number(search.value)};
                if (values.category === item.eligible.category && values.search === item.eligible.search) {
                    eligibilityDrafts.delete(item.value);
                } else {
                    eligibilityDrafts.set(item.value, values);
                }
                save.disabled = !eligibilityDrafts.has(item.value);
                updateStatus();
            }

            display.append(label($t('Use in layered navigation'), category),
                label($t('Use in search results layered navigation'), search),
                element('p', $t('Magento applies these settings to every store view.')),
                save, outcome);
            editor.append(display);
        }

        function fieldSelect(section, row, key, title, choices, redraw = false) {
            const values = options(choices);
            const control = select(values, row[key] ?? values[0][0], (value) => {
                row[key] = value;
                if (redraw) {
                    const index = [...control.closest('.kk-profile-editor').querySelectorAll('select')].indexOf(control);
                    sync(true);
                    main.querySelectorAll('.kk-profile-editor select')[index]?.focus();
                } else {
                    sync();
                }
            });
            section.append(label(title, control));
        }

        function numeric(section, row, key, title, minimum = 0, maximum = Number.MAX_SAFE_INTEGER) {
            const input = element('input', null, 'admin__control-text');
            input.type = 'number';
            input.min = String(minimum);
            input.max = String(maximum);
            input.placeholder = inherit;
            input.value = row[key] ?? '';
            input.addEventListener('change', () => {
                if (!input.reportValidity()) return;
                setOptional(row, key, input.value, true);
                sync();
                if (['position', 'side_position', 'top_position'].includes(key)) drawBoard();
            });
            section.append(label(title, input));
        }

        function textField(section, row, key, title, limit) {
            const input = element(key === 'help_text' ? 'textarea' : 'input', null, 'admin__control-text');
            input.maxLength = limit;
            input.value = row[key] ?? '';
            input.addEventListener('change', () => {
                setOptional(row, key, input.value, false);
                sync();
            });
            section.append(label(title, input));
        }

        function featureOptions(section, item, row) {
            const control = element('select', null, 'admin__control-multiselect');
            const status = element('span', $t('Loading options…'));
            control.multiple = true;
            control.size = 5;
            control.hidden = true;
            section.append(label($t('Options to put first'), control), status);
            if (!optionCache.has(item.value)) {
                optionCache.set(item.value, request('options', item).then((result) => result.options)
                    .catch((error) => {
                        optionCache.delete(item.value);
                        throw error;
                    }));
            }
            optionCache.get(item.value).then((values) => {
                values.filter(({value}) => value > 0).forEach(({value, label}) => {
                    control.add(new Option(label, value, false, (row.featured || []).includes(value)));
                });
                control.hidden = !control.options.length;
                status.textContent = control.hidden ? $t('This attribute has no options.') : '';
            }).catch(() => { status.textContent = $t('Could not load attribute options. Reopen the editor to retry.'); });
            control.addEventListener('change', () => {
                row.featured = [...control.selectedOptions].map((option) => Number(option.value));
                sync();
            });
        }

        function idsField(section, row, key, title) {
            const input = element('input', null, 'admin__control-text');
            input.value = (row[key] || []).join(', ');
            input.addEventListener('change', () => {
                const values = ids(input.value);
                const valid = /^([\d\s,]*)$/.test(input.value) &&
                    values.every((value) => Number.isSafeInteger(value) && value > 0);
                input.setCustomValidity(valid ? '' : $t('Enter positive IDs separated by commas.'));
                if (!input.reportValidity()) {
                    input.value = (row[key] || []).join(', ');
                    input.setCustomValidity('');
                    return;
                }
                row[key] = [...new Set(values)];
                sync();
            });
            section.append(label(title, input));
        }

        function dependencies(section, row, item) {
            const rules = element('fieldset', null, 'kk-profile-dependencies');
            section.append(rules);
            function show() {
                rules.replaceChildren(element('legend', $t('Selections that make this filter available')));
                rules.append(element('p', $t('Each group needs a match. To accept any selected value for an attribute, leave its option IDs blank.')));
                (row.dependencies || []).forEach((group, index) => {
                    const controls = element('fieldset');
                    controls.append(element('legend', $t('Condition group') + ' ' + (index + 1)));
                    const choices = items.filter(({special, value}) => !special && value !== item.value);
                    Object.entries(group).forEach(([code, values]) => {
                        const entry = element('div');
                        const valuesInput = element('input', null, 'admin__control-text');
                        valuesInput.value = values.join(', ');
                        valuesInput.addEventListener('change', () => {
                            const values = ids(valuesInput.value);
                            const valid = /^[\d\s,]*$/.test(valuesInput.value) && values.every(Number.isSafeInteger);
                            valuesInput.setCustomValidity(valid ? '' : $t('Enter option IDs separated by commas.'));
                            if (valuesInput.reportValidity()) {
                                group[code] = [...new Set(values)];
                                sync();
                            } else {
                                valuesInput.value = group[code].join(', ');
                                valuesInput.setCustomValidity('');
                            }
                        });
                        entry.append(label(byCode.get(code)?.label || code, valuesInput),
                            button($t('Remove condition'), () => {
                                delete group[code];
                                if (!Object.keys(group).length) row.dependencies.splice(index, 1);
                                sync();
                                show();
                            }));
                        controls.append(entry);
                    });
                    addCondition(controls, choices.filter(({value}) => !Object.hasOwn(group, value)), (value) => {
                        group[value] = [];
                        sync();
                        show();
                    });
                    rules.append(controls);
                });
                addCondition(rules, items.filter(({special, value}) => !special && value !== item.value), (value) => {
                    (row.dependencies ??= []).push({[value]: []});
                    sync();
                    show();
                }, $t('Add condition group'));
            }
            function addCondition(section, choices, add, title = $t('Add condition')) {
                if (!choices.length) return;
                const picker = select(choices.map(({value, label}) => [value, label]), choices[0].value, () => {});
                section.append(label($t('Filter to check'), picker), button(title, () => add(picker.value)));
            }
            show();
        }

        function editor(item) {
            const section = element('section', null, 'kk-profile-editor');
            const heading = element('h3', item.label + ' (' + item.value + ')');
            heading.tabIndex = -1;
            section.append(heading, button($t('Close settings'), () => closeEditor(item)));
            const row = map[item.value] || {};
            const fields = element('div', null, 'kk-profile-fields');
            section.append(fields);
            fields.addEventListener('change', () => { map[item.value] = row; }, true);
            fields.addEventListener('click', (event) => {
                if (event.target.closest('button')) map[item.value] = row;
            }, true);

            function group(title) {
                const group = element('fieldset', null, 'kk-profile-field-group');
                group.append(element('legend', title));
                fields.append(group);
                return group;
            }

            const placement = group($t('Panel layout'));
            fieldSelect(placement, row, 'placement', $t('Show in'), {inherit, sidebar: panels.sidebar, both: $t('Beside and Above the Product List'), top: panels.top}, true);
            if (item.special) fieldSelect(placement, row, 'enabled', $t('Show built-in filter'), yesNo, true);
            numeric(placement, row, 'position', $t('Fallback order'));
            numeric(placement, row, 'top_position', $t('Order above products'));
            numeric(placement, row, 'side_position', $t('Sidebar order'));

            const shopper = group($t('Shopper controls'));
            fieldSelect(shopper, row, 'expansion', $t('Open on arrival'), {
                auto: $t('Follow the theme'), always: $t('On every device'), desktop: $t('On desktop')
            });
            if (item.special) {
                textField(shopper, row, 'label', $t('Storefront label'), 255);
            } else {
                fieldSelect(shopper, row, 'mode', $t('How selections match products'), {
                    inherit, single: $t('Allow one selection'), all: $t('Match every choice'), any: $t('Match any choice')
                });
                const displays = {inherit, labels: $t('Names only')};
                if (item.input === 'select') displays.text_swatches = $t('Swatches with text');
                if (item.input !== 'boolean') {
                    displays.images_labels = $t('Images with names');
                    displays.images = $t('Images only');
                }
                fieldSelect(shopper, row, 'display', $t('How options appear'), displays);
                fieldSelect(shopper, row, 'counts', $t('Show counts beside options'), yesNo);
            }
            textField(shopper, row, 'help_text', $t('Help for shoppers'), 1000);

            if (!item.special) {
                const optionsList = group($t('Browsing the option list'));
                if (item.input !== 'boolean') featureOptions(optionsList, item, row);
                fieldSelect(optionsList, row, 'sort', $t('Option ranking'), {
                    inherit, position: $t('Attribute Option Position'), count: $t('Highest Result Count First'), name: $t('Alphabetically by Label')
                });
                if (item.input !== 'boolean') numeric(optionsList, row, 'search_threshold', $t('Show search from this many options'));
                numeric(optionsList, row, 'limit', $t('Choices before expansion'));
                fieldSelect(optionsList, row, 'list_size', $t('Option list height'), {
                    inherit, compact: $t('Compact'), regular: $t('Regular'), tall: $t('Tall'), unrestricted: $t('Unrestricted')
                });
                numeric(optionsList, row, 'list_height', $t('Custom height (px)'), 80, 1200);

                const rules = group($t('Where and when to show'));
                fieldSelect(rules, row, 'visibility', $t('When to show this filter'), visibility, true);
                idsField(rules, row, 'include_categories', $t('Limit to category IDs'));
                idsField(rules, row, 'exclude_categories', $t('Skip category IDs'));
                dependencies(rules, row, item);
                eligibility(item, section);
            }
            if (Object.hasOwn(map, item.value)) {
                section.append(button($t('Clear filter overrides'), () => {
                    delete map[item.value];
                    sync(true);
                }));
            }
            return section;
        }

        function closeEditor(item) {
            selected = '';
            draw();
            [...main.querySelectorAll('[data-kk-filter-card]')]
                .find((card) => card.dataset.kkFilterCard === item.value)?.querySelector('button')?.focus();
        }

        function card(item, panel, order, index) {
            const node = element('li', null, 'kk-profile-card');
            node.dataset.kkFilterCard = item.value;
            const title = element('strong', item.label);
            const description = item.special ? [item.value, $t('Special filter')] :
                [item.value, inputNames[item.input], eligible[item.eligible.category],
                    item.eligible.search ? $t('Search enabled') : $t('Search disabled')];
            const identity = element('div', null, 'kk-profile-name');
            identity.append(title, element('small', description.join(' · ')));
            node.append(identity, button($t('Edit'), () => open(item.value)));
            const controls = element('div', null, 'kk-profile-actions');

            if (panel) {
                controls.append(
                    button($t('Move up'), () => changePanel(item, panel, panel, order[index - 1]), index === 0),
                    button($t('Move down'), () => changePanel(item, panel, panel, order[index + 2]), index === order.length - 1),
                    button($t('Remove'), () => changePanel(item, panel, null))
                );
            }
            for (const [destination, title] of Object.entries(panels)) {
                if (destination !== panel && !inPanels(item, map[item.value] || {}, defaultPlacement()).includes(destination)) {
                    controls.append(button($t('Add to %1').replace('%1', title),
                        () => changePanel(item, null, destination)));
                }
            }
            if (controls.childElementCount) {
                const menu = element('details', null, 'kk-profile-more');
                menu.append(element('summary', $t('Panel actions')), controls);
                node.append(menu);
            }
            node.draggable = !field.disabled && !field.readOnly;
            node.addEventListener('dragstart', (event) => {
                dragged = {item, panel};
                event.dataTransfer.effectAllowed = 'move';
                event.dataTransfer.setData('text/plain', item.value);
            });
            node.addEventListener('dragend', () => {
                dragged = null;
                main.querySelectorAll('.kk-profile-target').forEach((node) => node.classList.remove('kk-profile-target'));
            });
            return node;
        }

        function dropZone(node, panel) {
            function target(event) {
                const current = event.target.closest('[data-kk-filter-card]');
                return panel ? current || node : node;
            }
            node.addEventListener('dragover', (event) => {
                if (!dragged || field.disabled || field.readOnly) return;
                event.preventDefault();
                event.dataTransfer.dropEffect = 'move';
                main.querySelectorAll('.kk-profile-target').forEach((node) => node.classList.remove('kk-profile-target'));
                target(event).classList.add('kk-profile-target');
            });
            node.addEventListener('dragleave', (event) => target(event).classList.remove('kk-profile-target'));
            node.addEventListener('drop', (event) => {
                if (!dragged || field.disabled || field.readOnly) return;
                event.preventDefault();
                target(event).classList.remove('kk-profile-target');
                const {item, panel: from} = dragged;
                dragged = null;
                if (from || panel) changePanel(item, from, panel, target(event).dataset.kkFilterCard);
            });
        }

        function candidates() {
            const list = element('ul');
            const section = element('section');
            section.dataset.kkPanel = 'available';
            const search = element('input', null, 'admin__control-text');
            search.type = 'search';
            search.value = query;
            const outside = items.filter((item) => !inPanels(item, map[item.value] || {}, defaultPlacement()).length);
            function filter() {
                query = search.value;
                const phrase = query.toLocaleLowerCase().trim();
                const matches = outside.filter(({value, label}) => (label + ' ' + value).toLocaleLowerCase().includes(phrase));
                list.replaceChildren(...matches.slice(0, 25).map((item) => card(item, null, [], 0)));
                if (!matches.length) list.append(element('li', $t('No matching filters.')));
                if (matches.length > 25) list.append(element('li', $t('Search to see more matching attributes.')));
            }
            search.addEventListener('input', filter);
            section.append(element('h3', $t('Filters outside both panels')), label($t('Search unused filters by name or code'), search), list);
            dropZone(section, null);
            filter();
            return section;
        }

        function drawBoard() {
            const layout = element('div', null, 'kk-profile-panels');
            layout.append(candidates());
            for (const [panel, title] of Object.entries(panels)) {
                const column = element('section');
                column.dataset.kkPanel = panel;
                const order = panelOrder(items, map, panel, defaultPlacement());
                const list = element('ul');
                order.forEach((code, index) => list.append(card(byCode.get(code), panel, order, index)));
                if (!order.length) list.append(element('li', $t('This panel has no filters.')));
                const head = element('h3', title);
                head.append(element('span', String(order.length), 'kk-panel-count'));
                column.append(head, list);
                dropZone(column, panel);
                layout.append(column);
            }
            board.replaceChildren(layout);
        }

        function draw() {
            main.disabled = field.disabled || field.readOnly;
            main.replaceChildren(element('legend', $t('Arrange storefront filters')));
            main.append(element('p', $t('Drag a filter to a panel or use its panel actions. Save Config applies changes to the current scope.')));
            if (main.disabled) main.append(element('p', $t('Clear the inheritance checkbox to arrange filters in this scope.')));
            try {
                map = parse(field.value);
            } catch (error) {
                main.append(element('p', $t('Fix the saved profile data to arrange filters here.'), 'message-error'));
                source.open = true;
                return;
            }
            if (selected && byCode.has(selected)) main.append(editor(byCode.get(selected)));
            drawBoard();
            main.append(board);
            updateStatus();
        }

        field.addEventListener('input', draw);
        field.addEventListener('change', draw);
        placementField?.addEventListener('change', draw);
        new MutationObserver(draw).observe(field, {attributes: true, attributeFilter: ['disabled', 'readonly']});
        $(form).on('afterValidate', () => {
            if (eligibilityDrafts.size || eligibilitySaves.size) {
                document.getElementById('kk-filter-eligibility')?.focus();
            }
            submitting = !eligibilityDrafts.size && !eligibilitySaves.size;
        });
        window.addEventListener('beforeunload', (event) => {
            if (!submitting && dirty()) {
                event.preventDefault();
                event.returnValue = '';
            }
        });
        draw();
    }

    init.helpers = {parse, inPanels, panelOrder, place, setOptional};
    return init;
});
