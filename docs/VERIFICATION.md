# Local verification record

**December 21–23, 2026 · KramKit Improved Layered Navigation**

The local Magento Open Source 2.4.9 installation used PHP 8.4.18, MySQL 8.4, and OpenSearch 2.12.0. The fixture includes 12 simple products in KramKit Trail, two configurable parents with seven variants in KKVariantMatrix, ten colors, two widths, and three activities. The websites have separate store groups, URLs, and website-level themes. They share the root category and stock, and all services are local.

| Website | Store view | Theme | Category | Search |
| --- | --- | --- | --- | --- |
| Hyvä · `base` · ID 1 | `default` | Hyvä Default 1.5.7 | KramKit Trail `http://local.magento2:8184/kramkit-trail.html` | Find products `http://local.magento2:8184/catalogsearch/result/?q=KramKit+Trail` |
| Luma · `luma` · ID 2 | `luma` | Magento Luma | KramKit Trail `http://local.magento2:8185/kramkit-trail.html` | Find products `http://local.magento2:8185/catalogsearch/result/?q=KramKit+Trail` |

## December 23 integration checks

On the local KramKit Trail category, an initial desktop visit recorded a cumulative layout shift (CLS) of 0.6052. Fresh visits after the update recorded 0 on the first page at widths of 1365 and 390 pixels. On direct visits to page two at those widths, delaying the logo and scrolling script by at least one second left the first product and its list in the same position before and after initialization. Both visits recorded 0 CLS. The desktop and mobile controls expanded six items to twelve. With JavaScript disabled, the Amber filter opened a page with two matching products. With the accordion script unavailable, the desktop filter links were visible after the fallback delay. These measurements describe this fixture and browser only.

### Platform contracts

The compatibility bridge was checked in isolation against the official Magento Open Source 2.4.6, 2.4.7, 2.4.8 and 2.4.9 base tags. At that development checkpoint, each loaded 222 production declarations and validated 38 XML files against the matching framework schemas. The native interceptor generators loaded 31 target classes on 2.4.6 and 2.4.7 and 32 on 2.4.8 and 2.4.9. The two extra search callbacks need native OpenSearch point-in-time support. Do not rely on deep pagination beyond the native result window on 2.4.6 or 2.4.7.

The legacy request-reset contract leaves older frameworks unchanged. Where the core nonce service is absent, the inline-script plugin leaves the original secure-renderer policy intact. The compatibility checks used a PHP 8.4 host and isolated framework declarations. Only 2.4.9 had a full application, database and browser run. Run installation, indexing, CSP and both storefront suites on the intended security patch and PHP version before deployment.

### Daily ordering and storefront responses

A separate two-website copy used ports 8194 and 8195 and a category with 100,000 visible products. A daily job processed synthetic prior-day selections. Fit moved ahead of Tone on successful selections. Same-day selections and a different category did not affect the order. The other store view retained its own order until explicitly enabled. Full and compact responses agreed. Desktop Chrome showed 100,000 products, 44,997 after choosing Wide and 100,000 after removal on each theme. No CSP violation was observed. External network access was blocked during these checks.

After restoring the default configuration, 48 HTML and JSON requests covered all 24 website, format and scenario combinations. All 12 deep-page and price checks and all 36 full, compact and repeated-full checks passed. These checks cover guest listings with six products per page.

Mobile Chrome at 390 × 844 applied Wide after three seconds on each theme. The preview and confirmation together made one listing request. Waiting 9.5 seconds on Hyvä triggered a second request. Offline tests cover shopper data reloads and invalidation during theme initialization. Magento’s admin configuration reader resolved both settings, visibility dependencies and backend validation rules.

### One million visible products

The [million-product fixture](../Test/Integration/CatalogLoad/README.md#one-million-visible-products) added 900,000 physical products to category 3 in the disposable two-website installation. Both websites exposed exactly 1,000,000 products in that category. MySQL 8.4.8 and Magento's native OpenSearch adapter provided the indexes. A worker initially failed to reconnect to the local database socket. A compressed category table also prevented creation of a temporary index table. Reindexing completed after configuring worker socket connections and using dynamic row format for the category tables. All indexers reported valid status. This run measures storefront behavior only.

Mobile Chrome at 390 × 844 showed Fit above Tone on each website with daily ordering enabled. Previewing Wide reported 449,997 matches while the listing retained 1,000,000. Applying the selection updated the listing with one compact GET across both steps. Back restored 1,000,000. Each application produced one same-origin usage POST and one additional verified selection in its own store. Replays, altered proofs, missing proofs, mismatched choices and a proof from the other store earned no extra ranking credit. Warmed pages reflected the new order independently by store. No CSP violation was observed. Two external Luma resource requests were blocked by the local network restrictions.

After restoring the default configuration, independent SQL checks covered all 24 combinations of theme, scenario and response format. Totals were 1,000,000, 100,001, 449,997, 100,000, 0 and 50,000. Product names, order, SKUs and final prices agreed on the first page. All 36 requests in the full, compact and repeated-full sequences passed. The table compares the sum of compact body sizes with the sum of the first full HTML body sizes over six scenarios per website. Gzip sizes were computed offline.

| Theme | Fewer body bytes | Fewer bytes with gzip level 6 |
| --- | ---: | ---: |
| Hyvä | 70.5% | 84.0% |
| Luma | 41.5% | 56.5% |

All 12 HTML and JSON boundary checks passed at pages 1, 1,667 and 166,667. The last page contained four products. The price buckets contained 900,006 and 99,994 products. OpenSearch reported zero open search contexts after the checks.

Four PHP-FPM workers served 168 guest requests across consecutive tiers with mixed cache states. Each tier passed all 24 website, scenario and format combinations with isolated store contexts and zero errors. Times below are client-observed p95 in milliseconds. Each cell has 6, 12 or 24 observations respectively. These short runs establish correctness under concurrency and cannot predict sustained production capacity.

| Guests | Requests | Hyvä HTML | Hyvä JSON | Luma HTML | Luma JSON |
| ---: | ---: | ---: | ---: | ---: | ---: |
| 1 | 24 | 1,933 | 1,626 | 1,600 | 1,491 |
| 4 | 48 | 139 | 2,411 | 2,244 | 2,475 |
| 16 | 96 | 3,136 | 3,755 | 3,195 | 3,572 |

Installation upgrade, dependency injection compilation and database schema status checks passed on Magento 2.4.9. On both PHP 8.4.18 and 8.5.3, the unit suite ran 298 tests with 1,830 assertions. Each run skipped one legacy case requiring a framework without a nonce provider. The frontend and integration suites passed 142 JavaScript tests and 28 Python tests. The six translation dictionaries each covered 926 source phrases.

## 100,000-product Magento catalog

The two test websites used an isolated copy of the installation above. Hyvä ran on local port 8194 and Luma on 8195. A socket-only MySQL instance and a dedicated loopback OpenSearch instance served this copy. The shared Apple M2 host had eight CPU cores and 16 GiB RAM. PHP-FPM used five workers. The [fixture guide](../Test/Integration/CatalogLoad/README.md) lists the required base data and commands.

Each site exposed the same 100,000 products in category 3. The category contained 12 control products and 99,988 generated simple products. Category 4 contained the two configurable parents and their seven hidden children. The database therefore held 100,009 product entities. Generated records went directly into Magento tables on this disposable fixture. Magento built the price, stock, category and search indexes. The test covered product listings and filters. It did not measure import throughput, product URL rewrite generation, order placement or checkout.

### Indexing and boundaries

- A full Magento reindex took 473 seconds, including 255 seconds for Catalog Search. The indexing process reached 187 MiB maximum resident memory. This excludes the database, search process and web workers. Both store category indexes contained 100,000 entries for category 3. The price index contained 800,048 rows in total.
- Updating the price of `trail-lab-000000` from 10.00 to 17.25 and reindexing its price and search row took 907.9 ms. Restoring it took 397.3 ms. Both guest price rows and 12 HTML and JSON responses showed the expected prices before the change, after it and after restoration. There was no intervening manual cache flush.
- A combined Amber and Blue option initially counted two configurable parents from another category. Applying the category constraint before computing the group fixed the count. All eight checks passed across the two sites. The group count was 20,002 in category 3 and two in category 4, both before and after selection.
- At six products per page, the first build lost price ranges after the first 10,000 hits. Magento closed the search snapshot before computing the dynamic ranges. The first attempted fix intercepted two different methods named `query` and returned HTTP 500. Separating the adapter and client plugins resolved the error. All 12 checks passed for pages 1, 1,667 and 16,667 in both formats on both sites. The two ranges contained 90,006 and 9,994 products throughout. The last page contained the final four ordered names. No open snapshots or new critical log entries remained after the check.

### Cache and integration coverage

A warm repeat initially returned HTML for all 12 JSON requests because the page cache processed the HTML before conversion to JSON. The revised render order sets the media type and no-store policy before cache processing. The regression check repeats both representations after a cold start.

Seven configurations covered the baseline, usage collection, native search with the search extension switched off, SEO, page optimization, consent and the combined configuration. Each configuration checked Amber and the empty Coral and Wide selection twice per format and website. All 112 requests passed. The checks included scoped links, totals, product samples, the transition from HTML cache miss to hit, and the JSON no-store policy. The fixture returned INDEX,FOLLOW with no canonical link for the two category selections.

Two strict script policy runs covered 72 responses using Hyvä Default CSP and Luma with the separate KramKit CSP companion. Native search allowed a cached repeat. The optional search integration deliberately returned a non-cacheable response for its dynamic route. Category, sorting, configurable and full catalog pages supported repeat hits. The checks distinguish those policies.

The report integration test used a transaction and rolled back the fixture changes. Twelve GraphQL requests across the two sites covered disabled and enabled collection, duplicate receipts and a result with products. Recorded totals were checked in MySQL. The admin report block was rendered for both store views in seven locales. This check bypassed the Admin login UI.

### Shopper checks

On both themes the browser checks covered a keyboard-operated filter, a touch-sized layout, spelling suggestions, saved-view editing and removal, focus recovery, empty-result links and history. Typing **Amebr** suggested **Amber** without applying it. Amber had 10,001 products and Wide had 44,997. Coral and Wide had none. Adding Amber returned 5,000 products and Back restored the empty selection. The alternative Narrow link showed 10,000. A transient navigation issue during a viewport change was followed by successful Back checks at a fixed width.

At 320 CSS pixels and in a separate 720 CSS pixel layout at device pixel ratio 2, both pages fit without horizontal document scrolling. A separate native Chrome 200% zoom check used a disposable profile without viewport or pixel ratio emulation. At an outer width of 1,440 pixels the viewport changed from 1,440 CSS pixels at ratio 1 to 720 at ratio 2. Both themes had no document overflow. Keyboard navigation opened the panel and the color filter. The misspelled query showed an unselected Amber suggestion with the 10,001 count and live status text. Pinch zoom and the accessibility tree were checked separately. External payment requests were blocked during the local browser checks. Human screen-reader sessions and a timed shopper study are still required.

Magento resolved the eight new phrases in seven locales in the admin and both storefront contexts. Fourteen localized HTTP checks covered the two store views. The six dictionaries each matched 921 English source phrases. Automated checks passed for 269 PHP tests with 1,354 assertions, 116 JavaScript tests including DOM and companion coverage, and 17 Python fixture tests. PHP syntax checks covered 285 PHP and template files including the companion.

### Paired build checks

The comparison used a snapshot of the preceding local source and the revised module on the same catalog. Each build started with a cache clean and one warmup cycle. The first Hyvä HTML request included initialization work. Across the warmup cycle the slowest HTML request was 7,694.3 ms on Hyvä and 468.3 ms on Luma for the earlier build, then 7,800.8 ms and 467.7 ms respectively for the revised build.

Each measured cycle issued 24 requests, six per website and format. The table shows the median of three per-cycle p95 values, in milliseconds. With only six observations per cell, each cycle's nearest-rank p95 equals its maximum. The figures are a regression check on this host. They do not predict production throughput.

| Website and response | Previous | Revised | Change |
| --- | ---: | ---: | ---: |
| Hyvä HTML | 41.2 | 41.6 | +1.0% |
| Hyvä JSON | 241.9 | 228.0 | −5.7% |
| Luma HTML | 202.2 | 204.2 | +1.0% |
| Luma JSON | 213.2 | 209.3 | −1.8% |

### Guest sessions on the large fixture

The [manifest](../Test/Integration/CatalogLoad/manifest.json) covers the whole category, a sorted selection with two known SKUs and prices, a width, a combined selection, a zero-result case and recovery. Each tier must cover all 24 website, format and selection combinations and keep the website contexts distinct. Measurements include the response body. The runner validates the responses separately. The JSON checks also inspect attribute counts, the applied selection and the listing URL.

The unpaced burst passed 264 requests across the three tiers. The 16-guest tier issued 192 requests in 6.5 seconds. The HTML p95 was 509.4 ms on Hyvä and 521.8 ms on Luma. JSON p95 was 803.6 ms and 786.7 ms respectively.

For the sustained runs each guest used its own cookie jar and waited at least ten seconds between request starts. Guests started at staggered offsets. One guest alternated between websites. Larger tiers divided the guests equally between websites. Each tier lasted 30 minutes. The runner stopped issuing requests at the deadline and allowed the last response to finish. All guests participated and every tier passed all 24 combinations. In total 3,779 requests completed with zero failures and no observed website context mismatch.

| Guests | Website | Format | Requests | Median (ms) | p95 (ms) |
| ---: | --- | --- | ---: | ---: | ---: |
| 1 | Hyvä | HTML | 45 | 73.2 | 211.8 |
| 1 | Hyvä | JSON | 45 | 447.9 | 717.3 |
| 1 | Luma | HTML | 45 | 72.4 | 266.7 |
| 1 | Luma | JSON | 45 | 359.7 | 739.7 |
| 4 | Hyvä | HTML | 180 | 71.9 | 259.9 |
| 4 | Hyvä | JSON | 180 | 364.5 | 1361.9 |
| 4 | Luma | HTML | 180 | 72.4 | 276.4 |
| 4 | Luma | JSON | 180 | 293.0 | 1335.5 |
| 16 | Hyvä | HTML | 720 | 69.6 | 111.3 |
| 16 | Hyvä | JSON | 720 | 216.0 | 586.3 |
| 16 | Luma | HTML | 719 | 68.1 | 103.3 |
| 16 | Luma | JSON | 720 | 206.1 | 508.5 |

The 16-guest tier completed 2,879 requests within its time window. The ten-second interval is a lower bound, so a fixed count of 2,880 is not guaranteed. The four-guest JSON p95 exceeded one second on both sites. Other work on the host varied over time. These separate runs do not establish how latency scales with concurrency. Use a dedicated machine and a representative catalog mix to set production targets.

### Archive installation on the large fixture

The extracted ZIP matched all 409 source files. The test refreshed the installed Composer mirror and frontend assets in the disposable Magento copy, which already had the upgraded schema. Magento reported all database validators up to date. Dependency injection compilation succeeded. The compiled installation passed 48 requests covering two full cycles, 12 pagination and price-range checks, eight grouped category checks and 12 checks of a price change and its reversal. No search snapshots remained open after the pagination check. The analytics guard and rollback tests passed again. This verifies an upgrade on the prepared fixture. A new merchant installation requires its own setup, indexing, static content deployment and theme checks.

## Compact listing checks

The [compact response test](../Test/Integration/CatalogLoad/README.md#check-compact-listing-responses) ran on a disposable Magento Open Source 2.4.9 installation with PHP 8.4.18 and 100,000 visible products in the same category on both websites. Each of six cases requested the full page, a compact update and the full page again. All 36 responses passed. The checks compared the store context, selections, option counts, links, ordered product names, SKUs and prices. The compact requests returned `no-store`. The two regular requests retained the theme assets.

These medians use the five filtered cases in the manifest, excluding the unfiltered category. They count body bytes without HTTP headers. The test requested identity encoding and applied gzip level 6 separately to each body. The values describe this fixture, its page size and its URLs. The module still renders the active theme before reducing the response.

| Website | Full HTML | Compact HTML | Full HTML with gzip | Compact HTML with gzip |
| --- | ---: | ---: | ---: | ---: |
| Hyvä | 364,225 | 114,827 | 65,281 | 11,355 |
| Luma | 135,136 | 80,235 | 17,263 | 7,867 |

A second run added a unique query value for every round, fixed name sorting and requested six products. The sample value appears in generated links, so these responses are larger than the short fixture URLs above. One warm-up round was excluded. Each of the 16 measured rounds exercised five changes on each theme. All 160 responses were cache misses and matched independently calculated totals and the first six product names, SKUs and final prices, or the expected empty result. Timings cover the complete loopback response before parsing. They exclude browser rendering.

| Website | Updates | Median body in bytes | Median gzip level 6 in bytes | Median time | p95 time |
| --- | ---: | ---: | ---: | ---: | ---: |
| Hyvä | 80 | 120,041 | 11,519 | 189.6 ms | 222.7 ms |
| Luma | 80 | 88,998 | 8,324 | 168.3 ms | 191.8 ms |

A separate request to the search results for **Trail** with **Amber** selected returned 10,001 products in both representations on both websites. A direct visit with the listing selector and no AJAX header returned the full page. Comparing each original document with its locally reduced version found 36 matching DOM fragments across the two category and two search examples.

Chrome applied Amber, restored the unfiltered category with Back, applied Amber again and added Wide. The totals were 10,001, 100,000, 10,001 and 5,000 on each website. Both websites returned the compact response header. Sorting by price and opening page 2 retained the filter. Mobile preview left the applied listing intact, Apply committed Amber and discarding a subsequent Wide preview retained Amber. The listing selector stayed out of browser history.

The accompanying suites passed 284 PHP tests with 1,657 assertions, 125 JavaScript tests and 17 catalog harness tests. The HTML extraction tests also ran separately on PHP 8.5. The complete storefront check used PHP 8.4.

## Keyboard and screen reader checks

The local accessibility check ran Orca in a private Linux desktop session with Chromium, AT-SPI and a private audio sink. The browser could reach only the two local storefronts. The assertions used Orca's own recorded speech output. They cover one browser, one screen reader and English storefront labels. They do not measure intelligibility or task completion by a human participant.

On both websites the keyboard opened Trail Tone, focused **Search Trail Tone options** and entered **Amebr**. Orca announced that similar options were marked as suggestions. The Amber link announced 10,001 products. Applying it announced the update and the resulting six displayed products out of 10,001. On Luma, Back announced the return to six out of 100,000.

The first Luma pass also read the entire product column before the result count. Focusing the toolbar amount shortened the announcement but Orca switched to the page size control. Luma now focuses a named product region after the refreshed toolbar renders, or the empty message for zero products. Existing accessible names are preserved. The deferred focus is skipped if a shopper has already moved elsewhere.

On the final Luma run, Orca announced the update, the Product list region and both the displayed and matching counts. It stayed on the region without reading the toolbar or the product cards. Tab reached the first product link. Back restored 100,000 products and also announced the sorting and page size controls. Four DOM tests cover the named region, empty message, merchant label and keyboard focus change. The Magento frontend phrase renderer resolved the region label in English and all six shipped translations.

## December 22 storefront checks

The earlier small-catalog build passed 253 PHP tests with 1,170 assertions and 111 JavaScript tests including DOM and companion checks. PHP syntax checks covered 280 files. The six dictionaries contain 913 keys each. Magento resolved the ten new phrases in seven locales for both storefronts and the admin area. The filter search now uses a dedicated HTML attribute so that catalog autocomplete ignores the field.

The two websites passed 202 catalog requests in total. Each theme covered 66 category and search checks, 32 configurable variant checks and three requests to the all-products page. A separate set of 12 requests tested the recovery links. During the initial run, requests exceeded the 45-second timeout on the shared machine. These suites passed on a sequential rerun of the affected checks.

The empty combination of Coral and Wide offered two ways to keep the selection and widen it. Adding Amber or Narrow returned one matching product each. The 12 HTTP requests covered the category and search routes on both websites, including the empty result and both destination links. Browser checks on both themes at desktop and mobile widths verified the alternatives, the destination and Back. No horizontal overflow appeared at 390 px. In both themes a shopper saved a selection, cancelled an edit with Escape, confirmed a new name with Enter, reloaded to verify persistence and removed the saved view. DOM tests separately covered concurrent tab changes, storage errors, suppressed suggestions on direct matches, and the three-link limit with counts hidden.

At 390 px the shopper opened **Shop By**, expanded **Trail Tone** and closed the panel on both websites. Both search fields fit the viewport. In desktop and mobile browsers on each theme, typing **Amebr** returned **Amber** as a labeled suggestion. No choice was applied, and Escape cleared the field. A separate 1,202-option DOM fixture verified that repeated input reused normalized labels and left unchanged rows untouched.

### Concurrent guest sessions

Four independent cookie jars exercised category and search routes, two on each website. The first run encountered a 45-second timeout on a JSON search request. A complete repeat with the same timeout passed 96 requests. Assertions covered product totals and website-specific links. JSON checks also covered active filters, the relative listing URL and the no-store response header.

| Website | Format | Requests | Median (ms) | p95 (ms) |
| --- | --- | ---: | ---: | ---: |
| Hyvä | HTML | 24 | 1189.7 | 3454.3 |
| Hyvä | JSON | 24 | 1324.2 | 2826.1 |
| Luma | HTML | 24 | 1210.1 | 2794.8 |
| Luma | JSON | 24 | 1264.1 | 3493.6 |

These measurements include the HTTP response body. The shared development host was under load. Cache state varied between requests. Use the results for functional verification only. Repeat the timed scenarios on an isolated installation before making performance claims.

## Search engine scale test

A separate local OpenSearch 2.12.0 instance indexed 100,000 synthetic products and 125,490 nested child documents on one shard in 27.217 seconds using seed 24521. Each request ran twice for warmup and 20 times for measurement with the request cache disabled. The runner checked totals, the first 12 available product IDs and distinct parent counts against an independent calculation. The invalid color and fit combination returned zero products even where both options existed on different variants of one parent.

| Scenario | Operation | Matching products | Median (ms) | p95 (ms) |
| --- | --- | ---: | ---: | ---: |
| Unfiltered | Listing | 100,000 | 12.793 | 24.147 |
| Unfiltered | Color facet | 100,000 | 58.589 | 129.266 |
| Unfiltered | Fit facet | 100,000 | 42.422 | 168.514 |
| Real pair | Listing | 37,507 | 20.913 | 128.489 |
| Real pair | Color facet | 50,007 | 28.373 | 70.061 |
| Real pair | Fit facet | 50,114 | 22.976 | 65.398 |
| Phantom pair | Listing | 0 | 4.550 | 23.896 |
| Phantom pair | Color facet | 50,007 | 19.183 | 25.327 |
| Phantom pair | Fit facet | 25,020 | 12.040 | 19.222 |
| Category multiselect | Listing | 4,638 | 4.445 | 11.525 |
| Category multiselect | Color facet | 7,777 | 7.533 | 12.536 |
| Category multiselect | Fit facet | 9,378 | 11.465 | 26.457 |

Facet requests omit the condition for the attribute being counted, so their totals can exceed the listing total. Times include the module query transformation, local HTTP, JSON processing and response merge. The 240 samples exclude Magento product imports, full reindexing, page rendering, cache behavior and browser activity. The host was shared. These figures describe a single run. The temporary index was verified absent after the run.

Use a dedicated disposable loopback OpenSearch instance for the full run. The offline check exercises a small fixture without contacting the engine. Run the storefront scripts against the seeded websites with the default navigation fixture settings.

~~~sh
php Test/Integration/scale.php /path/to/magento --offline
php Test/Integration/scale.php /path/to/magento http://127.0.0.1:19264 100000 20
python3 -B Test/Integration/recovery.py /path/to/fixtures.json
python3 -B Test/Integration/parallel_listing.py
~~~

## Navigation settings and localization

The following results are the December 21 baseline.

The updated interface passed 253 PHP tests with 1,170 assertions, 98 JavaScript tests and 202 local catalog requests. The browser checks on both themes covered immediate updates at 1440 pixels and a draft selection at 390 pixels. The shopper discarded Amber, selected it again, updated the list to two products and removed the selection. The original listing returned. There was no horizontal overflow or navigation script error during these checks.

The Magento configuration form rendered all 130 fields in 15 sections. A DOM test ran the nine editor initializers on this markup against each of seven deployed JavaScript dictionaries. The three filter columns appeared, the 11 topic headings separated related controls, and the menu picker search found eight settings. All 132 submitted values were identical before and after initialization. This check did not submit an Admin save.

Magento loaded the dictionaries for both storefronts and the admin area. The six translation files cover 903 English source phrases. All 331 JavaScript phrases matched the deployed admin translations in seven locales. The checks cover keys, placeholders and rendered string values. They do not cover every language at every viewport.

Earlier checks covered saved views, clipboard fallback, Undo and strict script policies. The strict script policy suite passed 36 requests including cache hits with Hyvä Default CSP and Luma. The original theme and CSP configuration were restored.

To repeat the dictionary checks, run these commands in the Magento root after deploying the supported locales. Change the package path or backend theme path if needed. Omit the last argument and its value for a source-only check.

```sh
module=vendor/kramkit/module-layer-navigation
work=$(mktemp -d)
trap 'rm -f "$work/phrases.csv" && rmdir "$work"' EXIT
php bin/magento i18n:collect-phrases "$module" -o "$work/phrases.csv"
python3 -B "$module/Test/Integration/locales.py" "$work/phrases.csv" --deployed pub/static/adminhtml/Magento/backend
```

## Follow-up checks after the feature expansion

Some runs used an isolated copy of both websites on ports 18184 and 18185. Baseline checks used the copy with SEO Suite processing disabled. Compatibility and external cache checks enabled it. Both sites used one copy of the navigation package. After restoring the fixtures, temporary navigation settings and the four analytics tables matched their baseline.

| Check | Observed result |
| --- | --- |
| Build | The schema upgrade, DI compilation, and reindex succeeded. Magento reported the schema current. Source and deployed English assets matched for Hyvä, Luma, and Admin. |
| Clean ZIP installation before CSP and Liveview additions | Setup created four analytics tables and zero products. After seeding 12,558 products, the directory returned 251 brands with 50 products each before and after DI compilation in production mode. The sitemap contained 251 URLs. A separate install without Hyvä or SEO Suite passed installation, disable/re-enable, schema upgrade, and DI compilation. Its database, restricted user, files, and indexes were removed. |
| Parallel requests | Four independent guest sessions made 24 requests each. The 96 HTML and JSON responses matched expected totals, in-store link origins, and isolated selection state. Rerun with `python3 -B Test/Integration/parallel_listing.py`. |
| Static validation | Composer strict validation, syntax checks for 278 PHP files and templates across the two packages, PSR-12 checks for module code and unit tests, and schema validation for 40 Magento XML files passed. A fast deployment left a stale `policies.js`. Repeating Admin deployment with the standard strategy reconciled the assets. |
| Automated tests | PHPUnit passed 251 tests with 1,160 assertions. Node passed 86, including jsdom checks for the editors and storefront and 18 Luma adapter tests. |
| HTTP | Nine baseline runs passed 434 checks. The additional combined test passed 26 scenarios covering friendly URLs, metadata, filter placement, groups, pagination, and migration redirects. |
| SEO Suite | Both NOINDEX canonical modes passed 16 checks across filtered and paginated pages. The exact landing rule retained priority, a different NOINDEX combination omitted the canonical, and SEO Suite title and description each retained one Page 2 suffix. |
| Group intersection | In ALL mode, the Running-or-Hiking group returned seven distinct products. Adding Camping left Blue Narrow. Applying Hiking and Camping as separate selections returned zero. Names and totals matched the fixture. |
| Storefront browsers | Hyvä and Luma passed instant selection, Back, heading and banner changes, group plus Narrow, reset, preview, cancel, and apply. Mobile apply was checked at 390 px. |
| Price and pagination | Amber with price 10–20 returned one product. Removing price restored two products and the Amber path. The first-page duplication with SEO links enabled was corrected. Loading six more cards yielded 12 distinct products and a toolbar range of 1–12 of 12. |
| Administration | Magento transactions on both sites verified brand operations, bulk slider membership, and order preview and application. Changes were rolled back. A temporary Admin account with two-factor authentication opened and resaved the Color profile and opened the brand and analytics pages. The account was removed. |
| Luma store view save | In Chromium after two-factor login, the Luma scope displayed the Trail pair group, keyboard focus on both SEO switches, and one condition on the amber-page rule. Saving a revised H1 persisted it after reopening. Only `stores/2` changed, and both website-level values remained at baseline. Guest browser and HTTP showed the new H1 only on Luma. Title, description, canonical, and robots were checked on both sites. Enter on Remove Amber filter restored the category heading. Enter on Filter by Amber restored the scoped landing heading. Original configuration was restored, and zero test account, role, 2FA, or session rows remained. |
| GraphQL and analytics | Directory, slider, and related products were checked. Three submissions including one retry recorded two uses and one daily active tab. Category totals were isolated and an invalid category was rejected. |

[Combined acceptance scenarios](PARITY.md)

## Inventory, pricing, and large selections

An isolated installation passed 17 Magento CLI integration scenarios before and after switching to production mode. Expected and actual SKUs and counts were checked for each scenario. [Commerce fixture procedure](../Test/Integration/Commerce/README.md)

- Guest and member group pricing changed results for the same range. The member fixture used EUR 50 for a product with a EUR 100 regular price.
- With a 1.25 conversion rate and 20% tax, a product with a EUR 20 base price displayed USD 30. The widget's lower bound displayed USD 25. The check confirmed the before-tax notice and conversion to base currency in the link.
- In the isolated websites, the price filter HTML was checked with different tax settings. Hyvä showed the notice for prices entered inclusive of tax, and Luma explained before-tax filtering. These checks established the notice text with product prices held constant.
- A reservation depleted the first website's stock while the second website retained eight units across two sources. Native zero-stock backorders and the positive salable quantity filter were checked separately.
- A grouped product and dynamic-price bundle matched price selections. Combined price ranges, availability, and special offer conditions were also verified.
- Adding 12,550 simple products to eight existing records gave 12,558 indexed products. One full reindex took 22.37 seconds and peaked at about 220 MiB resident memory.
- Across 24 consecutive directory calls before and after compilation, results contained 251 brands with 50 products each. A batch size of 120 produced three searches per call. Both sitemap checks returned 251 records.

## External cache

Two Varnish 7.7.3 instances used the standard Magento Varnish 7 VCL, local backend addresses, and backend probes disabled. Two Luma requests without guest X-Magento-Vary returned UNCACHEABLE. After obtaining Magento guest context, 40 requests across the caches yielded 14 MISS, 22 HIT, and four UNCACHEABLE responses for `no-store` JSON. After changing and restoring Luma configuration at website and store view scopes, only Luma regenerated HTML. Hyvä retained cache HITs. [Varnish procedure](PARITY.md#varnish-checks)

## Earlier checks and measurements

The following results are from an earlier module revision. Its table and test counts are historical and separate from the follow-up totals. The checks covered the two local websites. Collection features required explicit enablement.

| Check | Observed result |
| --- | --- |
| Installation | Composer path mirror, setup upgrade, DI compilation, English static assets for Hyvä, Luma, and Admin, and a full reindex. Schema was current. |
| Clean databases | One Magento installation with Hyvä and a separate copy without Hyvä packages. Installation produced zero products and two analytics tables. The second copy passed disable, schema upgrade, and re-enable checks. Temporary databases, grants, indexes, and files were cleaned up. |
| Static validation | Composer strict validation, PHP lint, PSR-12, and 36 XML files against Magento schemas. Source and deployed assets matched in all three areas. |
| PHPUnit | 183 tests and 805 assertions |
| JavaScript | 39 Node tests, including deferred group selection and bulk record removal |
| HTTP | 434 checks across nine runs. Category and search 132, configurable 64, all products 6, extra conditions 84, ranges 76, and HTML and JSON 72. |
| Browsers | Both themes passed selecting and removing options, search, expansion, active filters, sorting, browser history, mobile panel, price and size, Product Scroll, and brand menu. |
| Permissions | 27 requests across three REST resources exercised separate read, create, replace, and delete permissions. Invalid scope returned 404 and missing permission 401. Test integrations were removed. |
| CLI | One record per type. Dry run preserved data, a mismatched scope was rejected, import succeeded, re-export matched byte for byte, and inheritance was restored. |
| GraphQL | Directory, slider, related products, and current SKU exclusion across both sites. A disabled store view was checked separately. |
| FPC | Warm URLs, disabling, changed settings, invalid data rejection, and restored inheritance were checked at website and store view scope without manually clearing pages during the test. |
| Analytics | Collection defaulted off. Two identical valid form submissions produced one record. Invalid format returned 400 and invalid Origin or form key returned 403. Preview and confirmation applied order 5, 4 once. Retention was checked. |

## Shopper scenarios

- Amber returned two of the 12 initial products. Amber or Blue returned four. Adding Narrow left Amber Narrow and Blue Narrow. Option IDs reflect the local fixture. Hyvä example `http://local.magento2:8184/kramkit-trail.html?kk_tone=4,5&kk_fit=14` · Luma example `http://local.magento2:8185/kramkit-trail.html?kk_tone=4,5&kk_fit=14`
- Running and Hiking matched six products each. The union contained seven distinct products, with five in both sets. Adding Amber returned two. This exercised multiple attribute values on one product.
- Coral and Wide returned zero. Native links for removing a condition or clearing all conditions restored products. Applying a selection on page 2 reset pagination and kept the search term and sort.
- Running and Hiking in ALL mode returned five. Price 15–35 returned two, length 10.5–12.5 cm returned three, selecting the absence of water resistance returned six, and Special Offers returned three. Union of price ranges and intersection of conditions were verified.
- On both themes, Amber or Blue plus Wide returned Diagonal with Blue selected. This confirmed that all conditions match the same available variant. Hyvä fixture `http://local.magento2:8184/kkvariantmatrix.html?kk_tone=4%2C5&kk_fit=15` · Luma fixture `http://local.magento2:8185/kkvariantmatrix.html?kk_tone=4%2C5&kk_fit=15`
- Loading the next batch at limit six yielded 12 unique cards. Opening page 2 directly allowed the previous batch to load. Restoration after Back and keyboard focus were checked.
- At 390 px on Hyvä under CSP without `unsafe-inline` or `unsafe-eval`, applying Amber, then Amber and Blue, then Blue yielded 2, 4, and 2 products. Preview and final totals matched and URLs stayed stable until confirmation. The panel reopened after Apply, desktop-to-mobile resizing, and pressing Enter. The original CSP settings were restored.

## Configuration and indexing

- Magento rendered the Admin configuration forms and saved settings through its configuration model. On both sites, Special Offers appeared only above products, Availability appeared in both panels, and rating was hidden. The tooltip displayed the expected text. Special Offers returned three products and reset restored 12.
- Category tree selections on All Products yielded 12 and two products individually, 14 combined, and three with Amber. Adding an active category canceled the strict title match and updated the canonical and JSON active conditions. A nonexistent ID was ignored. Composition of page titles, descriptions, keywords, option descriptions, and one Page 2 suffix was verified.
- Category 4's sitemap contained the Amber link for width 14 and omitted it for width 15. Rules stayed scoped to the correct website. Native, friendly, and unknown URLs, normalized navigation, and retention of search parameters were checked.
- Both brand dialogs narrowed results to Amber. Escape cleared the search, then closed the dialog and restored focus on a second press. Manual sort returned Wide, Narrow, Diagonal. The `makers` prefix and active CMS intro loaded. Reserved or duplicate paths were rejected. Two aggregation searches processed 251 supplied IDs per site. Blue and Amber were in separate batches and matched the baseline counts of four and three. The other 249 IDs had no matching products.
- One isolated installation contained 1,255 simple products under 251 populated brands. Each brand had five products and the sitemap contained 251 entries. Batch size 250 produced exactly two searches per call in 12 consecutive directory calls. The first took 119.28 ms and later calls took 5.54–8.24 ms in one PHP process. These are directory method timings without browser traffic or page rendering.
- On Luma, changing one product's rating from 100 to 80 and back through mview changed its five-star count from 1 to 0 to 1. Hyvä retained one. Both sites used warm URLs.
- With positive salable quantity enabled on Luma, a 100-unit reservation and compensation changed counts in stock from 12 to 11 to 12 and out of stock from 0 to 1 to 0 after synchronization. Hyvä remained at 12 and 0 using native stock status. Test reservations and cursor were removed, inheritance restored, and the index rebuilt.
- On both themes, `makers/amber-4.html` showed three products and `all-products.htm` showed 14. The normalized alias `warm-amber` matched two in the category and three on All Products. The brand with the Narrow filter returned two. Directory and GraphQL emitted the correct suffix for all ten brands with a batch size of three.

## Local catalog performance

Apple M2, 16 GB RAM. The CLI bootstrapped Magento and requested a category filtered by one color and one width. Each configuration ran 12 FPC misses and 12 repeated requests. The table shows misses with median and nearest-rank 95th percentile timings. These measurements characterize a small integration catalog.

| Theme | Module | p50 / p95, ms | Median SQL | OpenSearch search counter increase | Memory peak, MiB | Gzip HTML bytes |
| --- | --- | --- | --- | --- | --- | --- |
| Hyvä | Disabled | 294 / 367 | 50 | 6 | 78.5 | 58,046 |
| Hyvä | Enabled | 313 / 331 | 51 | 8 | 78.5 | 61,009 |
| Luma | Disabled | 288 / 375 | 53 | 6 | 76.5 | 11,442 |
| Luma | Enabled | 306 / 333 | 54 | 8 | 78.5 | 14,350 |

An active attribute with independent counts can require an extra search with its own restriction removed. Repeat Hyvä HIT medians were 52 and 53 ms with zero searches. A repeated Luma CLI request without a cookie was a MISS. HTTP with the guest cookie confirmed HITs on both websites.

## Reproducing the checks

Run the following from the local Magento root. The private lab directory supplies service configuration and fixture ID manifests. Other installations require their own manifests.

```sh
LAB=../.kramkit-lab
MOD=../magento_modules/modules/KramKit_LayerNavigation
zsh "$LAB/start.sh"
php bin/magento store:website:list
php bin/magento indexer:status
zsh "$LAB/unit.sh"
zsh "$LAB/suite.sh"
```

The suite should report nine zero exit codes. After code changes, synchronize the Composer mirror, recompile, deploy static assets, and verify again. Run the schema upgrade and reindex when changing schemas or the indexed fields. [HTTP smoke test](../Test/Integration/smoke.py)

## Verification limits

1. The 100,000-product and million-product categories used a controlled distribution of simple products. Repeat the checks with the target catalog, price groups, inventory, customer traffic, third-party customizations and caching topology before setting capacity targets.
2. Browser checks used one shared stock. Multiple stocks were checked through CLI. Pricing covered EUR, USD, and one tax rate for prices entered excluding tax. Other rates, cross-border rules, and tax-inclusive entry need separate coverage.
3. Strict `script-src` checks covered the Magento Open Source 2.4.9 catalog. The tested Hyvä theme was Default CSP. Stock Luma used the KramKit_LumaCsp companion. Third-party scripts, custom templates, customer accounts, checkout, edge caches with strict CSP, the complete Admin workflow, additional screen readers, and other Magento versions need separate acceptance.
4. Shared local OpenSearch blocked index creation at 18.4 GiB free. Its 21, 19, and 13 GiB thresholds were preserved. The archive test used a temporary OpenSearch 2.12.0 instance on port 19215 with 17, 16, and 13 GiB thresholds. Tests used local catalog data and templates and did not use Redis. The host Magento Composer audit identified advisory PKSA-b567-hr8h-6y87 for `predis/predis` 2.4.1. The package has no audit exception for it.
5. The configuration guide is derived from the module’s admin XML and declared defaults. Some G0–G6 checks require additional environments and human sessions. The distributable remains unpublished. [Configuration map](configuration-map.md) · [Roadmap criteria](ROADMAP.md)
6. The [Liveview check](#hyvä-cms-liveview-compatibility) covers a CMS block linked from a landing rule. The browser check used version 1.3.3. Earlier versions were checked in isolation. Editing landing rules as their own Liveview content type is outside the integration scope. [Hyvä custom content types](https://docs.hyva.io/hyva-commerce/features/cms/extending-for-other-content-types.html)

## Strict script policy on catalog pages

The first site used Hyvä Default CSP 1.5.7. The second site used Magento Luma with the separate free KramKit_LumaCsp module. Install the companion under `app/code/KramKit/LumaCsp` and follow its README. On this fixture, regular Hyvä Default requires runtime Alpine compilation. [Hyvä CSP installation](https://docs.hyva.io/hyva-themes/writing-code/csp/hyva-default-theme-csp-installation.html)

The test set `csp/mode/storefront/report_only`, `csp/policies/storefront/scripts/inline`, and `csp/policies/storefront/scripts/eval` to zero. This enforced catalog scripts without `unsafe-inline` and `unsafe-eval`. Styles and other directives used their original settings.

- Magento authorizes some scripts per request. The catalog registers the hash of the exact script content the browser receives when that content is approved by Magento's renderer. Built-in FPC caches approved hashes with their corresponding HTML. Cache reads verify status and content. Arbitrary scripts in HTML receive no authorization through this mechanism.
- The Luma adapter operates on catalog pages when CSP blocks dynamic compilation. It supports Magento's built-in Knockout expressions and templates for loaders, dialogs, and prices. Check extension templates separately for compatibility.
- On local fixtures with All Products, built-in FPC, and `X-Magento-Cache-Debug` enabled, clear the page cache and run `python3 -B Test/Integration/strict_csp.py` from the module directory. Add `--brands` with the `kk_tone` brand directory enabled. The test checks the active CSP header, authorization of inline executable scripts, and repeated cache reads. The extended run passed 54 responses across both sites for category, filter, sort, search, variants, All Products, directory, dialog data, and brand pages. It also checked Hyvä core functions and confirmed no indexing for the dialog data endpoint.
- Both themes passed instant selection on desktop and Apply on mobile. In category and search, Amber reduced 12 products to two. The amber and blue fixture variants were both priced at EUR 20. Numeric price changes were tested separately in the renderer. Adding and removing a EUR 15 product through the mini-cart worked on both themes. Browser requests to external resources were restricted during the test.

The directory no longer rebuilds the head in a way that removes Hyvä functions. With the menu link and popup enabled, keyboard Enter opened the dialog, the search field gained focus, and Amber returned one result. Keyboard activation of the close button restored focus to the menu link. The repeat run recorded no JavaScript errors or CSP violations.

Original themes, CSP settings, and brand configuration were restored. Hyvä Default CSP remained installed for subsequent tests. Luma's adapter was inactive in ordinary report-only mode. After restoration, 202 HTTP checks passed. They covered 66 category and 66 search requests, 32 variant catalog requests, and three All Products requests per storefront.

## Hyvä CMS Liveview compatibility

Isolated checks used actual editor classes, block models, and store selectors from Liveview 1.1.1, 1.2.3, and 1.3.3. Repositories, databases, permissions, and URL generation were fixtures. Four tests passed per version with 164, 164, and 186 assertions respectively. They covered route and parameters, permissions, disabled features, store precedence, and the native form fallback. A separate Magento transaction verified that a scoped block wins over a global block with a differently capitalized identifier. The transaction was rolled back. The distribution excludes the Hyvä CMS code.

The local Magento Open Source 2.4.9 installation ran 274 PHP tests with 1,519 assertions before adding the optional CMS packages. With the packages installed, 268 tests passed with 1,307 assertions. Six tests that substitute editor classes skipped when those classes were present. Other checks passed across 120 JavaScript tests, 17 catalog harness tests and six translation dictionaries with 922 phrases each.

With Hyvä CMS Liveview 1.3.3 enabled, an administrator signed in with two-factor authentication and opened **Amber Welcome Note** from **Category Landing Rules**. The generated editor action resolved to the expected CMS block and Hyvä store view. The preview showed the original text. The 100,000-product category showed that text once with Amber selected, with no copy on Blue or the other website.

Saving new text as a draft changed the stored draft only. Reopening the editor restored that draft. Reloading after another unsaved edit discarded the edit and retained the saved draft. Guests still saw the original published text on a full-page cache hit and a separate cache miss. The seeded block lacked a publication timestamp, so Liveview initially showed a warning about publication history. Publishing through the editor supplied the timestamp, cleared the warning and displayed **Published & Live**.

The first guest request to the original Amber URL after publication was a cache miss. It showed the new text exactly once without a manual cache flush. The repeat hit and a separate fresh request agreed. Blue and the Luma website showed neither version. The stored published document and draft agreed, and the same category, filter, store and block identifier still matched the landing rule. See the [merchant workflow](CONTENT.md#check-a-cms-block-before-publishing).

With both CMS modules active, Magento compiled dependency injection from the installed archive. A post-compilation check passed 48 HTML and JSON requests covering all 24 website, scenario and response-format combinations. Twelve additional requests verified the price buckets on pages 1, 1,667 and 16,667 in both formats on both websites. The published block was still scoped to the expected selection on the Hyvä site.
