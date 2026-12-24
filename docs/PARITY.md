# KramKit Improved Layered Navigation acceptance plan

Test the KramKit catalog experience with a guest shopper, a catalog manager and a store administrator. For each release, record expected products, URLs, scope and permissions. Repeat the storefront cases in both supported themes.

| Phase | Area | Acceptance checks |
| --- | --- | --- |
| 1 | Attributes and filter layout editor | Add a previously unavailable attribute, move it between panels, save independent order, opening behavior, priority options, and appearance, and verify the unsaved-change prompt. |
| 1 | Groups and price | Create a group and change its status. Check distinct counts, combinations, slider step 5, interval step 50, units, and appearance. |
| 1 | Landings | Select multiple categories and options by name, upload an image, preview, and verify strict and partial matches and CMS content. Test Liveview separately with its provider installed. |
| 1 | Brands | Create a record with SEO metadata and two blocks, change slider membership in bulk, and verify widgets, menu, related products, store views, and API behavior. |
| 2 | Catalog CSP | Check Hyvä Default CSP and Luma with KramKit_LumaCsp on the first request and two repeats. Exercise sort, search, variant selection, filtering at both widths, mini-cart, and removal confirmation. Verify ordinary mode with the adapter disabled. |
| 2 | AJAX | Test instant, apply, cancel, and back and forward with groups, SEO, friendly URLs, and the category tree active. Confirm products, filters, headings, banner, description, metadata, counts, and head links agree. Confirm response scripts remain inert. |
| 2 | SEO and migration | Compare two colors with a color and a size. Check automatic nofollow in both panels, sitemap custom URLs, exclusions by subtree, and legacy links for loops or collisions. |
| 2 | Analytics | Check category context, option sets, GraphQL, friendly URLs, and attribute and option ordering. Confirm event storage stays empty when collection is disabled. |
| 2 | Product Scroll | Check custom colors, indicators, selectors, page limit, restoration of scroll position, and native pagination after errors. |
| 3 | Independent review and automation | Review PHP, templates, JS, XML, GraphQL, English copy, escaping, ACL, inheritance, installation, upgrade, DI, caching, indexing, and negative cases. |
| 4 | Local acceptance | With the environment available, check Hyvä on 8184 and Luma on 8185, desktop and mobile, Admin, and coexistence with SEO Suite. Record observed results and restore settings. |
| 5 | Packaging | Compare the archive with the verified sources, include upgrade and support details, and confirm the remaining acceptance criteria before release. |

## Repeating the combined check

Use separate local store views with the KramKit Trail fixture. The scenario relies on the settings under `kramkit_navigation` in the test configuration. Confirm the category and option IDs in the fixture. Enable reports only for event collection checks and keep the fixture configuration in test environments. [Combined configuration](../Test/Integration/combined.json)

1. Check 12 products each in category 3 on ports 8184 and 8185, a page limit of 6, and IDs Amber 4, Blue 5, Coral 6, Denim 7, and Narrow 14.
2. Set the test configuration for both websites and clear the page cache. Run `python3 -B Test/Integration/combined.py` from the module directory. It reads both storefronts and verifies combinations, indexing metadata, redirects, and pagination.
3. Open the category, select Amber, and check for two cards, the banner, and the heading. Apply and remove the 10–20 price range. The URL retains the Amber path. Return to the initial listing and select Trail pair and Narrow. One item remains.
4. In Apply mode, check cancellation before applying and confirm that preview preserves the shown product cards. Repeat at 390 px. With a limit of six, load another page and confirm 12 distinct products and the correct Magento toolbar range.
5. Restore the previous settings and verify that test sessions are absent from the reports.

To test precedence, keep `combined.json` settings and add `title_page_number` and `description_page_number` under `content/seo`. In both English store views, enable the SEO Suite rule for filtered-page NOINDEX and canonical omission on NOINDEX. Category page 2 uses SEO Suite fixtures `Shop KramKit Trail (Page 2) — Hyvä` and `Browse KramKit Trail — Hyvä` before the description suffix is applied. Use Luma for the second site's theme name. Run `python3 -B Test/Integration/priority.py`. The exact Amber landing retains INDEX, its heading, and canonical. Adding Narrow omits the canonical. Page 2 appears once in the paginated category metadata. Restore both modules' settings afterward.

Run the DOM tests with `node --test Test/Integration/*-dom.cjs` in a Node environment with jsdom 26. They exercise the editors and fragment updates in an isolated document.

## Canonical and pagination checks

Restore the base fixture settings and disable friendly URLs for both store views. For SEO Suite compatibility, enable filtering, canonical, and adjacent-page link handling in that package. Keep explicit canonical removal rules for the category disabled.

1. Enable navigation content. For category 3, create a landing for `kk_tone` option 4 with canonical `kramkit-trail.html` and `NOINDEX,FOLLOW`.
2. In **Listing SEO Rules**, set `NOINDEX,FOLLOW` for one and multiple active filters. Use canonical mode `current` and enable previous and next links. Keep the unfiltered second page indexable.
3. Set **Output a canonical on noindex pages** to **No** and run `python3 -B Test/Integration/canonical.py omit`. Repeat with **Yes** and `keep`.
4. Check the landing, a different color, two combined filters, and page 2 with limit six on each site. The previous-page URL retains the limit. Each response has at most one canonical tag.

## Varnish checks

Use empty local caches and Magento's Varnish 7 configuration. Choose Varnish as the Full Page Cache type, configure the two local listeners, and restrict invalidation to the test environment.

| Cache listener | Magento backend | Website |
| --- | --- | --- |
| `127.0.0.1:8186` | `127.0.0.1:8184` | Hyvä |
| `127.0.0.1:8187` | `127.0.0.1:8185` | Luma |

`python3 -B Test/Integration/varnish.py` uses GET only. It reads the guest X-Magento-Vary cookie from the homepage if Magento sets it. It compares cold and warm results, parameter ordering, empty selections, and two `no-store` JSON responses for each store view.

Change module status for Luma at website scope, restore inheritance, and repeat at store view scope. After each change the first Luma request should be a MISS and the next a HIT. Hyvä should retain its HIT and filters. Restore the original settings and cache type.

## Pricing and inventory checks

The separate clean-install scenario seeds a reindexable catalog in a disposable database. It covers two websites, inventory sources, reservations, backorders, customer-group pricing, taxes, currency, bundles, and grouped products. Remove the data through the disposable installation cleanup. [Commerce fixture procedure](../Test/Integration/Commerce/README.md)
