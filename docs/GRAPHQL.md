# GraphQL for brands and filter usage

Use the standard Magento `/graphql` endpoint and pass the store view code in the `Store` header. Requests use that store view’s configuration, **Brand Profiles** records, and the visible product index. `items.id` is the numeric attribute option ID.

```graphql
query BrandDirectory {
  kramkitBrandSettings {
    store_code
    enabled
    attribute_code
    attribute_label
    directory_url
    show_related
    more_limit
    menu_label
    menu_position
    popup_enabled
    popup_logos
    popup_counts
    popup_alphabet
    popup_empty_letters
    popup_show_empty
    popup_image_width
    popup_image_height
    tooltip_directory
    tooltip_product
    tooltip_listing
    tooltip_template
    related_title_template
  }
  kramkitBrands(
    pageSize: 10
    search: "amber"
    letter: "A"
    showEmpty: false
    display: {columns: 3, image_width: 100, image_height: 75, counts: true}
  ) {
    total_count
    available_letters
    page_info { current_page page_size total_pages }
    display { columns image_width image_height logos counts search alphabet empty_letters }
    items {
      id label count letter slug url image small_image alt small_alt
      description short_description meta_title meta_description meta_keywords
      position slider_position show_directory show_slider
    }
  }
  kramkitBrandSlider(limit: 4, sort: name) { id label url small_image }
}
```

Search matches a case-insensitive substring of the brand name. `letter` accepts one Unicode letter or `#` for other names. `available_letters` comes from the matching brands before the letter filter is applied. Page sizes range from 1 to 50 and page numbers from 1 to 1,000. Search text can contain up to 100 characters. The OpenSearch count batch size is independent of GraphQL pagination.

For the menu dialog, pass `popup: true` to apply its empty-brand policy. The request can override the policy with `showEmpty`. Empty brands must also be allowed in **Brand Profiles**. Directory and slider visibility are separate settings on each brand record.

`kramkitBrandSlider` returns between 1 and 24 brands, with a default limit of 12. The default `position` sort uses slider position, then the name in the store locale, then ID. `name` sorts by name first. `kramkitBrandSliderDisplay` also returns display options.

```graphql
query BrandSlider {
  kramkitBrandSliderDisplay(limit: 8, display: {columns: 4, loop: true, autoplay_seconds: 5}) {
    display { columns loop autoplay_seconds arrows pagination }
    items { id label url small_image small_alt }
  }
}
```

With brands disabled for a store view, `enabled` is `false` and the directory and slider return empty lists. Render descriptions as plain text. `image` and `small_image` return `null` when the corresponding image is absent. [Merchant brand settings](MERCHANT.md#brands)

```graphql
query MoreFromBrand($productId: Int!, $sku: String!) {
  kramkitBrandRelated(productId: $productId, limit: 4) {
    title
    items { uid sku name url }
  }
  products(filter: {sku: {eq: $sku}}) {
    items {
      sku
      kramkit_more_from_brand(limit: 4) { uid sku name url }
    }
  }
}
```

The related selection draws from up to 50 visible products for the brand and excludes the current product. It requires **Recommend Products From This Brand** and **Used in Product Listing** on the brand attribute. Use `limit` between 1 and 12 to reduce the configured result count. For a product without a brand or with the feature disabled, `kramkitBrandRelated` returns `null` and the product field returns an empty list. The batch resolver handles up to 100 requests and 12 distinct brands per GraphQL context. Products for the same brand share a candidate set.

## Local verification

In the fixture catalog, enable Brands and More From the Brand, select `kk_tone`, and set **Used in Product Listing** for that attribute. Reindex and run the command with the fixture manifest. It compares GraphQL responses with the HTML directory and checks store scope, search, empty results, and limits.

```sh
python3 Test/Integration/graphql.py /path/to/fixtures.json
```

For a store scope check, disable Brands only on Luma and add `--luma-disabled`.

## Recording applied filters

A headless storefront can record an event after applying filters when the navigation module and **Collect Local Filter Usage** are both enabled for the store view. Event capture uses the mutation separately from the regular product and brand queries. Pass the store view code in the `Store` header and POST to `/graphql`.

```graphql
mutation RecordFilterSelection(
  $receipt: String!
  $categoryId: Int
  $added: [KramKitFacetUsageInput!]!
  $selection: [KramKitFacetUsageInput!]
  $sessionToken: String
  $emptyResult: Boolean
) {
  kramkitRecordFilterUsage(
    receipt: $receipt
    categoryId: $categoryId
    added: $added
    selection: $selection
    sessionToken: $sessionToken
    emptyResult: $emptyResult
  )
}
```

Generate a random receipt of 32 lowercase hexadecimal characters for the event and reuse it only to retry that event. Pass newly applied `{attribute, option}` pairs in `added` and the full current set of supported options, including `added`, in `selection`. Each list accepts up to 32 pairs from filterable select and multiselect attributes. If omitted, `selection` defaults to `added`. A zero or omitted `categoryId` records the selection without category context. A positive ID must reference an active category under the current store root.

Set `emptyResult` to `true` only when the applied product query returns a total count of zero. The mutation accepts the storefront's reported result. Pass the full `selection` so existing selected attributes can count along with newly applied ones. Each represented attribute contributes one empty result even when it has multiple selected options. With `emptyResult` omitted, `null`, or `false`, the mutation records regular usage only. Keep search text and customer information out of the usage call.

When the store enables **Count Daily Filter Sessions**, the client can send a `sessionToken`. Use a random token of 32 lowercase hexadecimal characters unique to the tab, store, and UTC date. Missing or invalid tokens are excluded from the active tab counts.

The mutation returns `false` when collection is disabled or validation fails. Replaying a recorded receipt can return `true` without counting the event again while the receipt is retained for that store view. [Configuration and reporting](ANALYTICS.md#empty-filter-results-by-attribute)
