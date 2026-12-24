# KramKit Improved Layered Navigation delivery plan

The release provides a free Magento extension for Hyvä and Luma. All phases are in scope, with priority determining the order of work. Each storefront requirement needs a working implementation verified in both themes. A task with an unverified external dependency remains open. [78 roadmap tasks](ROADMAP.md) · [Configuration guide](configuration-map.md)

## Work order and responsibilities

| Priority | Owner | Tasks | Independent acceptance |
| --- | --- | --- | --- |
| 1 | Integration | F00–F01, F03–F04, Q02 | Clean Magento install, isolation between sites, and cache invalidation after saving settings |
| 1 | Test data | F02, F05, Q01 | Reproducible simple and composite fixture sets with expected SKUs, totals, and URLs |
| 1 | Search core | E01–E04 | Validated conditions, equivalent products and counts, and reopening category and search links |
| 1 | Catalog configuration | E05, N02–N03 | Independent attribute profiles, visibility, dependencies, ordering, and inheritance |
| 1 | Interface | E06–E10 | Links and applied conditions, swatches, long lists, and accessibility in both themes |
| 1 | Independent testing | E11, Q03–Q05 | Browser scenarios, role permissions, CSP, and measurements on a representative catalog |
| 2 | Search core | N01, S06, S10 | ALL semantics, boolean attributes, MSI availability, and matching all selected values on one available variant |
| 2 | Interface | N04, N06–N08 | Filter placement, AJAX, history, and deferred apply on mobile and desktop |
| 2 | Integration | N05, N09–N11 | Response contract, all products page, CSP, native navigation with JavaScript disabled, and navigation regression checks |
| 3 | Prices and categories | S01–S05 | Price steps and ranges, slider, currency and taxes, category tree and images |
| 3 | Catalog and indexing | S07–S09, S11–S12, Q06, Q08 | Ratings, new products, discounts, variant selection, full and partial index refresh, and response-time budget |
| 4 | Content | C01–C05 | Option metadata, landing pages, store-scoped content, and sitemap |
| 4 | Search indexing | U01–U05 | URLs, redirects, canonical and robots handling, collisions, and transitions between store views |
| 5 | Brands | B01–B04, X05 | Directory, pages, logos, menus, widgets, sorting, and sitemap |
| 5 | Integrations | A01–A04, X08 | REST, ACL, GraphQL, versioned import and export, schemas, and client requests |
| 6 | Administration | X01–X04 | Option groups, filter layout editor, opt-in analytics, retention, and reporting |
| 6 | Interface and integrations | X06–X07, X09–X10 | Loading the next and previous pages, optional widgets, and integration events |
| 7 | Release and independent review | Q07, Q09–Q10 | Guides, fresh package, clean installation, upgrade, rollback, and final record |

## Verification sequence

Prepare tasks in separate files in parallel where possible. Dependencies between roadmap IDs determine integration order. Use one integration owner for shared XML, environments, indexes, and configuration. Rerun both sets of checks when a change affects a related task.

1. The implementer reproduces the scenario, adds a regression check, applies the code changes, and records the changed files.
2. Review catalog queries, store isolation, URLs, translations, server validation, caching, and behavior with the extension disabled.
3. Install the reviewed code on the local environment, compile DI, index data, and verify both websites. For caching changes, repeat a request to an already warm URL without clearing the cache during the scenario.
4. An independent tester verifies the expected result. Include Hyvä and Luma, wide and narrow viewports, keyboard use, back and forward, direct links, and recovery after error.
5. Return failed scenarios to their owner with versions, preconditions, command or URL, and the expected and actual results.

## Release criteria

Link every setting to an implementation and test. Verify all G0–G6 criteria and repeat the checks against the distributable archive, including static assets and a standard installation without fixture data. Release requires resolving open functional or isolation defects and confirming the required compatibility. [Verification record](VERIFICATION.md)
