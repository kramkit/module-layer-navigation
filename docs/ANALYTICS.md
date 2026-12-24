# Local filter usage reporting

In **Stores → Configuration → KramKit → KramKit Improved Layered Navigation → Filter Usage**, enable **Collect Local Filter Usage** for the desired store view. Collection is off by default and also requires the navigation module to be enabled for that store view. After a shopper applies new select or multiselect options, the storefront sends a same-origin POST with a valid Magento form key. This also applies to friendly URLs. Previews, clearing filters, browser history, sorting, pagination, and direct visits leave the usage totals untouched. A headless storefront calls the GraphQL mutation after a successful selection change. Disabling collection stops recording new events for that store view and keeps existing totals available until they expire. [Recording applied filters](GRAPHQL.md#recording-applied-filters)

Totals include the store view, UTC date, options, base category context, and applied option set. Collection is limited to select and multiselect attribute options, with category used only as context. The reported fields omit search text, URLs, IP addresses, account data, and orders. A random receipt prevents duplicate counting. Magento records the receipt and updates totals in one transaction.

**Retention in Days** accepts 7 to 90 days and defaults to 30. The daily UTC cron job removes expired totals and short-lived receipts. Cleanup continues when collection is disabled.

## Empty filter results by attribute

When a shopper applies a new supported option and the resulting listing contains zero matching products, the report adds one count for each supported attribute in the recorded selection. Selecting two options from the same attribute contributes one count for that attribute. Other supported attributes already selected on the listing also count. Range, boolean, and category filters are outside the attribute breakdown. Each event can include up to 32 option pairs, so a larger selection may be represented only in part.

The **Store View** column counts events in the selected store view. The **Website** column combines retained counts from store views on that website. Both columns use the chosen date range and category. Use category ID `0` to include all listings, including search. Each store view's retention period applies to its contribution, including the current UTC day. Counts start with the first recorded empty result. Rows use the selected store view's current attribute labels and include attributes that remain eligible for reporting.

The empty-result total stores an attribute ID and count by website, store view, base category, and UTC day. It uses the same receipt and retention process as regular usage. Access requires `KramKit_LayerNavigation::analytics_report`. Empty-result counts are informational and filter order previews continue to use option usage.

## Daily active tabs

**Count Daily Filter Sessions** is off by default. When usage collection and this setting are both enabled, the browser adds a random token from the tab's `sessionStorage`. Each tab, store view, and UTC date uses a separate token. The token is independent of the Magento session ID. It is stored with the receipt and deleted with it after two UTC date changes. The Admin report counts distinct tokens that applied an option today in the selected category. GraphQL clients can pass the token through the optional `sessionToken` argument.

## Viewing reports and applying an order

Open **Stores → Settings → Filter Usage** and choose **Store View**, a date range within the last 90 UTC days, and **Category ID**. Use category ID `0` for totals across all listings. **Uses** counts newly applied options. **Recorded selections** shows up to 50 option combinations ranked by usage in the chosen scope and date range. **Report Options per Attribute** sets the number of options per attribute in the report. Viewing requires `KramKit_LayerNavigation::analytics_report`. Previewing and applying an order also require `KramKit_LayerNavigation::analytics_apply`.

1. Select at least two attributes to reorder in the desired panel or at least two options for the desired attribute.
2. Click **Preview Filter Order** and review the positions. Usage count controls the order, with ties resolved by stable IDs.
3. Click **Apply Filter Order** within 15 minutes. Generate a fresh preview after a profile change or option deletion.

Applying a preview saves the order to the selected store view's profiles. Selected filters and options are rearranged within their existing positions. Other positions and priority rules are preserved. Explicit positions also take precedence over automatic ordering.

## Daily filter order

To try automatic ordering, enable **Collect Local Filter Usage** and **Order Filters by Successful Use** for one store view. Both switches default to off. Leave **Minimum Successful Uses per Filter** at 20 to start. The allowed range is 5 to 10000. No session token, shopper profile or extra browser request is required.

The daily job counts confirmed selections from up to 14 complete UTC days. With shorter retention it uses the retained days before today. An attribute counts once per confirmed selection even when several of its values were active. A successful use means that Magento returned products for the selected filters. It says nothing about checkout or sales.

With ordering enabled, a nonempty AJAX listing carries a signed receipt tied to its store view, category and applied values. The receipt is valid for five minutes and can count only once. The existing usage POST submits it when the selection is committed. A forged, expired or missing receipt, a reported empty result, a page reload or an ordinary GraphQL submission cannot advance a ranking. Earlier report totals are not backfilled. A high count measures confirmed requests, not unique shoppers. Apply normal traffic controls to keep automated requests out of the study.

Each store view and category has its own order. Search uses a separate category-zero bucket. At least two eligible filters must qualify. Only their existing slots are exchanged, highest count first. Ties keep their previous relative order. Filter profiles, panel visibility, explicit positions, price controls and the order of options remain unchanged. A manual preview can still be applied independently.

The storefront reads a saved order without querying the usage history. It falls back to the configured order when no usable snapshot exists, a snapshot predates yesterday UTC, or its threshold or window no longer matches. At more than 10000 distinct category and verified selection combinations in the window, the job uses the configured order for the entire store view. It never ranks a partial sample.

Check the same category on two store views after the scheduled job. Changing the ranking invalidates listing caches for that store view. Higher counts with identical priorities leave those caches intact. If Magento reports a failed purge, the next run retries it. Monitor individual cache nodes independently because a partial transport failure may be reported as success. To roll back, turn off **Order Filters by Successful Use** and refresh the affected page caches. The next daily run clears saved rankings without deleting the retained report history.

## Evaluate a change

Track how often filter use ends in an empty listing and how often exposed sessions include an add to cart. Compare the same stores and traffic sources over a full sales cycle. Use the [offline field study](../Test/Integration/FieldStudy/README.md) with a consented, aggregate session export. Its input requires exposure counts from the merchant's measurement system. The module does not collect cart or purchase activity for ranking.
