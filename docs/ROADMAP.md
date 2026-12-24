# KramKit Improved Layered Navigation roadmap

**KramKit.com** · `KramKit_LayerNavigation` · Magento Open Source · Hyvä and Luma

The roadmap covers **78 tasks** across seven phases and ongoing quality checks. Each task has dependencies, a deliverable, and acceptance criteria. The [configuration map](configuration-map.md) lists the settings declared by this module.

**Checkpoint on December 22, 2026.** The [delivery plan](DELIVERY.md) assigns all 78 tasks. The [verification record](VERIFICATION.md) reports results from two local sites and lists open criteria. Gates G0–G6 require evidence of behavior.

## Next release priorities and evidence

The target is faster product discovery with fewer dead ends. Judge each change by the number of correct results, actions needed to reach a product and the cost of each interaction. Use the same catalog, theme, website, price context, inventory, cache state and device for paired comparisons. A successful demonstration on one theme does not count for the other.

| Priority and owner | Deliverable | Acceptance check |
| --- | --- | --- |
| 1 · Storefront search | Make misspellings recoverable inside a filter. | An exact substring wins. A single typo in a supported word yields labeled suggestions without changing the product list. Escape restores the prior selection and display. Exercise a list with more than 1,000 choices. |
| 1 · Navigation | Give shoppers a way out of empty combinations. | Offer only available alternatives from active any-of filters. Preserve other filters, search text and scope. No speculative requests. A chosen link yields products and Back restores the empty listing. |
| 1 · Returning shoppers | Let shoppers name their saved selections. | Verify keyboard editing, reload, another tab, blocked storage and removal. Names remain on the device. Share links carry only the public selection. |
| 1 · Search engineering | Measure exact facet counts at 100,000 indexed records. | Check product IDs, distinct parent counts and invalid variant combinations against an independent calculation. Report listing and facet latency separately. See the [scale test](VERIFICATION.md#search-engine-scale-test). |
| 2 · Platform and QA | Test the entire Magento pipeline on a dedicated local 100,000-product installation. | Measure full and incremental indexing, cold and warm pages, HTML and JSON, memory and failures. Exercise 1, 4 and 16 concurrent sessions for 30 minutes per run. Require correct prices and counts, no cross-store leaks or failed requests. Investigate any p95 regression over 10% against the previous release across three repeated runs. |
| 2 · Theme integration | Test combinations of search, SEO, page optimization, consent, full-page caching and strict CSP. | Toggle one integration at a time in an isolated store. Compare SKUs, totals, URL, canonical, robots, cache identity, analytics and Back behavior on both themes. Include a stock or price change followed by reindexing. |
| 2 · Accessibility and usability | Validate real shopping tasks with keyboard, screen reader and touch. | Test all seven locales, 320 px layouts and 200% zoom. Record focus order, announcements, completion time, abandonment and unintended changes. Fix inaccessible controls before release. |
| 3 · Merchandising | Surface recurring empty selections in the optional local usage report. | Aggregate counts by website and attribute without raw search terms or customer identifiers. Apply existing retention and access controls. Verify with collection both disabled and enabled. |

### Local implementation status

The December 23 update includes [daily ordering](ANALYTICS.md#daily-filter-order), [one-step confirmation of the current preview](LISTING.md#confirm-a-preview), a [million-product fixture](../Test/Integration/CatalogLoad/README.md#one-million-visible-products) and a [paired field study](../Test/Integration/FieldStudy/README.md). Use the [platform checks](VERIFICATION.md#platform-contracts) to separate framework coverage from complete storefront acceptance.

Both themes have spelling suggestions that require a shopper choice, recovery links and named saved views. The local report now provides an attribute breakdown of empty selections. The [large catalog verification](VERIFICATION.md#100000-product-magento-catalog) covers the indexed Magento fixture, category isolation, price boundaries, cache behavior, translations and integrations. The [fixture guide](../Test/Integration/CatalogLoad/README.md) lists the required settings and local commands.

The [screen reader check](VERIFICATION.md#keyboard-and-screen-reader-checks) covers keyboard use with Orca and Chromium on both themes. The [Liveview check](VERIFICATION.md#hyvä-cms-liveview-compatibility) covers opening the linked CMS block from a landing rule.

Before making usability claims, complete observed shopping sessions with assistive technology and test the merchant's actual catalog and third-party integrations. See the [verification limits](VERIFICATION.md#verification-limits) for release scope.

For an external comparison, test the same product-finding tasks in counterbalanced order on independently installed builds. Establish the baseline before measuring. Require repeatable improvements in task completion and time, no loss of relevant results, and no regression in accessibility, data isolation or stability. Report the sample, configuration and uncertainty with every claim. The [verification record](VERIFICATION.md) distinguishes completed checks from the remaining work.

### How to decide whether a change helps

Use separate local installations with identical product and inventory snapshots. Randomize which build a shopper uses first and give them equivalent tasks with different product names on the second build. Include keyboard, pointer and touch sessions on both themes. Keep the starting URLs and scripted goals fixed within each group. Record each attempt, including failures and timeouts.

| Task | Definition of success | What to measure |
| --- | --- | --- |
| Find a misspelled color in a long list | The shopper reaches the requested SKU without selecting a wrong color. | Completion, time to first correct product, keystrokes, accidental filter changes |
| Recover from an empty combination | The shopper keeps the required constraint and reaches an in-stock variant. | Extra actions, time, requests, loss of unrelated filters |
| Revisit a selection after a reload | The shopper identifies the right set, opens it and gets the same SKU set. | Completion, elapsed time, errors, exposure of private labels in public links |
| Configure a storefront | A merchant changes placement on one website, confirms the second is unchanged and restores inheritance. | Time, incorrect scope changes, number of saves, need for help |
| Refresh availability | A stock update removes the last sellable child for one color and size. | Incorrect counts, time until listing and facets agree, cache invalidation |

Before the study, choose the primary outcome, a minimum useful improvement, the number of participants and the non-inferiority margin for secondary outcomes. Use a pilot to estimate variance. Compare paired outcomes with confidence intervals by theme and device. An improvement on one task supports a claim about that task only. Treat incorrect products, store data leaks, keyboard traps and broken history as release blockers regardless of speed.

## 1. Product scope and implementation principles

Design around product discovery, accurate counts and clear recovery when a filter excludes every product. Keep the PHP services, presentation, configuration model and public APIs under KramKit’s own contracts. Support Magento theme conventions through scoped integration points.

All planned features remain free. New source code uses MIT. Merchants install their theme independently. Use separate packages where they let merchants install integrations independently.

The first acceptance scope covers select and multiselect EAV filters with OR within an attribute and AND between attributes, accurate counts, reproducible URLs, active selections, option list expansion, option search, text and visual swatches, admin settings, and a shared option template for Hyvä and Luma. It uses regular page navigation. AJAX, numeric and system filters, and extensions follow in later phases.

## 2. Environment and delivery workflow

The local Hyvä at `http://local.magento2:8184/kramkit-trail.html` and Luma at `http://local.magento2:8185/kramkit-trail.html` storefronts use one separate Magento instance with synthetic fixtures, dedicated indexes, a database, and a cache. Run checks locally with test data and isolated dependencies. The verification record lists the tested versions.

The lead manages dependencies and gates, approves contracts, assigns independent tasks, and integrates results. Assign one implementer per task, explicit file ownership, and one independent reviewer. Give shared schema, DI, URL contracts, and the test environment one writer each, and sequence dependent work. Theme adapters and independent QA preparation can run alongside domain work once the contracts settle. The lead retains architectural decisions, integration, and final acceptance.

Assign browser, admin, and desktop work to a dedicated browser tester. Provide the exact local URL, starting state, steps, expected result, and required evidence. One operator controls the shared session. Independent QA compares the product against the expectations. The lead then reviews changes and compares actual SKUs, counts, URLs, and configuration with the fixtures before accepting a gate. Reports, screenshots, and isolated passing tests are supporting evidence.

Each task record includes its ID, priority, owner, dependencies, file scope, deliverable, acceptance criteria, verification commands or scenarios, actual outcome, and open defects. Split changes that exceed a manageable review and preserve the parent ID. P0 covers the initial scope and required safeguards. P1 covers core navigation. P2 covers content, SEO, brands, and APIs. P3 covers optional capabilities and full coverage.

## 3. Architecture contracts

- Keep the domain core theme-independent. It owns normalized request state, filters, options, availability, counts, active selections, and URLs. HTML, AJAX, and future APIs share DTOs and service contracts.
- Separate configuration reads, URL parsing and building, filter application, aggregations, presentation, and SEO. Use targeted Magento extension points. Replacing the full-text collection requires an architectural decision.
- Compute an attribute's disjunctive count with all active conditions except its own. Define count semantics and zero-count option behavior as a tested contract. Count unique visible catalog products, accounting for joins and child SKUs.
- Specify default, website, and store scope, inheritance, ACL, validation, and invalidation tags. Use declarative schemas for owned tables and document their lifecycle. Use supported Magento mechanisms for EAV changes.
- Share the server-rendered option template and independent JavaScript between Hyvä and Luma. Each theme controls its own panels and mobile menu. Keep theme-specific behavior such as post-AJAX initialization in adapters. Verify strict CSP and full-page fallback.
- Keep explicit dependency boundaries for optional capabilities. Record Composer package boundaries in an ADR before implementation. The core module uses the `KramKit_LayerNavigation` namespace.

## 4. Phase 0 — reproducible foundation

| ID / priority | Depends on | Deliverable | Acceptance criteria |
|---|---|---|---|
| <a id="f00"></a>F00 / P0 | — | Local inventory of Magento, PHP, search engine, Hyvä, Luma, CSP mode, and proposed support matrix | Only tested versions appear as supported. Every matrix dimension has a local check or an explicit blocker |
| <a id="f01"></a>F01 / P0 | F00 | Instructions for isolated `local.magento2`, separate resources, and fixture restoration | The local host opens the intended installation. The run uses isolated test resources and produces no external side effects |
| <a id="f02"></a>F02 / P0 | F01 | Deterministic synthetic fixtures and expected SKUs and counts | Reloading creates the same dataset. Fixtures are synthetic. Removal affects only test entities |
| <a id="f03"></a>F03 / P0 | F00 | ADR for filters, state, counts, URLs, configuration, themes, and search boundaries | The contract gives OR/AND, empty-state, and invalid-request examples. The lead and QA approve the expected behavior before implementation |
| <a id="f04"></a>F04 / P0 | F03 | Package skeleton, registration, Composer metadata, license, and baseline static checks | Local install, enable, and disable work independently of commercial modules. Magento configuration validates |
| <a id="f05"></a>F05 / P0 | F02, F03 | Independent QA plan, requirements traceability, and [field guide](configuration-map.md) | Each initial criterion has a scenario, expected result, and reviewer. Each system field has one decision and a task link |

F02 uses two stores with different labels, categories with and without layered navigation, excluded categories, and simple, configurable, bundle, and grouped products. Include select, multiselect, boolean, color swatch, and numeric attributes, long lists, and options with zero products. Add hidden products, unavailable color-size pairs, stock sources, price boundaries, currencies, and customer groups. Add dedicated fixtures for ratings, sale and new status, Unicode, and special characters. Freeze the reference time for date assertions.

## 5. Phase 1 — EAV product attribute filters

| ID / priority | Depends on | Deliverable | Acceptance criteria |
|---|---|---|---|
| <a id="e01"></a>E01 / P0 | F03, F04 | Select and multiselect input normalization and context validation | Duplicates are removed. Unknown attributes or IDs, oversized lists, and invalid types follow defined rules. Store switching preserves availability boundaries |
| <a id="e02"></a>E02 / P0 | E01 | OR within one attribute and AND between attributes | Two colors and a size return the expected SKUs. Single-select mode defines how it handles multiple values. Each configurable product appears once |
| <a id="e03"></a>E03 / P0 | E02 | Provider for available options and disjunctive counts | After choosing two colors, other eligible colors remain available according to the contract. Parameter order does not affect counts. Zero-count options follow Magento's mode |
| <a id="e04"></a>E04 / P0 | E01 | Query-string URLs and active selections | Direct navigation restores state. Removing one value or clearing selection preserves search and allowed toolbar parameters. Changing filters resets pagination |
| <a id="e05"></a>E05 / P0 | F04, F03 | Attribute settings for single/OR, counts, limits, search, appearance, order, and global activation | Saving and restoring store-scope inheritance work. ACL denies unauthorized edits. Validation rejects invalid settings |
| <a id="e06"></a>E06 / P0 | E03, E04, E05 | Hyvä list, checkboxes/radios, active state, and full navigation | Category and search match the expected SKUs and counts. Keyboard controls and labels are accessible. Links can filter with JavaScript disabled |
| <a id="e07"></a>E07 / P0 | E06 | Hyvä expanding and collapsing option lists and local option search | Selected options stay accessible when collapsed. Search spans the returned option list and handles Unicode. An empty result is visible |
| <a id="e08"></a>E08 / P0 | E06, E05 | Visual and text filter swatches in Hyvä | Color, texture, and text have accessible names and visible selected/disabled states. Missing images use a fallback. URLs and counts match the list |
| <a id="e09"></a>E09 / P0 | E03, E04, E05 | Luma lists, active selections, long lists, and option search | The E06–E07 fixtures pass in Luma. Handlers register once and Luma works independently of Hyvä |
| <a id="e10"></a>E10 / P0 | E09, E08 | Luma swatches and the shared presentation contract | Labels, accessibility, and states match E08. Switching theme preserves product selection and URLs |
| <a id="e11"></a>E11 / P0 | E02–E10, F05 | Independent acceptance, defect fixes, and lead review | Category, search, store scope, zero results, malformed URLs, cache, strict CSP, desktop, and mobile pass in both themes. All P0 defects are resolved |

E05 can proceed alongside E01–E04 once DTOs are agreed. Assign E09 separately after the contracts stabilize. The core owner handles shared services. E11 begins with the independently defined F05 expectations.

## 6. Phase 2 — core navigation and AJAX

| ID / priority | Depends on | Deliverable | Acceptance criteria |
|---|---|---|---|
| <a id="n01"></a>N01 / P1 | E11 | ALL for multiselect and boolean filters | ALL returns products that include every requested value. Single-value attributes have documented behavior. Boolean attributes use an appropriate renderer |
| <a id="n02"></a>N02 / P1 | E11 | Category include/exclude, dependent attributes or options, and single available option | Dependency groups combine with AND, with ANY within each group. An applied filter remains removable after its panel is hidden. Visibility rules preserve catalog permissions |
| <a id="n03"></a>N03 / P1 | E11 | Option sorting, featured items, tooltips, overflow, and active selection limits | Position, label, and count sort predictably. Featuring and limits preserve selection. Tooltips are keyboard accessible and render safe content |
| <a id="n04"></a>N04 / P1 | N02, N03 | Sidebar/Top/Both, positions, accordions, sticky behavior, and responsive placement | Panels share state and have unique IDs. Filters remain usable in one-column layouts. Sticky panels leave controls reachable on small screens |
| <a id="n05"></a>N05 / P1 | E11 | AJAX JSON contract for products, facets, total, URL, content, and errors | JSON and full-page responses describe the same state. Cache varies by context. Unknown formats return controlled errors |
| <a id="n06"></a>N06 / P1 | N05, N04 | Hyvä instant AJAX, history, toolbar, scrolling, loading, and errors | Back/Forward and direct URLs restore state. Stale responses leave current state intact. Filters reset the page. Sorting and pagination preserve filters. Errors offer a retry or direct link |
| <a id="n07"></a>N07 / P1 | N05, N04 | Luma AJAX and component reinitialization | Repeated refreshes register listeners once. Luma passes all N06 scenarios with the same outcomes |
| <a id="n08"></a>N08 / P1 | N06, N07 | Desktop/mobile Apply, distinct draft/applied states, and preview count | Before Apply, the list and address retain the applied state while the count reflects the draft. Clear and Cancel follow defined rules. Breakpoint changes preserve applied state |
| <a id="n09"></a>N09 / P0 | N08 | CSP matrix and safe AJAX/Apply fallback | Strict CSP stays active, with data handled as data. Unsupported HTML replacement navigates to a validated same-origin URL and preserves selection |
| <a id="n10"></a>N10 / P1 | E11 | All Products for the current store root, configurable route, and breadcrumbs | Each store uses its own root. The route coexists with CMS and category routes. Disabling the page releases the URL. Brand multiselect follows a defined policy |
| <a id="n11"></a>N11 / P1 | N01–N10 | Integrated acceptance of core navigation | Repeated requests, search, sorting, paging, Apply, both panels, and store/currency switching agree in both themes |

## 7. Phase 3 — price, category, stock, and special filters

| ID / priority | Depends on | Deliverable | Acceptance criteria |
|---|---|---|---|
| <a id="s01"></a>S01 / P1 | N11 | System or fixed-step price ranges, open endpoints, and multiple ranges | A boundary product falls in the documented range once. Customer group, tax display, and currency yield the expected SKUs and labels |
| <a id="s02"></a>S02 / P1 | S01 | Slider and manual boundaries in both themes, plus decimal attributes | Normalize open or reversed bounds, locale, min/max/step, and rounding. Sliders apply to supported numeric fields. Custom units keep their own scale |
| <a id="s03"></a>S03 / P1 | S02 | Units, decimal places, color, and slider styling | Range interval and slider step are independent. Out-of-data ranges have a defined empty or fallback state. Keyboard interaction works |
| <a id="s04"></a>S04 / P1 | N11 | Category tree, anchor, root/current/children, depth, exclusions, single/multiple selection | Single mode navigates by contract. Multiple selection returns the union. Counts stay inside the store root. Display the aggregation limit when applicable |
| <a id="s05"></a>S05 / P1 | S04 | Folding/flyout, labels and images, category thumbnail, child categories block and carousel | Both blocks have independent settings. Missing images and empty categories have a fallback. Looping activates only with sufficient items |
| <a id="s06"></a>S06 / P1 | N11 | Stock and salable quantity through Magento/MSI contracts | Check simple products in and out of stock, reservations, and out-of-stock visibility disabled. Document supported salable-filter product types |
| <a id="s07"></a>S07 / P1 | N11 | Rating filter with cumulative thresholds | Five stars match 4+. Products without reviews follow an explicit rule. Store-specific ratings stay isolated |
| <a id="s08"></a>S08 / P1 | N11 | New product status in the store time zone | One or two date limits, day boundaries, and expired ranges work. The configured new-date interval determines eligibility |
| <a id="s09"></a>S09 / P1 | S01 | On Sale and composite price index verification | Website, customer group, and time determine final-price discounts. Catalog rules and child special prices are covered. Cart coupons leave catalog sale status unchanged |
| <a id="s10"></a>S10 / P1 | S06, E02 | Exclude unavailable configurable options from facets and search | An unavailable child SKU cannot qualify its parent by itself. Check classic stock, MSI, and reindexing separately. Document matching color-size pair semantics |
| <a id="s11"></a>S11 / P1 | S10, N06, N07 | Select an available swatch automatically on configurable cards | The card selects only eligible values. Images, price, and state remain consistent after AJAX, sorting, and Back. Cart adds require an explicit action |
| <a id="s12"></a>S12 / P1 | S01–S11 | Acceptance for special filters and indexes | Stock, price, date, rating, and category changes affect SKUs and counts after the necessary index and cache updates in both themes |

## 8. Phase 4 — content, landing pages, and SEO

| ID / priority | Depends on | Deliverable | Acceptance criteria |
|---|---|---|---|
| <a id="c01"></a>C01 / P2 | N11 | Store-scoped option title, description, image, CMS top/bottom, meta, alias, and featured content | Defaults and overrides resolve correctly. Deleting an option cleans up unsafe references. ACL restricts editing and uploads |
| <a id="c02"></a>C02 / P2 | C01 | H1, description and meta composition, separators, before/after/replace, and image/CMS priority | Two selected options have a deterministic order. The first eligible image or block follows documented precedence. Brand appears once. AJAX and direct URLs agree |
| <a id="c03"></a>C03 / P2 | C01 | Attribute icons and configurable tooltips on product pages | Supported types use appropriate alt text and escaping. The product page keeps its designated layout |
| <a id="c04"></a>C04 / P2 | C02 | Landing page CRUD for store, category, conditions, content, canonical, robots, and mass delete | Strict mode rejects extra conditions or options and non-strict allows them. Multiple matches have a defined priority and tie-break. Empty descriptions inherit only as configured |
| <a id="c05"></a>C05 / P2 | C04 | Optional Hyvä CMS editor live preview and landing page sitemap | The module works with the editor absent. The sitemap contains accessible URLs for the intended store. Routing requires an actual landing route |
| <a id="u01"></a>U01 / P2 | E04, C01 | Original SEO URLs with attribute/option aliases, separators, suffix, filter key, and route exclusions | Parsing a generated URL restores state. Test Unicode, special characters, and alias collisions. Price stays in the query string unless a separate contract handles it |
| <a id="u02"></a>U02 / P2 | U01, N10 | Normalization and store/currency changes | Equivalent URLs have a defined normalized form. Redirects stay within the expected site and terminate. CMS, API, and service routes remain functional. Brand and All Products suffix behavior agrees |
| <a id="u03"></a>U03 / P2 | U02, C04 | Robots index/follow by attribute, selection count, and pagination, plus link nofollow | Cover conflicts among global, attribute, and landing rules. Every URL yields one consistent robots result and correct link relations |
| <a id="u04"></a>U04 / P2 | U03 | Category, brand, and All Products canonicals, noindex, prev/next, and page metadata | Test current, unfiltered, brand, first page, and path-without-query modes. Removing query parameters preserves path filters. Canonical URLs resolve, tags are unique, and chains terminate |
| <a id="u05"></a>U05 / P2 | C05, U04 | Independent SEO audit of the synthetic catalog | Direct, AJAX, and Back agree on H1, title, description, robots, and canonical. The sitemap lists eligible URLs for its own store |

## 9. Phase 5 — brands and programmatic interfaces

| ID / priority | Depends on | Deliverable | Acceptance criteria |
|---|---|---|---|
| <a id="b01"></a>B01 / P2 | C01, U02 | Page and store-scoped Brand Profiles using a selected EAV attribute | Validate attribute changes. Clearing extra filters preserves the base brand. Aliases, descriptions, images, small images, alt text, and CMS are store-scoped |
| <a id="b02"></a>B02 / P2 | B01 | Independent Brand List and Slider settings | Search, alphabet and empty letters, columns, counts, empty brands, logos, order/position, arrows, pagination, looping, autoplay, and touch work. Support reduced motion and keyboard access |
| <a id="b03"></a>B03 / P2 | B02 | Menu/account links, popup, PDP/PLP logos, title/description, and More from brand | Honor Used in Product Listing. Exclude the current product from related brand items. Limit and title templates work. Tooltip placeholders are safe |
| <a id="b04"></a>B04 / P2 | B01, U04 | Brand sitemap and aggregation limits | Empty-brand exclusion matches catalog visibility. Results beyond one bucket are covered or explicitly bounded. Store and customer group data stay isolated |
| <a id="a01"></a>A01 / P2 | E05, C04 | Original service contracts and ACL for REST settings and landing page CRUD | Get, list, create, update, and delete have documented DTOs, scope, search criteria, and errors. Anonymous users and insufficient tokens cannot change configuration |
| <a id="a02"></a>A02 / P2 | B02, B03 | Original GraphQL for brand list, slider, related brand products, and display settings | Pagination, sizes, letters, URLs, counts, and store context agree with HTML. Complexity limits and batch retrieval prevent N+1 queries |
| <a id="a03"></a>A03 / P2 | N05, A02 | Documented headless facet contract and supported capabilities | Schema and contract tests demonstrate supported types, counts, and URLs. Advertise only verified HTML parity. Analytics hooks preserve the response |
| <a id="a04"></a>A04 / P2 | A01–A03, B04 | API acceptance and integration examples | Independently verify REST authorization, GraphQL store isolation, empty data, incorrect IDs, and request limits. Examples use safe test values |

## 10. Phase 6 — optional capabilities

| ID / priority | Depends on | Deliverable | Acceptance criteria |
|---|---|---|---|
| <a id="x01"></a>X01 / P3 | S12, U01 | Grouped Options CRUD, store labels, code, swatch, alias, position, and mapping | Each group contains only options of one supported attribute. OR and counts use unique products. Ungrouped options remain. URL, state, and card swatches resolve the actual option IDs |
| <a id="x02"></a>X02 / P3 | N04, S12 | filter layout editor screen for Top/Sidebar and special filters | Add, remove, reorder, edit, and unsaved-change warning work. Removing a filter preserves the EAV attribute. Check ACL, scope, and atomic save |
| <a id="x03"></a>X03 / P3 | N11, A03 | Opt-in local analytics for applied filters, retention, and cron aggregation | Collection defaults to off and stays local. Minimize identifiers and verify retention, purge, and disabling. AJAX, HTML, and GraphQL avoid duplicate events |
| <a id="x04"></a>X04 / P3 | X03, X02 | Period report and explicit sort-by-usage action | The report lists supported and excluded types and labels uses directly. Preview and confirmation change only selected positions. Sorting requires a merchant action |
| <a id="x05"></a>X05 / P3 | B01, S12 | Brand Product Sorting by manual position, name, price, newness, and out-of-stock last | Stable tie-breaks and pagination keep products unique. Reindexing applies custom positions. External Improved Sorting uses a separate adapter |
| <a id="x06"></a>X06 / P3 | N06, N07, N09 | Ajax Scroll with automatic, button, mixed, and previous/next modes | Filtering or sorting resets accumulated results. Back restores matching page and scroll state. Products remain unique and standard pagination stays available |
| <a id="x07"></a>X07 / P3 | X06 | Counter, page markers, loader, information panel, back to top, and theme selectors | Colors, labels, and desktop/mobile modes work in both themes. Footer and focus stay reachable. Scroll loading has its own switch |
| <a id="x08"></a>X08 / P3 | A04 | Versioned configuration and landing page import/export | Use an original format, dry run, schema/scope/reference validation, and error report. Treat files as data. Define rollback for partial import |
| <a id="x09"></a>X09 / P3 | U05, X08 | Evaluate additional canonicals, redirects, highlighting, custom layouts, and brand widgets | Each capability unconfirmed by the source receives a specification, estimates, and a recorded include/defer decision. Support claims require implementation |
| <a id="x10"></a>X10 / P3 | N05, X05 | Event contracts for Product Finder, GTM, and external sorting | The module works independently. Compatible authorized adapters receive one update or event. Verification uses local substitutes for external services |

## 11. Ongoing quality, security, performance, and developer experience

Start these tasks in phase 0 and apply them to every acceptance scope.

| ID / priority | Depends on | Deliverable | Acceptance criteria |
|---|---|---|---|
| <a id="q01"></a>Q01 / P0 | F02, F03 | Unit and property tests for normalization, URLs, and set logic | Parameter order preserves results. OR yields a unique union. Independent expectations cover bounds and invalid input |
| <a id="q02"></a>Q02 / P0 | E03, E05 | Magento integration tests for collections, aggregations, persistence, ACL, and scope | Compare concrete SKUs and counts to fixtures. Configuration and product changes invalidate relevant caches. Setup upgrade preserves data |
| <a id="q03"></a>Q03 / P0 | E10 | Browser and accessibility matrix | Cover desktop/mobile, keyboard and focus, screen reader labels, contrast, touch, JavaScript disabled, both themes, and strict CSP. Record expected and actual behavior |
| <a id="q04"></a>Q04 / P0 | E01, E05 | Input/output, ACL, CSRF, and upload checks | Bound request size and option counts. Allowlist attributes, parameterize queries, escape HTML/JSON/URL, and require a form key for admin POST. Reject unsafe files, paths, and redirects |
| <a id="q05"></a>Q05 / P0 | F02, E03 | Performance method and local baseline | Record cold/warm cache, catalog size, option count, hardware, p50/p95, SQL/search requests, memory, and HTML/JS payload. Compare Magento and the module on the same data |
| <a id="q06"></a>Q06 / P1 | Q05, N11 | Count optimization, batching, memoization, and cache keys/tags | Avoid per-option queries. Bound search requests. Isolate store, currency, group, tax, search, and state. Invalidation updates stale counts |
| <a id="q07"></a>Q07 / P0 | F04 | Developer and merchant documentation, local workflows, and ADRs | Cover install, upgrade, disable, fixture reset, settings, extension points, theme override, troubleshooting, limitations, and version matrix. Another developer can reproduce the steps |
| <a id="q08"></a>Q08 / P1 | Q02, Q06 | Incremental and full indexing and data lifecycle | Product, EAV, stock, price rule, category, and scope changes agree after full and partial indexing. Failure preserves the previous working index |
| <a id="q09"></a>Q09 / P0 | E11 and each later phase | Independent QA report, defect fixes, and lead review | Every phase criterion has evidence and blocking defects are resolved. Inspect deliverables for third-party source, secrets, and temporary files |
| <a id="q10"></a>Q10 / P2 | U05, A04, Q08 | Release readiness package | Verify clean install and upgrade on the stated matrix. Changelog, license, dependency inventory, migration, rollback, and limitations reflect the actual release |

Set the Q05/Q06 performance budget from a local baseline before optimization. Require bounded queries and memory for long lists, no N+1 option fetching, an agreed p95 regression limit, and cold and warm cache checks. Document and approve budget changes with measurements. Aggregations should avoid loading all product models in PHP.

Check isolation of customer-group pricing and inaccessible stores, visibility and category permissions, cache keys for arbitrary parameters, resource limits for complex combinations, and safe rendering for labels, tooltips, CMS metadata, and uploads. Use Magento's trusted CMS HTML handling and admin permissions. Treat ordinary labels as text. Keep CSP, ACL, and identity checks active during verification.

## 12. User journeys

| Journey | Release check |
| --- | --- |
| A shopper refines a category | Search, expand a long list, keep selected values visible and recover from zero matches. Compare visible SKUs with counts. |
| A shopper returns to a useful combination | Apply a choice, save it, reload, reopen the view, copy a clean link and remove the saved entry. Check another store in the same browser. |
| A catalog manager edits the panels | Locate a setting, adjust a single profile, test both placements and restore inherited values. |
| A merchandiser builds a landing page | Set conditions, preview the content, and confirm the URL, heading and canonical in each store. |
| An administrator prepares a rollout | Review the [field guide](configuration-map.md), access controls, translations, cache behavior, tests and rollback steps. |

## 13. Release gates and definition of done

| Gate | Exit criteria | Blockers |
|---|---|---|
| G0 — foundation | F00–F05. Local isolation, contracts, and benchmark fixtures | Unknown database or host, production dependencies, or undefined count semantics |
| G1 — first scope | E01–E11, Q01–Q05, Q07, and Q09 within this scope | Incorrect SKUs or counts, state/URL loss, theme failure, or ACL, XSS, or CSP defect |
| G2 — core navigation | N01–N11. Race, history, Apply, and fallback checks pass | A stale response changes state, direct and AJAX results differ, or components duplicate |
| G3 — special filters | S01–S12 and Q06/Q08. Confirm price, stock, and time contexts | Incorrect SKU availability, wrong-group price, or stale index |
| G4 — SEO and content | C01–C05 and U01–U05 | Route conflicts, redirect loops, inconsistent canonical/robots, or cross-store content |
| G5 — brands and APIs | B01–B04, A01–A04, and Q10 for the claimed scope | Missing REST ACL, GraphQL N+1/unbounded queries, or unreported incomplete sitemap |
| G6 — optional coverage | X01–X10 or documented deferrals, current field guide, and final Q09/Q10 | Unsupported compatibility claim, analytics without opt-in, or missing rollback |

Pass each gate after blocking fixes, repeat verification of changed scenarios, and lead review. G1 permits a limited release with accurate scope documentation. Full roadmap completion requires all relevant gates. Later scopes preserve previously accepted behavior.

## 14. Risks and responses

| Risk | Early check or action | Condition for proceeding |
|---|---|---|
| Local Hyvä, a compatible Magento version, or a search engine is unavailable | F00/F01 verifies actual dependencies. Continue independent DTO, unit-test, and documentation work | A legitimately available local environment with evidence for the intended theme |
| OR counts become expensive across many attributes | Q05 profiles query count, batching, option limits, and caching | Agreed, measured budget and preserved count semantics |
| Configurable products match distinct, incompatible children | S10 tests a dedicated color-and-size fixture | Documented parent versus variant policy, verified behavior, and explicit limitations |
| SEO collisions or unbounded URL combinations | U01–U04 check collisions, normalization, and robots rules | Route, robots, and canonical matrix free of loops and duplicate tags |
| CSP and dynamic theme initialization conflict | N09 runs strict CSP checks before full AJAX acceptance | Working safe fallback with CSP active |
| EAV or index changes break stock, price, or upgrade behavior | S09–S12 and Q08 check incremental/full indexing and rollback | Match fixture expectations, preserve data, and reproduce recovery |
| Large brand or category buckets hide values | S04/B04 exceeds the bucket size with synthetic data | Defined limit or pagination and explicit reporting of incomplete results |
| Scope grows or unfinished features mix with accepted work | Use phase IDs, feature switches, and explicit dependencies | Accept each scope independently and advertise only accepted work |
| Shared environment is busy or a local resource is unavailable | Record the concrete blocker and continue independent tasks | The specific dependency is restored and its state checked before resuming |

Completion requires a reproducible local installation for the claimed scope, independent acceptance in Hyvä and Luma, complete configuration decisions, passed release gates, and documentation consistent with the implementation. Keep commands, URLs, and expected/actual outcomes in test materials using synthetic data and safe evidence.
