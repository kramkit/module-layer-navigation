define(['mage/translate', 'KramKit_LayerNavigation/js/records'], function ($t, records) {
    'use strict';

    const {node, button, control, input, textarea, select, toggle, values, json, loadValues} = records.ui;
    const options = (labels) => Object.entries(labels).map(([value, label]) => ({value, label}));
    const inherit = $t('Inherit');
    const directive = [
        {value: 'inherit', label: inherit},
        ...['INDEX,FOLLOW', 'INDEX,NOFOLLOW', 'NOINDEX,FOLLOW', 'NOINDEX,NOFOLLOW'].map((value) => ({value, label: value})),
    ];
    const canonical = options({
        inherit,
        current: $t('Keep the filters and page number'),
        pure: $t('Link to the listing without extra filters'),
        first: $t('Keep filters and link to page one'),
        first_value: $t('Keep only the first value from each filter'),
        brand: $t('Keep the brand only'),
        path: $t('Keep the path and drop the query string'),
    });
    const nofollow = options({auto: $t('Auto'), true: $t('Yes'), false: $t('No')});
    const placement = options({
        inherit,
        before: $t('Prepend the filter text'),
        after: $t('Append the filter text'),
        replace: $t('Use filter text alone'),
        off: $t('Disabled'),
    });
    const assets = options({inherit, add: $t('Add'), replace: $t('Replace'), off: $t('Disabled')});

    function parse(raw) {
        const data = JSON.parse(raw.trim() || '{}');
        if (!data || typeof data !== 'object' || Array.isArray(data)) throw new Error($t('The saved policy could not be loaded.'));
        return data;
    }

    function flag(value) {
        return value === 'true' ? true : value === 'false' ? false : value;
    }

    function fieldset(parent, title) {
        const section = node('fieldset');
        section.className = 'admin__fieldset';
        section.append(node('legend', title));
        parent.append(section);
        return section;
    }

    function controls(parent) {
        const readers = new Map();
        function register(key, label, element, read) {
            parent.append(control(label, element));
            readers.set(key, read);
            return element;
        }
        return {
            select(key, label, rows, value, placeholder = inherit, read = (value) => value) {
                const item = select(rows, [value == null ? '' : String(value)], false, placeholder);
                return register(key, label, item, () => item.value === '' ? undefined : read(item.value));
            },
            text(key, label, value, limit, placeholder = '') {
                const item = input('text', value, limit);
                item.placeholder = placeholder;
                return register(key, label, item, () => item.value === '' ? undefined : item.value);
            },
            separator(key, label, value, limit) {
                const custom = toggle($t('Set a custom separator'), value !== undefined);
                const item = input('text', value, limit);
                item.disabled = !custom.checkbox.checked;
                custom.checkbox.addEventListener('change', () => item.disabled = !custom.checkbox.checked);
                parent.append(custom.name);
                register(key, label, item, () => item.disabled ? undefined : item.value);
            },
            sources(key, label, rows, value) {
                const all = toggle($t('Use all matching attributes'), value === undefined);
                const item = select(rows, value ?? [], true);
                item.disabled = all.checkbox.checked;
                all.checkbox.addEventListener('change', () => item.disabled = all.checkbox.checked);
                parent.append(all.name);
                register(key, label, item, () => item.disabled ? undefined : values(item));
            },
            read() {
                return Object.fromEntries(Array.from(readers, ([key, read]) => [key, read()])
                    .filter(([, value]) => value !== undefined));
            },
        };
    }

    function collection(section, addLabel, initialRows, editor) {
        const list = node('div');
        const rows = new Set();
        function add(initialRow) {
            const element = node('fieldset');
            element.className = 'admin__fieldset';
            const read = editor(element, initialRow);
            rows.add(read);
            element.append(button($t('Remove'), () => {
                rows.delete(read);
                element.remove();
            }));
            list.append(element);
        }
        section.append(list, button(addLabel, () => add([])));
        initialRows.forEach(add);
        return () => Array.from(rows, (read) => read());
    }

    function unique(entries, message) {
        const result = Object.fromEntries(entries);
        if (entries.length !== Object.keys(result).length || entries.some(([key]) => !key)) throw new Error(message);
        return result;
    }

    function seo(form, current, data) {
        const yesNo = nofollow.filter(({value}) => value !== 'auto');
        const urls = controls(fieldset(form, $t('Preferred listing URLs')));
        urls.select('canonical', $t('Preferred URL format'), canonical, current.canonical);
        urls.select('canonical_on_noindex', $t('Output a canonical on noindex pages'), yesNo, current.canonical_on_noindex,
            inherit, flag);
        const overrides = controls(fieldset(form, $t('Preferred URLs by listing type')));
        const contexts = current.canonical_by_context ?? {};
        overrides.select('category', $t('Category listings'), canonical, contexts.category);
        overrides.select('brand', $t('Brand listings'), canonical, contexts.brand);
        overrides.select('all_products', $t('All Products listing'), canonical, contexts.all_products);

        const crawling = controls(fieldset(form, $t('Crawler instructions')));
        crawling.select('single', $t('Robots when one filter is applied'), directive, current.single);
        crawling.select('multiple', $t('Robots when several filters are applied'), directive, current.multiple);
        crawling.select('paged', $t('Robots beyond page one'), directive, current.paged);
        crawling.select('nofollow', $t('Mark option links nofollow'), nofollow, current.nofollow, inherit, flag);
        crawling.select('prefer_listing_rules', $t('Prefer the matched page rule for titles, metadata and robots'), yesNo,
            current.prefer_listing_rules, inherit, flag);

        const pages = controls(fieldset(form, $t('Pagination signals and snippets')));
        pages.select('title_page_number', $t('Put the page number in the search title'), yesNo, current.title_page_number, inherit, flag);
        pages.select('description_page_number', $t('Put the page number in the search description'), yesNo,
            current.description_page_number, inherit, flag);
        pages.separator('separator', $t('Default text separator'), current.separator, 6000);
        pages.select('pagination_links', $t('Add rel=prev and rel=next tags'), yesNo, current.pagination_links, inherit, flag);

        const attributes = collection(fieldset(form, $t('Robots overrides by filter')), $t('Add attribute rule'),
            Object.entries(current.attributes ?? {}), (element, [code, row = {}]) => {
                const config = controls(element);
                config.select('attribute', $t('Filter'), data.filters, code, $t('Select an option'));
                config.select('single', $t('Robots for one selected value'), directive, row.single);
                config.select('multiple', $t('Robots for several selected values'), directive, row.multiple);
                config.select('nofollow', $t('Mark option links nofollow'), nofollow, row.nofollow, inherit, flag);
                return () => {
                    const {attribute: key, ...rule} = config.read();
                    return [key, rule];
                };
            });
        return () => ({
            ...urls.read(),
            ...crawling.read(),
            ...pages.read(),
            canonical_by_context: overrides.read(),
            attributes: unique(attributes(), $t('Select a different filter for each attribute rule.')),
        });
    }

    function composition(form, current, data) {
        const body = controls(fieldset(form, $t('Listing content')));
        body.sources('source_attributes', $t('Filters that contribute page text and media'), data.attributes, current.source_attributes);
        body.select('title_placement', $t('How filter text changes the page heading'), placement, current.title_placement);
        body.separator('title_joiner', $t('Page heading separator'), current.title_joiner, 40);
        body.select('description_placement', $t('How filter text changes the page description'), placement, current.description_placement);
        body.separator('description_joiner', $t('Description separator'), current.description_joiner, 40);
        body.select('image_policy', $t('How to use the filter image'), assets, current.image_policy);
        body.select('top_block_policy', $t('How to use a filter CMS block above the listing'), assets, current.top_block_policy);
        body.select('use_category_description', $t('Include the original category copy'), options({
            true: $t('Yes'), false: $t('No'),
        }), current.use_category_description, inherit, flag);

        const currentMetadata = current.metadata ?? {};
        const metadata = controls(fieldset(form, $t('Search snippet and keywords')));
        metadata.sources('source_attributes', $t('Filters that contribute search metadata'), data.attributes, currentMetadata.source_attributes);
        [
            ['description', $t('Meta description placement'), $t('Separator for search descriptions')],
            ['title', $t('Meta title placement'), $t('Meta title separator')],
            ['keywords', $t('Meta keywords placement'), $t('Meta keywords separator')],
        ].forEach(([key, position, joiner]) => {
            metadata.select(key + '_placement', position, placement, currentMetadata[key + '_placement']);
            metadata.separator(key + '_joiner', joiner, currentMetadata[key + '_joiner'], 40);
        });
        return () => ({...body.read(), metadata: metadata.read()});
    }

    function friendly(form, current, data, choices, status) {
        const inputs = controls(fieldset(form, $t('Filter link structure')));
        inputs.select('attribute_default', $t('Default filter link format'), options({
            query: $t('Query parameters'),
            friendly: $t('Path segments'),
        }), current.attribute_default ?? 'query');
        inputs.text('key', $t('Prefix before filter segments'), current.key, 32, 'f');
        inputs.select('include_attribute', $t('When filter names go in the path'), options({
            false: $t('Only when needed to identify the attribute'), true: $t('Always'),
        }), current.include_attribute ?? true, inherit, flag);
        inputs.select('join', $t('Separator between selected values'), options({'+': '+', ',': ','}), current.join ?? '+');
        inputs.select('slug_replacement', $t('Separator for spaces and punctuation'), options({'-': '-', '_': '_'}),
            current.slug_replacement, $t('No replacement'));
        inputs.select('suffix', $t('Link extension'), options({'.html': '.html', '.htm': '.htm'}), current.suffix, $t('No suffix'));
        const exclude = textarea((current.exclude ?? []).join('\n'));
        form.append(control($t('Paths to leave unchanged, one per line'), exclude));

        const urlAttributes = data.attributes.filter(({value}) => /^[a-z][a-z0-9_]{0,59}$/.test(value)
            && !['p', 'q', 'id', 'cat', 'price', 'form_key', 'product_list_order', 'product_list_dir', 'product_list_mode',
                'product_list_limit', 'kk_format', 'kk_categories', 'kk_stock', 'kk_new', 'kk_sale', 'kk_rating'].includes(value));
        const attributes = collection(fieldset(form, $t('Link format by attribute')), $t('Add attribute rule'),
            Object.entries(current.attributes ?? {}), (element, [code, stored]) => {
                const rows = controls(element);
                const attribute = rows.select('attribute', $t('Attribute'), urlAttributes, code, $t('Select an option'));
                const mode = rows.select('mode', $t('Link format'), options({
                    default: $t('Use default mode'), friendly: $t('Build path from attribute code'),
                    alias: $t('Use attribute alias'), query: $t('Use query parameters'),
                }), typeof stored === 'string' ? 'alias' : stored === false ? 'query' : stored === true ? 'friendly' : 'default');
                const alias = rows.text('alias', $t('Attribute alias'), typeof stored === 'string' ? stored : '', 512);
                function update() {
                    alias.disabled = mode.value !== 'alias';
                }
                mode.addEventListener('change', update);
                update();
                return () => {
                    if (mode.value === 'alias' && !alias.value.trim()) throw new Error($t('Enter an attribute alias.'));
                    const value = {friendly: true, alias: alias.value.trim(), query: false}[mode.value];
                    return [attribute.value, value];
                };
            });
        const aliases = collection(fieldset(form, $t('Option URL aliases')), $t('Add option alias'),
            Object.entries(current.option_aliases ?? {}).flatMap(([code, rows]) => Object.entries(rows)
                .map(([id, value]) => [code, id, value])), (element, [code, id, value]) => {
                const rows = controls(element);
                const attribute = rows.select('attribute', $t('Attribute'), urlAttributes, code, $t('Select an option'));
                const option = select([], []);
                const alias = rows.text('alias', $t('Option alias'), value, 512);
                element.insertBefore(control($t('Option'), option), alias.closest('.admin__field'));
                attribute.addEventListener('change', () => loadValues(attribute.value, option, [], choices, status));
                loadValues(attribute.value, option, [id], choices, status);
                return () => {
                    if (!attribute.value || option.disabled || !/^\d+$/.test(option.value) || !alias.value.trim()) {
                        throw new Error($t('Select an attribute and option and enter its URL alias.'));
                    }
                    return [attribute.value, option.value, alias.value.trim()];
                };
            });
        return () => {
            const optionAliases = new Map();
            for (const [code, option, alias] of aliases()) {
                if (!optionAliases.has(code)) optionAliases.set(code, []);
                optionAliases.get(code).push([option, alias]);
            }
            const result = inputs.read();
            return {
                ...result,
                exclude: exclude.value.split(/\r?\n/).map((line) => line.trim()).filter(Boolean),
                attributes: unique(attributes().filter(([, value]) => value !== undefined),
                    $t('Select a different attribute for each URL rule.')),
                option_aliases: Object.fromEntries(Array.from(optionAliases,
                    ([code, rows]) => [code, unique(rows, $t('Each option can have only one alias.'))])),
            };
        };
    }

    function init(config, host) {
        const field = document.getElementById(config.field);
        if (!field) return;
        const form = node('div');
        const status = node('p');
        status.setAttribute('role', 'status');
        host.append(form, status);
        const cache = new Map();
        let catalog;
        let version = 0;
        let renderedValue;

        function choices(code) {
            if (!code) return Promise.resolve([]);
            if (!cache.has(code)) {
                const url = new URL(config.catalog, window.location.href);
                url.searchParams.set('attribute', code);
                cache.set(code, json(url).then(({choices}) => choices).catch((error) => {
                    cache.delete(code);
                    throw error;
                }));
            }
            return cache.get(code);
        }

        async function render() {
            const request = ++version;
            renderedValue = field.value;
            form.replaceChildren();
            status.textContent = '';
            if (field.disabled || field.readOnly) {
                form.append(node('p', $t('Clear the scope inheritance checkbox to edit these settings.')));
                return;
            }
            try {
                const stored = parse(renderedValue);
                catalog ??= json(config.catalog).catch((error) => {
                    catalog = undefined;
                    throw error;
                });
                const data = await catalog;
                if (request !== version) return;
                const builders = {seo, composition, url: friendly};
                const read = builders[config.mode](form, stored, data, choices, status);
                form.append(button($t('Apply settings'), () => {
                    if (field.disabled || field.readOnly || request !== version) return;
                    if (renderedValue !== field.value) {
                        render();
                        return;
                    }
                    try {
                        renderedValue = field.value = JSON.stringify(read());
                        field.dispatchEvent(new Event('input', {bubbles: true}));
                        field.dispatchEvent(new Event('change', {bubbles: true}));
                        status.textContent = $t('Pending changes. Save Config to apply them.');
                    } catch (error) {
                        status.textContent = error.message;
                    }
                }));
            } catch (error) {
                if (request !== version) return;
                status.textContent = error.message;
                if (!catalog) form.append(button($t('Retry'), render));
            }
        }

        const sync = () => { if (field.value !== renderedValue) render(); };
        field.addEventListener('input', sync);
        field.addEventListener('change', sync);
        new MutationObserver(render).observe(field, {attributes: true, attributeFilter: ['disabled', 'readonly']});
        render();
    }

    init.helpers = {parse, unique, flag};
    return init;
});
