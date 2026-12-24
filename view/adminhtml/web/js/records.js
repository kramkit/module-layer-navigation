define(['mage/translate'], function ($t) {
    'use strict';

    const validKey = (key) => /^[a-z][a-z0-9_-]{0,63}$/.test(key);
    const object = (value) => value && typeof value === 'object' && !Array.isArray(value);
    const imagePath = /^wysiwyg\/(?:[a-z0-9_-]+\/)*[a-z0-9_.-]+\.(?:png|jpe?g|webp|gif|avif)$/i;
    const priceRange = /^[0-9]+(?:\.[0-9]+)?-(?:[0-9]+(?:\.[0-9]+)?)?$/;
    const placements = [
        {value: 'before', label: $t('Prepend the filter text')},
        {value: 'after', label: $t('Append the filter text')},
        {value: 'replace', label: $t('Use filter text alone')},
    ];
    const robots = ['inherit', 'INDEX,FOLLOW', 'INDEX,NOFOLLOW', 'NOINDEX,FOLLOW', 'NOINDEX,NOFOLLOW'].map(
        (value) => ({value, label: value === 'inherit' ? $t('Inherit') : value})
    );
    const canonicals = [
        {value: 'inherit', label: $t('Inherit')},
        {value: 'current', label: $t('Keep the filters and page number')},
        {value: 'pure', label: $t('Link to the listing without extra filters')},
        {value: 'first', label: $t('Keep filters and link to page one')},
        {value: 'first_value', label: $t('Keep only the first value from each filter')},
        {value: 'brand', label: $t('Keep the brand only')},
        {value: 'path', label: $t('Keep the path and drop the query string')},
    ];

    function parse(text) {
        const data = JSON.parse(text.trim() || '{}');
        if (!object(data) || Object.entries(data).some(([key, row]) => !validKey(key) || !object(row))) {
            throw new Error('Invalid records');
        }
        return data;
    }

    function change(text, original, key, row) {
        const data = parse(text);
        if (!validKey(key) || !object(row) || (key !== original && Object.hasOwn(data, key))) {
            throw new Error('Invalid or duplicate record');
        }
        if (original) delete data[original];
        data[key] = row;
        return JSON.stringify(data);
    }

    function remove(text, selected) {
        const data = parse(text);
        selected.forEach((key) => delete data[key]);
        return JSON.stringify(data);
    }

    function categories(record) {
        return record.categories?.length ? record.categories : record.category ? [record.category] : [];
    }

    function conditionValue(attribute, value) {
        if (attribute === 'kk_stock' && ['in', 'out'].includes(value)) return value;
        if (attribute === 'price' && priceRange.test(value)) return value;
        if (attribute !== 'price' && /^\d+$/.test(value) && Number.isSafeInteger(Number(value))) return Number(value);
        throw new Error($t('Select valid filter values.'));
    }

    function node(tag, text) {
        const item = document.createElement(tag);
        if (text !== undefined) item.textContent = text;
        return item;
    }

    function button(label, action) {
        const item = node('button', label);
        item.type = 'button';
        item.className = 'action-default';
        item.addEventListener('click', action);
        return item;
    }

    function control(label, input) {
        const row = node('div');
        row.className = 'admin__field';
        const name = node('label', label + ' ');
        name.className = 'admin__field-label';
        name.append(input);
        row.append(name);
        return row;
    }

    function input(type, value, maxLength) {
        const item = node('input');
        item.type = type;
        item.value = value ?? '';
        item.className = 'admin__control-text';
        if (maxLength) item.maxLength = maxLength;
        return item;
    }

    function textarea(value) {
        const item = node('textarea', value ?? '');
        item.className = 'admin__control-textarea';
        item.rows = 2;
        item.maxLength = 6000;
        return item;
    }

    function select(rows, values, multiple = false, placeholder = $t('Select an option')) {
        const item = node('select');
        item.className = multiple ? 'admin__control-multiselect' : 'admin__control-select';
        item.multiple = multiple;
        if (multiple) item.size = Math.min(8, Math.max(3, rows.length));
        fill(item, rows, values, placeholder);
        return item;
    }

    function fill(select, rows, values, placeholder) {
        const wanted = values.filter((value) => value !== null && value !== undefined).map(String);
        const available = new Set(rows.map((row) => String(row.value)));
        const missing = wanted.filter((value) => value !== '' && !available.has(value)).map(
            (value) => ({value, label: $t('Unavailable') + ' (' + value + ')'})
        );
        select.replaceChildren();
        if (!select.multiple) select.add(new Option(placeholder, ''));
        [...rows, ...missing].forEach(({value, label}) => {
            select.add(new Option(label, value, false, wanted.includes(String(value))));
        });
        if (!select.multiple && (!wanted.length || wanted[0] === '')) select.value = '';
    }

    function values(select) {
        return Array.from(select.selectedOptions, (option) => option.value).filter((value) => value !== '');
    }

    function toggle(label, value) {
        const checkbox = node('input');
        checkbox.type = 'checkbox';
        checkbox.checked = value;
        const name = node('label');
        name.append(checkbox, ' ' + label);
        return {checkbox, name};
    }

    function categoryTree(rows, selected) {
        const tree = node('ul');
        const lookup = new Map();
        const remaining = new Set(selected.map(String));
        const boxes = [];
        for (const row of rows) {
            const key = String(row.value);
            const entry = node('li');
            const item = toggle(row.label || key, remaining.delete(key));
            boxes.push([key, item.checkbox]);
            entry.append(item.name);
            const path = row.path.split('/');
            const parent = lookup.get(path[path.length - 2]);
            const list = parent || tree;
            const children = node('ul');
            children.className = 'admin__field-control';
            entry.append(children);
            list.append(entry);
            lookup.set(key, children);
        }
        for (const key of remaining) {
            const entry = node('li');
            const item = toggle($t('Unavailable category') + ' (' + key + ')', true);
            boxes.push([key, item.checkbox]);
            entry.append(item.name);
            tree.append(entry);
        }
        return {tree, selected: () => boxes.filter(([, box]) => box.checked).map(([key]) => Number(key))};
    }

    async function json(url, options) {
        const response = await fetch(url, options);
        const data = await response.json();
        if (!response.ok || data.error) throw new Error(data.error || $t('The request failed. Try again.'));
        return data;
    }

    function editorSchema(form, data, record, config, choices, status) {
        const fields = {};
        function panel(title) {
            const section = node('fieldset');
            section.className = 'admin__fieldset';
            section.append(node('legend', title));
            form.append(section);
            return section;
        }
        let section = panel(config.landing ? $t('When this page applies') : $t('Which option this applies to'));
        const add = (key, label, element) => {
            fields[key] = element;
            section.append(control(label, element));
            return element;
        };
        const bool = (key, label, defaultValue) => {
            const item = toggle(label, record[key] ?? defaultValue);
            fields[key] = item.checkbox;
            const row = node('div');
            row.className = 'admin__field';
            row.append(item.name);
            section.append(row);
            return row;
        };

        let settings;
        if (config.landing) {
            const storefronts = add('stores', $t('Store views'), select(data.stores, record.stores ?? [], true));
            section.append(node('p', $t('Leave store views unselected to use every store view in this configuration scope.')));

            const tree = categoryTree(data.categories, categories(record));
            const category = node('fieldset');
            category.append(node('legend', $t('Categories')), tree.tree);
            section.append(category);

            const filters = conditions(data, record.conditions ?? {}, choices, status);
            section.append(filters.element);
            bool('strict', $t('Use this page only for the specified selections'), true);
            bool('inherit_empty', $t('Fill blank fields with content from selected options'), true);
            if (Object.hasOwn(record, 'inherit_category_description')) {
                bool('inherit_category_description', $t('Use the category description when this page has none'), true);
            } else {
                add('inherit_category_description', $t('Fallback to category text'), select([
                    {value: '1', label: $t('Keep when the rule description is empty')},
                    {value: '0', label: $t('Hide when the rule description is empty')},
                ], [], false, $t('Use composition settings')));
            }
            settings = () => {
                const selected = tree.selected();
                if (!selected.length) throw new Error($t('Select at least one category.'));
                const conditionMap = filters.read();
                const stores = values(storefronts).map(Number);
                const result = {categories: selected, conditions: conditionMap};
                if (stores.length) result.stores = stores;
                const inherit = fields.inherit_category_description;
                if (inherit.type === 'checkbox') result.inherit_category_description = inherit.checked;
                else if (inherit.value !== '') result.inherit_category_description = inherit.value === '1';
                return result;
            };
        } else {
            const attribute = add('attribute', $t('Attribute'), select(data.attributes, [record.attribute]));
            const option = add('option', $t('Option'), select([], []));
            const alias = add('alias', $t('Custom path segment'), input('text', record.alias, 60));
            bool('featured', $t('Featured option'), false);
            const productIcon = bool('pdp', $t('Place the option image beside the product name'), false);
            function update(selected) {
                const code = attribute.value;
                productIcon.hidden = !code || data.brandAttributes.includes(code) || code === 'price' || code === 'cat';
                loadValues(code, option, selected, choices, status);
            }
            attribute.addEventListener('change', () => update([]));
            update([record.option]);
            settings = () => {
                const value = option.value;
                if (!attribute.value || option.disabled || value === '' || !/^\d+$/.test(value)) {
                    throw new Error($t('Select an attribute and an option.'));
                }
                if (alias.value && (!/^[\p{L}\p{N}_-]{1,60}$/u.test(alias.value) || /^o\d+$/.test(alias.value))) {
                    throw new Error($t('Enter a valid URL alias.'));
                }
                return {
                    attribute: attribute.value,
                    option: Number(value),
                    pdp: !productIcon.hidden && fields.pdp.checked,
                };
            };
        }

        section = panel($t('Heading and introduction'));
        const title = add('title', $t('Title'), input('text', record.title, 6000));
        const description = add('description', $t('Description'), textarea(record.description));
        const priority = add('priority', $t('Priority'), input('number', record.priority ?? 0));
        priority.min = '0';
        priority.step = '1';
        add('placement', $t('Combine with existing text'), select(placements, [record.placement || (config.landing ? 'replace' : 'after')]));

        section = panel($t('Content around the product list'));
        const topText = add('top', $t('Text above products'), textarea(record.top));
        const bottomText = add('bottom', $t('Text below products'), textarea(record.bottom));
        let mixed;
        for (const position of ['top', 'bottom']) {
            const key = position + '_block';
            const cms = add(key, position === 'top' ? $t('CMS block above products') : $t('CMS block below products'),
                select(data.blocks, [record[key]], false, $t('Leave this block empty')));
            const edit = node('a');
            edit.target = '_blank';
            edit.rel = 'noopener';
            const ambiguous = node('p', $t('Choose a store view to edit this CMS block.'));
            section.append(edit, ambiguous);
            if (position === 'top' && config.landing) {
                mixed = bool('mixed_display', $t('Show the top CMS block together with products'), record.top_block ? false : true);
            }
            function update() {
                if (position === 'top' && mixed) mixed.hidden = !cms.value;
                const block = data.blocks.find(({value}) => value === cms.value);
                const url = block?.liveview || block?.edit;
                edit.hidden = !url;
                ambiguous.hidden = !block?.ambiguous;
                if (url) {
                    edit.href = url;
                    edit.textContent = block.liveview ? $t('Open in Hyvä CMS Liveview') : $t('Open CMS block in Magento');
                } else {
                    edit.removeAttribute('href');
                }
            }
            cms.addEventListener('change', update);
            update();
        }

        section = panel($t('Listing image'));
        const image = add('image', $t('Media image path'), input('text', record.image, 512));
        const alt = add('image_alt', $t('Image description'), input('text', record.image_alt, 6000));
        const upload = node('input');
        upload.type = 'file';
        upload.accept = 'image/png,image/jpeg,image/gif,image/webp,image/avif';
        section.append(control($t('Upload image'), upload));
        upload.addEventListener('change', async () => {
            if (!upload.files.length) return;
            upload.disabled = true;
            status.textContent = $t('Uploading image…');
            const payload = new FormData();
            payload.append('form_key', window.FORM_KEY);
            payload.append('image', upload.files[0]);
            try {
                const result = await json(config.upload, {method: 'POST', body: payload});
                image.value = result.path;
                updatePreview();
                status.textContent = '';
            } catch (error) {
                status.textContent = error.message;
            } finally {
                upload.disabled = false;
                upload.value = '';
            }
        });

        section = panel($t('Search appearance'));
        const metaDescription = add('meta_description', $t('Meta description'), textarea(record.meta_description));
        const metaTitle = add('meta_title', $t('Meta title'), input('text', record.meta_title, 6000));
        add('meta_keywords', $t('Meta keywords'), textarea(record.meta_keywords));
        if (config.landing) {
            section = panel($t('Crawler and sitemap controls'));
            add('robots', $t('Robots directive'), select(robots, [record.robots ?? 'inherit']));
            add('canonical', $t('Preferred URL format'), select(canonicals, [record.canonical ?? 'inherit']));
            add('canonical_path', $t('Canonical path in this store'), input('text', record.canonical_path, 2048));
            section.append(node('p', $t('Enter the path of a working filtered listing in this store.')));
            bool('sitemap', $t('Include the indexable filtered listing in the sitemap'), false);
        }

        const preview = node('section');
        const updatePreview = () => {
            const headings = [title.value, description.value, topText.value];
            preview.replaceChildren(node('h4', $t('Content preview')));
            headings.filter(Boolean).forEach((text, i) => preview.append(node(i === 0 ? 'strong' : 'p', text)));
            if (data.media && imagePath.test(image.value.trim())) {
                const picture = node('img');
                picture.width = 200;
                picture.src = data.media + image.value.trim();
                picture.alt = alt.value;
                preview.append(picture);
            }
            for (const position of ['top', 'bottom']) {
                const block = fields[position + '_block'];
                if (block.value) preview.append(node('p', $t('CMS block') + ' · ' + block.selectedOptions[0].textContent));
            }
            if (bottomText.value) preview.append(node('p', bottomText.value));
            if (metaTitle.value) preview.append(node('strong', metaTitle.value));
            if (metaDescription.value) preview.append(node('p', metaDescription.value));
        };
        form.append(preview);
        form.addEventListener('input', updatePreview);
        form.addEventListener('change', updatePreview);
        updatePreview();

        return () => {
            if (upload.disabled) throw new Error($t('Wait for the image upload to finish.'));
            if (image.value.trim() && !imagePath.test(image.value.trim())) {
                throw new Error($t('Use a supported image path under wysiwyg/.'));
            }
            if (!/^\d+$/.test(priority.value) || !Number.isSafeInteger(Number(priority.value))) {
                throw new Error($t('Enter a nonnegative whole-number priority.'));
            }
            const result = {...settings(), priority: Number(priority.value)};
            for (const [key, field] of Object.entries(fields)) {
                if (Object.hasOwn(result, key) || ['stores', 'option', 'inherit_category_description'].includes(key)) continue;
                if (field.type === 'checkbox' && !field.closest('.admin__field')?.hidden) result[key] = field.checked;
                else if (field.type !== 'checkbox' && field.value.trim() !== '') result[key] = field.value.trim();
            }
            return result;
        };
    }

    function loadValues(code, select, selected, choices, status) {
        const request = choices(code);
        select.dataset.loading = String((Number(select.dataset.loading) || 0) + 1);
        const version = select.dataset.loading;
        select.disabled = true;
        fill(select, [], [], $t('Loading options…'));
        request.then(
            (rows) => {
                if (select.dataset.loading !== version) return;
                fill(select, rows, selected, $t('Select an option'));
                select.disabled = false;
            },
            () => {
                if (select.dataset.loading !== version) return;
                fill(select, [], [], $t('Options could not be loaded.'));
                status.textContent = $t('Options could not be loaded. Select the attribute again.');
            }
        );
    }

    function conditions(data, stored, choices, status) {
        const element = node('fieldset');
        const rows = node('div');
        element.append(node('legend', $t('Filter conditions')), rows, button($t('Add condition'), () => add('', [])));
        const controls = new Set();

        function add(code, selected) {
            const row = node('div');
            const attribute = select(data.filters, [code]);
            const options = select([], [], true);
            const range = textarea('');
            range.placeholder = '100-250';
            const choicesField = control($t('Values'), options);
            const rangeField = control($t('Price ranges, one per line'), range);
            const entry = {attribute, options, range};
            controls.add(entry);
            row.append(control($t('Filter'), attribute), choicesField, rangeField, button($t('Remove condition'), () => {
                controls.delete(entry);
                row.remove();
            }));
            rows.append(row);
            function update(values) {
                const filter = attribute.value;
                choicesField.hidden = filter === 'price';
                rangeField.hidden = filter !== 'price';
                if (filter === 'price') range.value = values.join('\n');
                else loadValues(filter, options, values, choices, status);
            }
            attribute.addEventListener('change', () => update([]));
            update(selected);
        }

        Object.entries(stored).forEach(([attribute, selected]) => add(attribute, selected));
        return {
            element,
            read() {
                const conditions = {};
                for (const {attribute, options, range} of controls) {
                    const code = attribute.value;
                    const selected = code === 'price'
                        ? range.value.split(/\r?\n/).map((value) => value.trim()).filter(Boolean)
                        : values(options);
                    if (!code || !selected.length || (code !== 'price' && options.disabled)) {
                        throw new Error($t('Select a filter and at least one value for each condition.'));
                    }
                    if (Object.hasOwn(conditions, code)) throw new Error($t('Each filter can appear only once.'));
                    Object.defineProperty(conditions, code, {
                        value: selected.map((value) => conditionValue(code, value)), enumerable: true,
                    });
                }
                return conditions;
            },
        };
    }

    function init(config, host) {
        const field = document.getElementById(config.field);
        if (!field) return;
        const status = node('p');
        status.setAttribute('role', 'status');
        const list = node('div');
        const editor = node('div');
        const selected = new Set();
        host.append(list, editor, status);
        let catalog;
        const choicesCache = new Map();

        function loadCatalog() {
            catalog ??= json(config.catalog).catch((error) => {
                catalog = undefined;
                throw error;
            });
            return catalog;
        }

        function choices(data, code) {
            if (!code) return Promise.resolve([]);
            if (code === 'kk_categories') return Promise.resolve(data.categories.filter(({level}) => level > 1));
            if (!choicesCache.has(code)) {
                const url = new URL(config.catalog, window.location.href);
                url.searchParams.set('attribute', code);
                choicesCache.set(code, json(url).then((result) => result.choices).catch((error) => {
                    choicesCache.delete(code);
                    throw error;
                }));
            }
            return choicesCache.get(code);
        }

        function save(value) {
            if (field.disabled || field.readOnly) return;
            field.value = value;
            field.dispatchEvent(new Event('input', {bubbles: true}));
            field.dispatchEvent(new Event('change', {bubbles: true}));
            status.textContent = $t('Pending changes. Save Config to apply them.');
        }

        async function edit(original, record) {
            const snapshot = field.value;
            const form = node('fieldset');
            form.className = 'admin__fieldset';
            form.append(node('legend', original ? $t('Edit record') : $t('New record')));
            editor.replaceChildren(form);
            status.textContent = $t('Loading editor…');
            try {
                const data = await loadCatalog();
                if (!editor.contains(form) || field.disabled || snapshot !== field.value) return;
                status.textContent = '';
                const key = input('text', original, 64);
                form.append(control($t('Record identifier'), key), node('p', $t('Use lowercase letters, digits, hyphens or underscores. Start with a letter.')));
                const read = editorSchema(form, data, record, config, (code) => choices(data, code), status);
                form.append(button($t('Apply record'), () => {
                    if (snapshot !== field.value || field.disabled || field.readOnly) return;
                    try {
                        const name = key.value.trim();
                        const stored = parse(snapshot);
                        if (!validKey(name) || (name !== original && Object.hasOwn(stored, name))) {
                            throw new Error($t('Choose a valid, unique record identifier.'));
                        }
                        const next = read();
                        if (!config.landing && Object.entries(stored).some(([id, row]) => id !== original
                            && row.attribute === next.attribute && (row.option === next.option || (next.alias && row.alias === next.alias)))) {
                            throw new Error($t('This option or URL alias already has a record for the selected attribute.'));
                        }
                        save(change(snapshot, original, name, next));
                    } catch (error) {
                        status.textContent = error.message;
                    }
                }), button($t('Cancel'), () => editor.replaceChildren()));
                key.focus();
            } catch (error) {
                form.replaceChildren();
                status.textContent = error.message;
            }
        }

        function render() {
            selected.clear();
            list.replaceChildren();
            editor.replaceChildren();
            status.textContent = '';
            if (field.disabled || field.readOnly) {
                list.append(node('p', $t('Clear the scope inheritance checkbox to edit these records.')));
                return;
            }
            let data;
            try {
                data = parse(field.value);
            } catch {
                status.textContent = $t('The saved records could not be loaded.');
                return;
            }
            const table = node('table');
            table.className = 'admin__table-secondary';
            const headers = table.createTHead().insertRow();
            [$t('Select'), $t('Record identifier'), $t('Title'), $t('Actions')].forEach((text) => {
                headers.append(node('th', text));
            });
            const removeButton = button($t('Remove selected rows'), () => {
                if (selected.size && window.confirm($t('Remove selected records from this configuration?'))) {
                    save(remove(field.value, selected));
                }
            });
            removeButton.disabled = true;
            const body = table.createTBody();
            Object.entries(data).forEach(([key, row]) => {
                const line = body.insertRow();
                const checkbox = node('input');
                checkbox.type = 'checkbox';
                checkbox.setAttribute('aria-label', key);
                checkbox.addEventListener('change', () => {
                    if (checkbox.checked) selected.add(key);
                    else selected.delete(key);
                    removeButton.disabled = !selected.size;
                });
                line.insertCell().append(checkbox);
                line.insertCell().textContent = key;
                line.insertCell().textContent = row.title || '';
                line.insertCell().append(button($t('Edit'), () => edit(key, row)), button($t('Remove'), () => {
                    if (window.confirm($t('Remove this record from this configuration?'))) save(remove(field.value, [key]));
                }));
            });
            list.append(table, button($t('Add record'), () => edit('', {})), removeButton);
        }

        field.addEventListener('input', render);
        field.addEventListener('change', render);
        new MutationObserver(render).observe(field, {attributes: true, attributeFilter: ['disabled', 'readonly']});
        render();
    }

    init.ui = {node, button, control, input, textarea, select, toggle, values, json, loadValues};
    init.helpers = {parse, change, remove, categories, conditionValue};
    return init;
});
