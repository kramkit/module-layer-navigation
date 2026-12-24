# Listing data for storefront clients

## Request

Add `kk_format=json` to a category or search GET request. The request uses Magento's standard store, language, currency, and customer group context. The customer group follows the authenticated or guest context for the request. The local fixture provides the same selection in both themes. Hyvä fixture `http://local.magento2:8184/kramkit-trail.html?kk_tone=4&kk_format=json` · Luma fixture `http://local.magento2:8185/kramkit-trail.html?kk_tone=4&kk_format=json`

## Compact storefront updates

The bundled storefront navigation appends `kk_format=listing` to its background GET request and sends `X-Requested-With: XMLHttpRequest`. The shopper's URL, history, share links and saved views keep the normal filter URL. The separate `kk_format=json` API retains its version 1 document. Product Scroll continues to use its configured full-page selectors.

Magento first renders the active theme. On PHP 8.4 or later with the native HTML5 DOM parser, the module keeps the fragments needed by the storefront and removes unrelated page markup. These fragments include the product list, toolbar, filters, selected values, counts, category content, metadata and switcher destinations. Existing validation and widget initialization still apply. The optimization reduces response bytes. It does not skip Magento layout rendering or search queries.

A successful listing response uses `text/html` and `Cache-Control: no-store`. Inspect the response header `X-KramKit-Listing` in the browser's Network panel. A value of `compact` indicates that the shortened response was used. A value of `full` indicates a normal document, for example on PHP 8.2 or 8.3, a direct visit without the AJAX header, an unrecognized listing or a document that would not shrink. Navigation can consume either representation. A shopper can still follow the ordinary URL when a fragment cannot be applied safely.

Preserve the query string and the AJAX header at the proxy. Exclude both `kk_format=listing` and `kk_format=json` from edge caching. Check an ordinary page, its compact response and the ordinary page again after changing cache rules. The two ordinary responses must retain the complete storefront. The [local catalog test](../Test/Integration/CatalogLoad/README.md) compares their listing data and reports raw and compressed sizes.

### Confirm a preview

In Apply mode the listing and browser address stay unchanged while the filter panel previews the match count. Confirming the same selection within eight seconds uses the prepared products from that response. This saves one background request on both themes. The preview is kept in memory for one confirmation only. It never enters browser storage.

A new selection, discard, tab visibility change, form submission, customer data refresh, storage event or navigation clears the preview. After expiry, after a full response or for documents over 524288 JavaScript string units, confirmation fetches a fresh listing. Existing browser history, focus, page metadata and analytics update only on confirmation.

## Request isolation and caching

For a JSON listing the renderer can reuse the options it just built for the same filter. It checks the layer, store, route, URL, request parameters, category and applied selection before reuse. A nested render has its own scope. The captured data is released when rendering finishes, including when it fails.

Keep `kk_format` in the cache key and bypass edge caching for `kk_format=json`. With Magento full-page caching enabled, request a category in HTML, request its JSON representation twice and open the HTML URL again. Both JSON requests should return `application/json` with `Cache-Control` containing `no-store`. The HTML response must still render the theme. Repeat the check after changing the store view.

Magento can walk a large ordered result set with an OpenSearch point in time. For category and search requests with a dynamic aggregation, the module delays the matching close until the adapter has built the price ranges. The same client closes the snapshot even if an aggregation fails. The engine's timeout still applies.

## Version 1 format

| Field | Content |
| --- | --- |
| `version` | Integer `1` |
| `url` | Relative URL for the full page without the format parameter. Use the page's canonical metadata for SEO. |
| `total` | Total matching visible products before pagination |
| `active` | Applied conditions with `code`, `value`, `label`, and `remove` fields. The value depends on the filter type. |
| `facets` | Visible select, multiselect, and boolean EAV profiles. `showCounts` indicates whether to display counts. |
| `facets[].items` | Value, label, count, selection and priority flags, link data, and optional swatch information. An empty URL means the action is unavailable. |
| `document` | Full HTML for the active theme, including filter panels, products, price, category tree, sorting, and content |

Clients can reuse the option and removal links. Verify link origins and render labels as text. The HTML is specific to the source theme. Keep it out of an external application's executable DOM. The typed `facets` array covers EAV attributes. Category, price, rating, and other special filters remain in the HTML. Use the Magento GraphQL catalog and the extension schema for products and brands. [GraphQL reference](GRAPHQL.md)

## Errors and caching

Treat HTTP 200 with `application/json`, version 1, and the expected fields as the supported response. A disabled module, unknown format, redirect, unavailable category, or Magento error can return HTML or a standard HTTP status. Fall back to the native link without `kk_format`. Keep URLs within the current store view and configure proxies to pass the query parameters through to Magento. The JSON response uses `no-store`.

Previewing draft selections keeps the current product list until the shopper applies the selection. [Storefront listing events](scroll-integration.md)
