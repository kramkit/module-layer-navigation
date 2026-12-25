# KramKit Improved Layered Navigation

Free Magento 2 extension from [KramKit.com](https://kramkit.com/). Distributed under the [MIT license](LICENSE). See the [change log and rollback instructions](CHANGELOG.md) and [local verification record](docs/VERIFICATION.md) before deployment. Version `1.0.0-rc.1` is the first numbered release candidate. Verify the configuration, storefront theme and search integrations on a staging copy before deployment.

[Configuration](docs/MERCHANT.md) · [Acceptance plan](docs/PARITY.md) · [Delivery plan](docs/DELIVERY.md) · [Roadmap](docs/ROADMAP.md) · [Configuration guide](docs/configuration-map.md) · [Verification record](docs/VERIFICATION.md)

## Features

On layered category and search pages, shoppers can select several values of a filterable product attribute. Matching any selected tone and one selected fit, for example, returns each qualifying product once. Counts for a tone reflect the other filters and the search context. Each value can be removed independently. Changing a selection resets pagination and retains sorting and the search phrase.

The renderer shows labels, selected states, counts and available Magento swatches. Shoppers can search inside a long filter or expand the list to see the remaining choices. Hyvä and Luma keep their own outer navigation, mobile panels and active-filter blocks. Ordinary filter links work without JavaScript. Each theme can use instant updates or an Apply button with a live result count. Within the same listing context, AJAX updates products, filter panels, category state, listing content and SEO metadata together. Option groups, category-tree selection, friendly URLs and content rules can share this flow. Cross-context changes and responses with unsupported markup or scripts fall back to normal navigation. Product cards use the theme's native swatch controls.

The search integration supports AND within multiselect attributes, grouped options, sale, availability, date and rating filters, decimal and price ranges, and matching multiple configurable options on a single available variant. Optional features include a category tree, an All Products route, option content and landing rules, friendly URLs, brand directory and widgets, product scrolling, and a local usage report.

On PHP 8.4 and later, background filter requests can return [compact HTML](docs/LISTING.md#compact-storefront-updates). The storefront keeps the header, footer and global assets it already loaded. Exclude both `kk_format=listing` and `kk_format=json` from edge caching.

Read the [merchant guide](docs/MERCHANT.md), [special filter guide](docs/SPECIAL.md), [content settings](docs/CONTENT.md), [URL rules](docs/URL.md), [REST and command reference](docs/API.md), [GraphQL brand and usage reference](docs/GRAPHQL.md), [listing response contract](docs/LISTING.md), [scroll integration](docs/scroll-integration.md) and [analytics guide](docs/ANALYTICS.md).

## Everyday use

Use the search at the top of the settings page to jump to a matching control. Open **Panel actions** on a filter card to change its order or placement. Store scope, inheritance and Save Config work as in Magento.

The option search matches accents and case. **Only selected** narrows a list without changing the product selection. **Filter Updates → Filter shortcuts** controls the tools for applied selections. A shopper can save five views per listing and store on this device, copy a filtered link, and undo the last selection after an AJAX update. The sixth save replaces the oldest. Removing a saved view leaves the active filters unchanged.

Saved views use browser local storage only after a shopper chooses to save. Search results include the search term. The module omits paging, campaign tags and session parameters. If storage is unavailable, copying still works. When clipboard access is unavailable the shopper can select and copy the link manually.

When no option matches a search directly, the filter can suggest spellings one edit away. Suggestions require an explicit choice. On an empty listing, **Filter shortcuts** can offer up to three ways to widen a selection using the existing filter links. No extra request is made until the shopper chooses one.

In **Saved views**, use **Edit name** to label a set for this device. Enter saves the name and Escape cancels. Renaming a view does not change its URL. See the [next release priorities](docs/ROADMAP.md#next-release-priorities-and-evidence) and [search benchmark](docs/VERIFICATION.md#search-engine-scale-test).

With [daily filter order](docs/ANALYTICS.md#daily-filter-order), frequently used filters that return products can move up automatically. Each category learns from its own store view. Explicit positions stay in place. The feature is off by default.

The optional [usage report](docs/ANALYTICS.md#empty-filter-results-by-attribute) shows which attributes appear in empty selections by website and store view. A shopper who selects two colors contributes one color count. The report omits raw search text and customer identifiers. Collection is off by default.

Both Hyvä and Luma passed local [million-product checks](docs/VERIFICATION.md#one-million-visible-products) on Magento 2.4.9, including the final page and 16 concurrent guests. See the [100,000-product verification record](docs/VERIFICATION.md#100000-product-magento-catalog) for catalog boundaries, concurrent requests and test limitations. The [local fixture guide](Test/Integration/CatalogLoad/README.md) describes the two websites and repeatable checks.

## Languages

English is the source language. The bundled Magento dictionaries cover Dutch (NL), German (DE), French (FR), Spanish (ES), Italian (IT) and European Portuguese (PT). Assign the locale to the store view or admin account, include the active locales in static content deployment and clear translation and page caches. For upgrades, build each locale in a clean static asset directory. An existing `js-translation.json` can retain outdated editor labels. Verify the deployed dictionaries using the [localization check](docs/VERIFICATION.md#navigation-settings-and-localization). Catalog names, attribute labels, CMS content and other merchant data use their store-specific translations.

```sh
php bin/magento setup:static-content:deploy -f en_US nl_NL de_DE fr_FR es_ES it_IT pt_PT
php bin/magento cache:clean translate block_html full_page
```

## Installation

Install the exact release candidate from Packagist on a staging Magento project.

The target local setup uses Magento Open Source 2.4.9, PHP 8.4, OpenSearch, Hyvä Default 1.5.7 and the bundled Luma theme. Consult the verification record for the scenarios exercised. Install the desired theme separately.

To use a local source checkout, check out the matching `v1.0.0-rc.1` tag and add this entry to the root Composer `repositories` array before installing. Use mirroring to keep Magento templates inside the application root.

```json
{
    "type": "path",
    "url": "../magento_modules/modules/KramKit_LayerNavigation",
    "options": {
        "symlink": false,
        "versions": {"kramkit/module-layer-navigation": "1.0.0-rc.1"}
    }
}
```

Run from the staging Magento root.

```sh
composer require kramkit/module-layer-navigation:1.0.0-rc.1
php bin/magento module:enable KramKit_LayerNavigation
php bin/magento setup:upgrade
php bin/magento indexer:reindex catalog_product_price catalogsearch_fulltext
php bin/magento config:set kramkit_navigation/general/enabled 1
php bin/magento cache:clean config compiled_config layout block_html full_page translate
```

After editing a mirrored package, run `composer reinstall kramkit/module-layer-navigation` to refresh it. For dependency changes, update that package with Composer. Run setup upgrade even if collection is disabled. The release adds a table for empty selections. Refresh generated dependency injection configuration and storefront assets for both themes. In production mode, run `php bin/magento setup:di:compile` and deploy static content for each active locale before cleaning the caches. Check the same listing twice in HTML and twice with `kk_format=json`. Each JSON response must have the JSON media type and a no-store cache policy.

## Strict script CSP

For Hyvä, use the [CSP-compatible theme](https://docs.hyva.io/hyva-themes/writing-code/csp/hyva-default-theme-csp-installation.html). The strict tests use `Hyva/default-csp` 1.5.7. For stock Magento Luma 2.4.9 install the separate MIT companion `KramKit_LumaCsp` in `app/code/KramKit/LumaCsp` and follow its README. Check custom Knockout bindings and third-party widgets separately.

Enabled listings retain Magento-approved script hashes in the built-in full page cache. Scripts with Magento-generated nonces are registered by their rendered content before caching. No reusable nonce or additional host permission is stored by the integration. The packages do not enable a site-wide policy. Use a test environment with enforced script CSP, clear old page entries and verify the response policy on both cache misses and hits. See the [test procedure and scope](docs/VERIFICATION.md).

## Configuration

The filter layout editor manages the filter panels and attribute profiles. Separate scope-aware forms manage option groups, decimal ranges, option and landing content, and SEO and URL policies. A landing rule can target several categories. Eligible top and bottom CMS blocks can open directly in Hyvä CMS Liveview. The native Magento block editor is used when available as a fallback. See the [store and role requirements](docs/CONTENT.md). Product Scroll supports 2 to 50 accumulated pages, with 12 as the default. The optional usage report covers categories, options and applied selections. Headless storefronts record usage explicitly through GraphQL.

Open **Stores → Configuration → KramKit → KramKit Improved Layered Navigation → Attribute Filters**. Each setting supports default, website and store view scope. The following eight settings start with `kramkit_navigation/general/`.

| Setting | Default | Effect |
|---|---|---|
| `enabled` | 0 | Opt in to enhanced filters and assets. |
| `multi_mode` | all | Allow multiple choices for all eligible attributes, `selected` only, or `none` for single selection. |
| `multi_attributes` | empty | Attribute codes allowed in selected mode. |
| `sort` | position | Use Magento order, localized `name` or descending `count`. |
| `swatches` | 1 | Show visual or text samples alongside labels. |
| `show_counts` | inherit | Use the Magento preference or override with `yes` or `no`. |
| `visible_limit` | 6 | Unselected rows before expansion. Selected rows stay visible. Zero shows all. |
| `search_threshold` | 8 | Minimum number of options for local search. Zero hides search. |

Saving the navigation section invalidates storefront tags at the affected scope. Purge external caches if they do not process Magento tags. After direct configuration or deployment changes, clean configuration, layout, block and page caches. Check a previously cached URL. Keep Magento cron running for index changes, store-local date transitions and retention.

To revert the storefront, set `kramkit_navigation/general/enabled` to `0` and clear those caches. To remove the package, disable `KramKit_LayerNavigation` first, then use Composer remove and Magento setup upgrade. Declarative tables hold brand details, optional usage totals and short-lived event receipts. Export any needed records before uninstalling. Catalog test data is created only by explicit, local-only fixture scripts. After removing the module, rebuild catalogsearch_fulltext so its mapping reflects the remaining providers.

## Integration boundaries

- Supported option values are positive decimal EAV IDs. The multi-value URL uses a sorted comma-separated list. The parser bounds each attribute to 256 entries and 4096 bytes. Malformed arrays and oversized lists are ignored.
- The Magento catalog search layer owns the product query. Each active multi-select attribute whose counts are requested can add one search per collection to exclude its own filter. That query requests zero hits and targets one aggregation. If the bucket is missing, native counts are retained.
- Override the shared template at `KramKit_LayerNavigation/templates/filter.phtml` in a theme. Preserve the escaped URL, labels, accessible control relationships and `data-kk-*` hooks. Unsupported filters use core rendering.
- The indexed path targets Magento Open Source with native OpenSearch and MSI. A full search reindex is required after initial installation and mapping changes. Do not enable third-party search engines without verifying query, aggregation and template compatibility.
- Price query values use catalog currency. The UI converts the displayed amounts. Multiple intervals use a pipe separator. Comma-separated price values keep Magento's native drill-down behavior.
- Storefront scripts do not require a paid service. Usage measurement is optional and disabled by default. No external analytics endpoints are configured.
