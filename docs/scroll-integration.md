# Loading More Products and listing events

In **Stores → Configuration → KramKit → KramKit Improved Layered Navigation → Loading More Products**, select a desktop and a mobile loading mode. The settings are independent of **Filter Updates** and inherit through the normal Magento configuration scopes. Both default to **Use Standard Pagination**.

**Load on Request** loads the next batch on request. **Load While Scrolling** watches the next control as it approaches the viewport. The two mixed modes switch after the configured number of automatic batches or button requests. Previous always uses the button. **Automatic Batch Limit** accepts 1 to 50 automatic loads. Leave it blank to use the larger of four or **Pages Before Switching Modes**. Automatic loading pauses on connections requesting reduced data usage. Both themes keep the Magento pager. **Maximum Loaded Pages** accepts 2 to 50 accumulated pages and defaults to 12. Once the limit is reached, the controls open the adjacent page normally.

Use the separate desktop and mobile information panel settings for counters and page markers. Configure the marker style, button labels, background, text and border colors, and optional loading image. Use six-digit hexadecimal colors and a GIF, PNG or WebP path relative to Magento media. For a custom layout, set **Product List Selector** to the one product list and **Footer Selector** to the element that stops automatic loading.

On standard Magento Luma category pages, the module reserves space for the default logo, menu and greeting while Magento initializes the filter accordion. A direct visit to a later page also reserves space for the previous button and page label when enabled. Page labels have their own row between product batches. If the accordion fails to start, the filter links become visible after six seconds. The category stylesheet does not load on child themes or Hyvä. When updating a compiled store, rebuild dependency injection and static assets, then refresh layout, block and full-page caches.

The browser history entry retains the range and viewport position. Returning to the listing can request the same range again when the previous document is unavailable. Applying filters, sorting, changing the product view, or using standard page links starts a fresh range. Counts reflect distinct mounted product cards and the server listing total. Unexpected markup, a cross-listing response, or a failed request leaves the native page link available. Filter updates within the same listing synchronize the active filter panels, category tree, page content and metadata with the products. Unsupported scripts and changes of listing context fall back to normal navigation.

## Integrating code

Listen on `document` after module initialization.

| Event | Timing | Detail |
| --- | --- | --- |
| `kramkit:listing-before` | Before an AJAX listing request or standard-navigation fallback | `operation`, `path` |
| `kramkit:listing-updated` | After the requested filters and products replace the applied listing | `operation`, `path`, `total`, `scroll` |
| `kramkit:listing-settled` | When the latest AJAX request finishes | `operation`, `path` |
| `kramkit:scroll-before` | Before fetching an additional page | `direction`, `page`, `path` |
| `kramkit:scroll-updated` | After a page is mounted | `direction`, `page`, `firstPage`, `lastPage`, `loaded`, `total`, `path` |

Published events are local to the storefront document. Paths exclude the query string. `operation` can identify a draft, apply, history, or integration request. Draft responses do not publish an applied-listing update. A consumer can use the updated events to initialize behavior scoped to newly mounted cards. Treat `scroll` as the current configuration marker snapshot.

A configurator or independent sorter can dispatch cancelable `kramkit:navigate` with `detail.url` pointing to the current listing route on the same origin. A handled event cancels the default action. If the event is unhandled, the adapter can open its validated link normally. The module does not load tag managers, submit events to external services, or register Finders automatically.

The Hyvä and Luma adapter stops automatic loading when the footer is reached, receives focus or is pressed. Manual pagination stays available. It recognizes the Magento page footer, a contentinfo landmark or a top-level footer element.
