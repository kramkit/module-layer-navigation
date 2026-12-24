# Configuring KramKit Improved Layered Navigation

## Find a control or edit a filter

1. Choose the website or store view. In **Navigation settings**, type part of a field label or its code. Select a result or press Enter. Escape clears the query. Search for **Menu picker** to find all eight settings for the brand menu.
2. Open **Filter Layout Editor**. **Arrange storefront filters** puts unused filters and both storefront panels side by side. Each panel shows its own count. **Edit** changes a profile. **Panel actions** opens its placement and ordering actions. Use the buttons as a keyboard alternative to dragging.
3. Save Config and check the target store. Setting visibility and inheritance still follow Magento. Native attribute eligibility has its own save action.
4. In **Filter Updates**, switch **Filter shortcuts** off to hide save, copy and undo for that scope. Previously saved views stay in the shopper’s browser. Use **Remove from saved** for the current selection, or open **Saved views** to remove another entry. Neither action changes the visible products.

Open **Stores → Configuration → KramKit → KramKit Improved Layered Navigation** and choose the save scope. Default Config applies to websites and store views that inherit it. Each website can override the settings independently. Use Magento's design configuration to select storefront themes.

## Help a shopper refine a search

Keyboard users can open a filter and type in its search field. The status area announces the matching option count, a spelling suggestion or an empty list. Escape clears a search. After a selection update, focus returns to the corresponding control when it is still available. Saving, renaming or removing a view gives feedback without leaving the listing.

To investigate frequent empty combinations, open the [local usage report](ANALYTICS.md#empty-filter-results-by-attribute). Pick a date range and category, then compare the affected store views. Check product assignments, inventory and the matching rule for the attributes that appear most often. An attribute can appear alongside another constraint that actually excluded the products.

- **Misspelled options.** Type part of a name in a searchable list. Direct matches take priority. For a query of 4–32 letters, one missing, extra or changed letter or one adjacent swap can produce labeled suggestions. Searching never selects a value. Clear the query to return to the previous expansion and selected-only settings.
- **Empty results.** Enable **Filter Updates → Filter shortcuts**. In a multiple-selection filter that matches any value, the shopper can include another option while keeping the original selection. The page offers one link per eligible filter, up to three. With product counts visible it prefers the highest available count. Otherwise it respects the displayed option order. Single-choice filters and filters requiring every value are excluded.
- **Named selections.** Save a selection, open **Saved views** and click **Edit name**. Enter a name of up to 180 characters. Save with Enter or cancel with Escape. The name belongs to the current store and listing on that browser. It is not sent in a shared URL. Clearing browser data removes these names and their links.

## Initial setup

1. Install the module and reindex. Enable the required category and search filtering in the Magento attribute properties. Confirm that the category is an **Anchor**. For price filters in search, check **Use in Search Results Layered Navigation**. [Installation instructions](../README.md)
2. Enable the module. In a filter profile, choose **Match any choice** for alternative values such as two colors. Use **Match every choice** when the product must have every selected value of a multiselect attribute. Use **Match any choice** or **Allow one selection** for a regular select attribute with one value per product.
3. In **Filter Layout Editor → Arrange storefront filters**, find a filter by name or code and add it to **Beside the Product List**, **Across the Product List Header**, or both. Drag rows or use **Move up** and **Move down** to set a different order per panel. In **Edit**, configure visibility, appearance, counts, priority options, and initial expansion. For unavailable attributes, open **Magento filter eligibility** and click **Save global eligibility**. EAV settings apply globally. Click **Save Config** to save profiles at the selected scope. The editor warns before leaving with unsaved changes. Use **Advanced JSON** for imports and precise edits.
4. Check the changes on an already cached category URL, in search, and on a listing without results. Clear external caches when necessary. Disable the module under **General** to restore native navigation.

## Local catalog examples

Replace category IDs, option IDs, and attribute codes for a different catalog. Profiles, content, and groups are inherited as whole objects. Export current settings before changing an individual scope.

**Attribute profiles.** Display options as labels, images, images with labels, text swatches, or inherited presentation. Profiles also define included and excluded categories, list height, search threshold, initial limit, and dependencies. Each dependency group requires at least one matching condition. An empty option list matches any selected value for the attribute. This example shows the fit filter after Amber or Blue and requires every selected activity.

```json
{
  "kk_tone": {"mode":"any", "limit":6, "featured":[4,5], "search_threshold":8},
  "kk_fit": {"dependencies":[{"kk_tone":[4,5]}]},
  "kk_use": {"mode":"all", "help_text":"Choose the activities you need."}
}
```

**Presentation.** Under **Panel Behavior**, choose one or both locations. In **Filter Updates**, try **Update immediately** on desktop and **Preview and apply** on mobile. The preview reports the matching product count. **Update products** commits the selection. **Discard changes** restores the previous filters. AJAX updates product cards, panels, category tree, counts, visible content, and metadata within the same listing, including configurations with groups, friendly URLs, and landing rules. A changed listing context or incompatible HTML or scripts falls back to native navigation. Configure optional next-page loading separately. [Loading More Products](scroll-integration.md)

**Price and numeric ranges.** Enable price controls under **Price and Numeric Ranges**. **Price Slider Step** sets the slider increment in the display currency. **Price Interval Calculation** and **Price Interval Step** control the range links through Magento Catalog configuration. A slider increment of 5 can coexist with a manual interval of 50. Under **Price Range Display Mode**, choose drag handles with numeric fields, preset ranges, fields alone or handles alone. Configure **Track and Handle Design**, color, limits, unit, unit position, and suppression of zero fractional digits independently. In **Decimal Attribute Range Settings**, choose an indexed numeric attribute and set its step, limits, unit, and appearance. Price ranges include the lower bound and exclude the upper bound. Equal bounds match an exact value. Up to eight ranges can be combined with OR, using a vertical bar in the URL. Decimal attribute ranges include both endpoints.

```json
{"kk_length":{"min":10.5,"max":21.5,"step":0.5,"unit":"cm"}}
```

**Categories and product conditions.** For the category tree, choose the branch, depth, exclusions, and either category links or multiple selection. `kk_categories=3,4` combines categories inside the current listing. Assign an unused path such as `all-products` for the all products page. Enable the desired stock, new, sale, and rating filters. Magento inventory configuration determines visibility of out-of-stock products. Product card swatch selection has a separate switch.

**Option groups.** Enable **Grouped Filter Options** and click **Add group**. Choose an attribute and 2 to 32 options. Enter a code, label, optional store view labels, alias, position, swatch, and the **Enabled** and **Featured** flags. Click **Apply group**, then **Save Config**. The list supports editing and bulk deletion. In Any and All modes, a group matches any of its members. The example replaces two options with one row. Native URLs contain the real option IDs, and counts use unique products.

```json
{"sports":{"attribute":"kk_use","members":[16,17],"label":"Sports","alias":"sports","position":1}}
```

**Option content, landings, and URLs.** Apply each example in its corresponding configuration field. The option defines an alias and text for its selection. Strict landing rules match the exact applied conditions on the category page. The `sitemap` flag allows discovery when the robots and canonical policies also permit it.

```json
{"amber":{"attribute":"kk_tone","option":4,"alias":"amber","title":"Amber","featured":true}}
```

```json
{"trail-amber":{"category":3,"conditions":{"kk_tone":[4]},"strict":true,"title":"Amber collection","canonical":"current","robots":"INDEX,FOLLOW","sitemap":true}}
```

```json
{"key":"f","suffix":".html","join":"+","attributes":{"kk_tone":"tone"},"exclude":[]}
```

After enabling friendly URLs, test `/kramkit-trail.html/f/tone~amber.html` and redirects from the old URL. Record existing URLs before changing aliases. [Exact legacy mappings](URL.md#redirecting-legacy-paths)

**Page suffixes.** Use **Brand URL Suffix** or **All Products URL Suffix** to select `.html`, `.htm`, or **No suffix**. With the default prefixes, `.html` gives `/brands.html`, `/brands/amber-4.html`, and `/all-products.html`. Use a single segment without a dot for the brand prefix and all products page key. The friendly filter path suffix is configured independently. Check for CMS and Magento URL Rewrite collisions before changing the addresses and map prior URLs to the new routes.

## Brands

In the chosen store view, open **Brand Directory and Product Pages**, enable the module and **Enable Brands**, choose a filterable select product attribute, and open `/brands`. The directory uses the store's visible product index. Set **Used in Product Listing** on the attribute to show logos or tooltips on product cards. Reindex after product changes. The local fixture uses `kk_tone`.

Open **Content → Brand Profiles** and choose a store view. Find the brand by name or option ID and click **Edit**. The form has a name, URL alias, full and short descriptions, SEO metadata, and two CMS blocks. Upload images to Magento media and enter paths such as `wysiwyg/brands/amber.webp`. PNG, JPEG, GIF, WebP, and AVIF are supported. Enter alt text separately for the main and small images.

**URLs and sorting.** An alias of `amber` for option ID `4` gives `/brands/amber-4`. Use separate directory and slider positions. Select records and choose **Include Selected in Logo Carousel** or **Exclude Selected from Logo Carousel**. Directory visibility is independent. Under **Default Brand Product Sort Order**, **Position** uses native Magento order. In OpenSearch, **Manual Order** promotes up to 250 products in the entered ID order, followed by the remaining products in native order. **In Stock First** requires `Magento_InventoryElasticsearch`.

**Empty brands and sitemap.** Enable **Keep Visible When Empty** on the brand record and **Show Explicitly Listed Empty Brands** for the store. The menu dialog has a separate empty-brand policy. **Include Brand Pages in the Sitemap** adds brand URLs. To include individually allowed empty brands, turn off **Limit Sitemap to Brands With Products**.

**Menu and widgets.** Enable **Show Directory in Main Menu** and optionally change **Brand Link Label** and position. For the popup, configure logos, sizes, counts, the **First letter** selector and unavailable initials. Shoppers can narrow the list by name and initial at the same time. Escape closes the dialog and restores focus to its link. The link opens the directory with JavaScript disabled. In **Content → Widgets**, use **Searchable Brand Index** to set columns, search, alphabet, logo sizes, and product counts. **Brand Logo Carousel** controls order, visible tiles, width, heading, colors, logos, labels, arrows, page indicators, dragging, and autoplay. Use interval `0` to disable autoplay.

**Products and tooltips.** Enable the name, logo, and short description on product pages independently. Set catalog-card logo sizes in pixels or percentages. Enable tooltips for the desired placements. Templates support `{title}`, `{description}`, `{short_description}`, `{image}`, and `{small_image}`. **Recommend Products From This Brand** requires **Used in Product Listing**. The default result limit is seven products. Titles accept `{brand_name}`.

## Analytics and integration

Local usage collection is off by default. Choose a retention period and data collection policy before enabling it. The report shows option usage, categories, and selection sets. Attribute and option order changes after preview and confirmation. [Filter usage report](ANALYTICS.md)

Use the interfaces below for integrations. A standard installation starts without fixture products. [REST and import](API.md) · [GraphQL](GRAPHQL.md) · [Listing data](LISTING.md)

## Additional settings

- Set different positions, labels, and help text for special filters in the two panels. In **Category Navigation**, move category links above the top filters. **Manage Categories** requires the corresponding Admin permission. [Special filters](SPECIAL.md)
- In **Option Content** and **Category Landing Rules**, open the form and select an attribute and option or the target categories and conditions. Upload images, choose CMS blocks, preview, or bulk-delete records. SEO, composition, and URL rules have separate editors. Click **Save Config** after **Apply record** or **Apply settings**. Unlock inherited fields at the target scope before editing. [Option content and metadata](CONTENT.md)
- In **Brand Directory and Product Pages**, **Brand URL Prefix** sets the start of the route. **Directory Introduction CMS Page** accepts an active CMS page identifier for the current store view and displays its content above the directory. Prepare redirects before changing published routes.
- Under **Filter Updates**, **Scroll After Updating Products** can retain the current position or scroll to the start of the content or product list.

## Stock and reservations

Availability uses Magento's stock status by default. Enable **Require Positive Salable Quantity** under **Product Conditions** to require a positive MSI salable quantity on simple products with stock management. A product available only on backorder with zero salable quantity appears out of stock in this mode. Composite products use Magento's native status.

Run `bin/magento indexer:reindex catalogsearch_fulltext` after changing the mode. The scheduled job checks the next 1,000 reservations each minute and updates the affected SKUs. A long queue can delay updates. The setting adds MSI queries while indexing simple products, so measure on the intended catalog.

An attribute profile supports a maximum list height such as `{"kk_tone":{"list_height":230}}`. Use an integer of 80 to 1,200 px. With JavaScript disabled, the standard scrollable height is 16 rem. **Brands per Search Request** sets the brand search batch size to 1 through 500. A smaller batch increases the number of requests while keeping the full directory.
