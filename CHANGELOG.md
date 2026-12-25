# KramKit Improved Layered Navigation

## 1.0.0-rc.1

- First numbered release candidate for layered filters on Hyvä and Luma, including option groups, saved views, content and URL rules, and the brand directory.
- Preserves serialized navigation state when ElasticSuite is present. The fixed brand filter only removes entries from Magento's active filter list.
- Verify theme rendering, filter counts, indexed prices, cache hits and cold responses, and search and SEO integrations in staging. See the [acceptance plan](docs/PARITY.md) and [verification record](docs/VERIFICATION.md).

## Development notes · 2026-12-23

- Stabilized the standard Luma category header, filter accordion and product grid during initialization and subsequent page loads.
- Reused the current compact preview for one immediate Apply action on both themes. Added an offline tool for analyzing paired session aggregates.
- Added optional daily filter ranking by successful selections, scoped to store view and category. Manual positions and tied filters remain stable. Ranking requires a single-use receipt for a matching, nonempty listing.
- Reduced work during intermediate OpenSearch pagination steps by skipping unnecessary aggregations, product data and hit totals. The requested page retains its facet counts.
- Added a guarded million-product catalog fixture with independent checks for product order, SKU, price and total on both websites.
- Adapted request reset and CSP nonce handling for older Magento Open Source releases. See the verification record for the tested scope.

## Development notes · 2026-12-22

- Reduced filter response sizes on Hyvä and Luma using compact HTML for category and search updates on PHP 8.4+. Kept the full-page fallback and the existing JSON contract. See the [cache instructions](docs/LISTING.md#compact-storefront-updates).
- Moved keyboard focus to the named product region or empty message on Luma to avoid reading the entire product column.
- Preserved the native Magento block edit action when the optional Liveview provider lacks an editor permission declaration, a preview selector or a block repository binding. Added coverage for store settings and editor permissions.
- Added optional empty-selection counts by website, store view and attribute to the local usage report. The GraphQL usage mutation accepts an optional `emptyResult` flag. Run setup upgrade to create the aggregate table.
- Announced matching options and saved-view changes, kept keyboard focus after updates and improved controls on narrow screens.
- Preserved category scope when counting grouped options and kept the OpenSearch snapshot available while Magento builds deep-page price ranges.
- Reused rendered option data within a single listing request. JSON responses remain private to the request on repeated visits with built-in full-page caching enabled.
- Added a guarded two-website Magento catalog fixture, typed response checks, price and category boundary cases and timed guest sessions.

- Added labeled spelling suggestions, links to widen empty selections and editable names for saved views on Hyvä and Luma.
- Prevented catalog autocomplete from binding to the search field inside a filter.
- Added a reproducible single-shard search benchmark and per-website latency reporting in the concurrent guest check.
- Kept the configuration paths and stored view format unchanged.

## Development notes · 2026-12-21

- Organized the filter layout editor around unused filters and two storefront panels. Added searchable topic headings for brands and product loading. Configuration paths, option values and API keys remain unchanged.
- Replaced the row of brand initials with a selector and grouped mobile changes with the result count and confirmation controls.
- Added a searchable settings workspace, compact filter cards, a combined brand lookup and keyboard navigation.
- Redesigned option lists with a visible remaining count, accent-insensitive search and a selected-only view.
- Added store-scoped saved views, clean link sharing and undo after AJAX changes.
- Added Dutch, German, French, Spanish, Italian and European Portuguese translations alongside English.
- Kept the mobile Apply and Cancel controls inside the scrolling Luma drawer.
- Added shared Hyvä and Luma navigation, attribute profiles, option groups, stock, rating, sale, new arrival, boolean and numeric conditions, indexed category selection and same-variant matching.
- Added desktop and mobile update modes, result previews, native-link recovery, history handling and bidirectional product scrolling.
- Added All Products, brand discovery, product ordering, category landing rules, option content, filter routing, pagination metadata, sitemap providers, REST management, GraphQL brand queries and CLI transfer.
- Added per-store local usage reporting with category totals and recorded selections, explicit GraphQL submission, retention, optional daily filter session counts, and confirmed filter and option order changes.
- Added independent panel ordering, native attribute eligibility controls and profile display options. Added admin forms for groups, price and decimal range controls, option content, category landing rules, composition, SEO and friendly URL settings.
- Added multi-category landing rules, media upload and direct links to eligible Hyvä CMS Liveview blocks with store and role checks and a Magento CMS fallback. Added exact legacy URL mappings.
- Updated same-listing AJAX to synchronize filters, category tree and listing content and metadata together with products. Added configurable product-scroll limits and control styling.
- Preserved approved script hashes across built-in full page cache hits and supported the Hyvä CSP toolbar and product controls. Added a separate Luma catalog companion for static Knockout bindings, UI templates, dialogs and prices.
- Fixed duplicate layout generation on the brand directory that could drop Hyvä’s header helpers. Handled keyboard activation of the brand dialog before the Luma menu processes the same key.
- Fixed stale preview responses, rapid same-attribute group selection, strict mobile CSP previews, category state in canonical links and JSON, and missing brand counts beyond an OpenSearch bucket.
- Fixed repeated first-page results with pagination metadata enabled. Load More now updates the native product range and avoids duplicate count announcements.
- Added optional priority for explicit listing titles, metadata and robots directives when another SEO extension also updates them. The setting is off by default.
- Added a store-scoped switch to omit canonical tags on NOINDEX listings. Preserved explicit listing URLs and page limits when KramKit SEO Suite also manages head links.
- Allowed absolute HTTPS canonical targets without credentials during AJAX metadata updates. Pager links and requests remain same-origin.
- Added a price-filter tax notice when storefront tax display can differ from the Magento index.

## Deployment notes

The installed dependencies and required interfaces are listed in [composer.json](composer.json). The target platform uses Magento Open Source 2.4.9, native OpenSearch and MSI. Install Hyvä independently if needed. Magento cron processes date, reservation and retention changes. No paid extension or external analytics service is required.

Before upgrading, snapshot application files, the Composer lockfile, configuration and database using the store's normal deployment workflow. Export managed records per scope. The CLI archive covers profiles, option content and landing rules only. It does not contain CMS content, media, analytics, credentials, or the remaining system settings.

After installing the new package run setup upgrade, DI compilation, static deploy for the installed themes and locales, and full price and catalog search reindexing. Confirm schema and index status, then test the store's warm URLs and theme behavior. Rebuild catalog search after changing the positive-quantity mode. Check cron and reservation processing separately. Verify the deployed admin policies.js and translation dictionary for each locale. If the quick deployment strategy leaves a stale copy, rebuild the affected admin locales with the standard strategy.

For a functional rollback, disable the general switch at each overriding scope and flush the affected caches. For a code rollback, restore the previous application and lockfile together, restore the matching database snapshot if the schema changed, then rebuild generated files, static content and search indexes. Restore explicit store overrides separately from inherited values. A clean reinstall does not restore removed analytics data.

See the [verification record](docs/VERIFICATION.md) for the recorded results and the [acceptance plan](docs/PARITY.md) for remaining criteria.
