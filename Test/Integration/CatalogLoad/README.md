# Local 100,000-product catalog checks

Run these checks against a disposable Magento copy with synthetic products only. Give it a private socket-only MySQL instance, a loopback OpenSearch endpoint and dedicated indexes and cache. Use Magento Open Source 2.4.9 with PHP 8.4 for the deep-pagination check. Keep the fixture ports free for this copy and resolve `local.magento2` exclusively to loopback addresses. The HTTP clients pin the connection to loopback and reject redirects.

## Prepare the fixture

Start from an unscaled copy of the two-website Trail integration fixture. Keep the original entity IDs. The source fixture installers have their own database and origin guards. Use them on their intended local fixture if a clean snapshot is unavailable, then copy that fixture into the disposable environment. [Trail fixture installer](../seed.php) · [Configurable fixture installer](../variants.php)

| Fixture | Required state |
| --- | --- |
| Hyvä | Website `base` ID 1, store `default` ID 1, base URL `http://local.magento2:8194/` |
| Luma | Website `luma` ID 2, store `luma` ID 2, base URL `http://local.magento2:8195/` |
| Trail category | Shared catalog root, active anchor category `3` at `/kramkit-trail.html`, with exactly 12 original Trail products assigned |
| Source products | The 12 `kk-fixture-trail-*` simple products use attribute set `4`. The only other allowed SKUs have the `kkvariantmatrix-` prefix. Every source product ID is below 1000. |
| Attribute IDs | `name` 73, `price` 77, `status` 97, `visibility` 99, `url_key` 121, `tax_class_id` 136, `kk_tone` 137, `kk_fit` 138 and `kk_use` 139 |
| Option IDs | Tone IDs 4 through 13 are Amber, Blue, Coral, Denim, Emerald, Fuchsia, Gold, Ivory, Jade and Khaki in that order. Fit IDs 14 and 15 are Narrow and Wide. Use IDs 16 through 18 are Running, Hiking and Camping. |
| Grouped boundary fixture | Category `4` is the active Variant Matrix anchor at `/kkvariantmatrix.html` under the same root. It contains two visible configurable parents that each match Amber or Blue. Preserve their original hidden variants and stock. |

Use the `en_US` locale on both storefronts and preserve the original Trail names, special prices, stock and product assignments. Serve each website with its own theme and store context. Use the same currency on both websites and preserve the fixture prices by keeping their tax class and tax rules. Enable KramKit Layer Navigation and **Filter shortcuts** so the listing emits its result marker. Set the Trail attributes to **Filterable (with results)** and show product counts. Use Any selection for `kk_tone`, `kk_fit` and `kk_use`. Keep the filters in the sidebar. Disable option groups and friendly filter paths for the baseline manifest.

Run the following examples from this directory. Replace the paths with the disposable copy and its MySQL socket. Set the Magento database name to `nav100` without a table prefix. Every Magento database connection must use the absolute socket path as its host and omit any port. The seed connects through the socket with the disposable MySQL root account and a blank password. It checks the database name, socket, disabled TCP port and source fixture before writing. It adds 99,988 simple products directly in batches and verifies that category 3 contains 100,000 products. Use a fresh copy for each seed attempt.

```sh
MAGENTO_ROOT=/absolute/path/to/disposable/magento
MYSQL_SOCKET=/absolute/path/to/disposable/mysql.sock
python3 -B seed.py --disposable-socket "$MYSQL_SOCKET"
(cd "$MAGENTO_ROOT" && php bin/magento indexer:reindex && php bin/magento cache:clean)
```

## Check analytics and run the load tiers

`usage.php --offline` checks the database guards without bootstrapping Magento. The socket form checks analytics collection for empty results, the website and store scopes, receipt deduplication and retention. It rolls back its fixture writes and compares analytics totals with the initial state.

```sh
php usage.php --offline
php usage.php "$MAGENTO_ROOT" --disposable-socket "$MYSQL_SOCKET"
```

Use the supplied manifest for the seeded catalog. The short run cycles through every applicable case in both formats. The timed run issues requests for 30 minutes per tier, with at least 10 seconds between starts for each guest and staggered starts across guests. A request can finish after the tier stops issuing new work. The single-guest tier alternates sites with separate cookie jars. The 4- and 16-guest tiers split guests evenly across the sites.

```sh
python3 -B run.py manifest.json --guests 1
python3 -B run.py manifest.json --guests 1 --guests 4 --guests 16 --seconds 1800 --interval 10
```

Omit `--guests` to run all three tiers. Use `--requests` to cap requests per guest, with or without a time limit. A run succeeds when every guest issues requests, every applicable website, case and format is covered, no requests fail and the two websites report distinct, stable store contexts. The report lists successful request medians and p95 in milliseconds, error counts and missing cases for each website and format. The supplied cases cover unfiltered, single-filter, combined, empty and recovered listings. They verify selected products, final prices and facet counts where the manifest specifies them.

## Check compact listing responses

Run this check on both websites with PHP 8.4 and the DOM extension. It requests each manifest case as an ordinary page, as a compact Ajax listing, and again as an ordinary page. The compact response must exclude theme assets, carry a `no-store` cache policy, and preserve the ordinary page's listing context, total, selections, facet counts, links and ordered products. Both ordinary pages must still render the expected theme and listing. The check requires a smaller uncompressed compact body and reports both uncompressed and gzip level 6 sizes for all three responses.

```sh
python3 -B compact.py
```

## Check deep pagination and price buckets

Allow a page size of 6 in the storefront listing settings. On both stores enable **Show Price Range Controls** and **Allow Additional Price Ranges**, set **Price Slider Step** to `0.5` and leave Magento's price interval calculation at its default. Keep a price display mode with preset links, such as **Drag Handles and Enter Bounds**. Preserve name sorting and product counts. This check compares category totals, product names in order at pages 1,667 and 16,667, and the same two price buckets at those pages and page 1. Both HTML and the document in the JSON listing must expose 90,006 products in `0-100` and 9,994 in `100-200`.

```sh
python3 -B boundaries.py
```

## Check grouped counts across categories

Run this scenario after the baseline checks so the group does not replace the individual Amber and Blue rows expected by the load manifest. In both stores enable **Publish the Full Catalog** with `all-products` as its URL key and **No suffix**. Enable **Category Tree**, start the tree at the catalog root, and choose **Filter by any selected category**. Leave categories 3 and 4 available. In **Grouped Filter Options** enable groups and create one enabled group for `kk_tone` with Amber and Blue, option IDs 4 and 5. Keep group counts visible and use the native query URLs. Clean the disposable Magento configuration, block and page caches after applying the settings.

```sh
(cd "$MAGENTO_ROOT" && php bin/magento cache:clean config block_html full_page)
python3 -B boundaries.py --groups
```

The grouped check uses HTML on `/all-products`. Under category 3 the listing starts at 100,000 and the group narrows it to 20,002. Under category 4 the listing and group both contain two products. In each category the group count must agree before and after the group is selected.

Restore the baseline configuration before repeating the timed tiers or discard the disposable copy when finished.

## One million visible products

Start with the exact two-site 100,000-product fixture above, its full indexes and six products per page. Complete the other checks first. Stop writers and verify the site bindings, MySQL socket and OpenSearch namespace. Use a disposable instance with room for index replicas, temporary files and both OpenSearch stores. Plan mode only measures MySQL space and validates the fixture.

```sh
python3 -B million.py seed --plan --disposable-socket "$MYSQL_SOCKET"
python3 -B million.py seed --disposable-socket "$MYSQL_SOCKET"
php "$MAGENTO_ROOT/bin/magento" indexer:reindex
php "$MAGENTO_ROOT/bin/magento" cache:clean
python3 -B million.py validate --disposable-socket "$MYSQL_SOCKET"
```

Keep the default single-process reindex for a socket-only installation. Before enabling multiple workers, verify that each worker can reopen the same local socket. Some adapters remove a socket path from the host setting on first connection.

The growth step inserts 900,000 physical products in transactions of 2,500. It rejects a different seed, database, socket, website or attribute map. If interrupted, discard the copy. A space estimate based on table statistics cannot guarantee that an index build will fit. Keep monitoring disk space and the search cluster throughout the run.

Validation reads the category, websites and product attributes in bounded batches. It computes expected totals independently of search and checks the first six cards in ascending name order, including SKU and final price. Use the fixed simple-product fixture with no further discounts or currency changes. Each scenario runs in HTML and JSON on both websites. On PHP 8.4 or newer with the DOM extension, add `--compact` to the validate command to compare the same listings before, during and after a compact update.

| Scenario | Matching products |
| --- | ---: |
| Trail | 1,000,000 |
| Amber | 100,001 |
| Wide | 449,997 |
| Amber or Blue, with Wide | 100,000 |
| Coral, with Wide | 0 |
| Amber or Coral, with Wide | 50,000 |

On Magento 2.4.8 or newer with native OpenSearch point-in-time pagination, run `python3 -B boundaries.py --million` with the price controls above. This checks ordered names at the first deep page and page 166,667, plus price buckets of 900,006 and 99,994.

Run the following short concurrency checks with the default navigation settings and the original fixture option IDs. Each tier must cover all 24 combinations, preserve website isolation and return zero errors. The request limit applies per guest. Keep the same cache state between tiers to reproduce the mixed-cache checks.

```sh
python3 -B run.py manifest-million.json --guests 1 --requests 24
python3 -B run.py manifest-million.json --guests 4 --requests 12
python3 -B run.py manifest-million.json --guests 16 --requests 6
```

Use the same loopback-only network restrictions and cleanup procedure as for the smaller fixture. Never point the fixture tools at a merchant database.
