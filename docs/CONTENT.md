# Option content and catalog metadata

In **Stores → Configuration → KramKit → KramKit Improved Layered Navigation → Filter Content and Search Indexing**, enable the feature and choose Default, Website, or Store View scope. Magento applies inheritance to each configuration field as a whole. Save `{}` to clear the rules in the current field without deleting records in another scope.

## Record editors

In **Option Content** or **Category Landing Rules**, click **Add record** or **Edit**. For options, select the attribute and value by name, enter an alias, and optionally mark it as a priority option or show the image after the product name. For landing rules, select one or more **Categories**, optionally select **Store views**, and add rows under **Filter conditions**. You can choose multiple option values or enter price ranges. Without a store view restriction, the rule applies to all store views in the selected scope. The selected **Categories** define the base pages. A category-tree condition further restricts the rule to a matching applied filter.

The editor provides **Upload image**, top and bottom CMS block selectors, and **Content preview**. Compare the prepared content with the storefront. On a landing rule, **Show the top CMS block together with products** displays the block and products together. Click **Apply record**, then **Save Config** at the desired scope. The record list supports editing and bulk deletion. Deselect inheritance before editing a field in a child scope.

**CMS Block Links for Hyvä Liveview** opens the top or bottom CMS block from an option or landing editor. Select the store view and block, then click **Open in Hyvä CMS Liveview**. Editing the block affects every location that uses it. Save unfinished rule edits before opening the block.

Liveview requires active `Hyva_CmsLiveviewEditor` and `Hyva_CmsMagento` modules, support for CMS block editing, a compatible preview store, Liveview enabled on the block, and editing permission. Version 1.3.3 checks Hyvä CMS access, preview, and block save or publish permissions. Versions 1.1.1 and 1.2.3 check the matching Magento area and CMS block permissions.

If different store views resolve a block identifier to different records, narrow the scope to the desired store view first. Admins with CMS edit permission can use **Open CMS block in Magento** when Liveview is unavailable or its initial store view is outside the current scope. Native editing remains available independently of the Liveview link setting. Edit the KramKit rule and its conditions in the KramKit editor.

### Check a CMS block before publishing

1. In a test store view, select an active block that belongs to that view. Verify its identifier and the category or option where it should appear.
2. Open the block from the rule editor. Check the preview store and block title before editing. When the optional editor cannot resolve a compatible preview or its block service is unavailable, an authorized merchant can still use the Magento CMS edit link.
3. Save a draft in Liveview. In another guest session, reload the filtered category and check that the existing published text is unchanged. Reopen the editor to verify that the draft was saved.
4. Discard an unsaved change and check the draft again. Publish the intended version, then check the filtered category, an unrelated selection and another store view. A shared block can affect every page that uses it.
5. Confirm that the landing conditions, block identifier and filter URL have stayed the same. To change where a block appears, edit the rule in the navigation settings.

## Option content and composition

In **Option Content**, provide the EAV attribute code and option ID. Available fields are `title`, `description`, `meta_title`, `meta_description`, `meta_keywords`, `top`, `bottom`, `top_block`, `bottom_block`, `image`, and `image_alt`. The first seven take plain text. For CMS blocks use an available Magento block identifier, and for images use a relative path under `wysiwyg/`.

In **Content and Metadata Composition**, choose source attributes, placement, and separators for visible content and metadata separately. Click **Apply settings**, then **Save Config**.

```json
{
  "source_attributes": ["kk_tone", "kk_use"],
  "title_placement": "after",
  "title_joiner": " · ",
  "description_placement": "before",
  "image_policy": "replace",
  "top_block_policy": "replace",
  "use_category_description": true,
  "metadata": {
    "source_attributes": ["kk_tone"],
    "title_placement": "before",
    "title_joiner": " | ",
    "description_placement": "after",
    "description_joiner": " — ",
    "keywords_placement": "off"
  }
}
```

Omit `source_attributes` to use all options with content. Use `[]` to disable option contributions for the corresponding group. An attribute's contribution appears only after it is applied to the catalog. A brand forced by its own brand page uses that page's brand content once.

`inherit` uses an individual record's `placement`. `before` and `after` add text on the chosen side, `replace` replaces the base text when the record contributes a nonempty value, and `off` suppresses option contributions for the field. Explicit landing page text takes precedence and uses its own `placement`. Higher `priority` sorts first, with ties resolved by alphabetical keys.

`metadata` supports separate positions and separators for title, description, and keywords. Separators preserve whitespace and Unicode. With option keywords disabled, Magento can still supply keywords from its base configuration. Omitted title or description separators use the existing SEO `separator`.

Use the `description` field on an option or landing record. Existing `top` content keeps its placement under the default description policy. When `description_placement` or `description_joiner` is set, records without a `description` use their existing `top` content for the description. A record can define both fields independently. `description_joiner` controls the separator and defaults to a blank line between paragraphs.

`image_policy` and `top_block_policy` accept `inherit`, `add`, `replace`, and `off`. Each position uses the first nonempty contribution. In `replace` mode, Magento retains its original image or block if the replacement image is missing or the block is unavailable in the current store view. The lower CMS block is independent of the upper one.

## Landing rules and SEO

`inherit_empty` fills empty landing fields using the selected options. Disable it to use Magento's base values for empty fields. `use_category_description` in composition controls the default category description policy. Use **Fallback to category text** to override it for a landing rule through `inherit_category_description`. An empty option replacement preserves Magento's description.

A strict rule matches the complete set of applied conditions, including selected category tree values. A non-strict rule allows additional filters and values. Higher priority wins if several rules match, with ties resolved by identifier order. The `categories` JSON array supports multiple categories, and the earlier `category` field remains compatible.

To use a custom sitemap address, enter an existing store-relative path for the filtered selection under **Canonical path in this store**. Create any separate route or URL rewrite in Magento. Enable `sitemap` and verify each target category. The sitemap provider requires applied conditions, a matching rule, indexability, a matching canonical, and products.

In **Listing SEO Rules**, set robots directives for one active filter, multiple active filters, and later pages. Global rules count active filters, while attribute rules count selected values for that attribute. Two selected colors count as one active filter. A color and a size count as two. An explicit landing directive takes precedence. For other pages, combine the global and attribute directives with restrictions taking priority. **Mark option links nofollow** in **Auto** mode adds `rel="nofollow"` when the destination's robots directive includes `NOINDEX` or `NOFOLLOW`. **Add rel=prev and rel=next tags** controls the pagination links in the HTML head.

Independent canonical settings are available under `canonical_by_context.category`, `canonical_by_context.brand`, and `canonical_by_context.all_products`. The explicit landing canonical takes precedence, followed by the context policy and then the general `canonical` field. `first` retains the filters on the first page. `first_value` retains the first normalized value for each filter. `brand` selects the matching available brand URL, and `path` uses the current path without the query parameters.

Select **No** under **Output a canonical on noindex pages** (`canonical_on_noindex: false`) to omit the tag on NOINDEX listings. This also applies to inherited store robots directives and explicitly configured landing canonicals. The default keeps the canonical for the selected policy. **Add rel=prev and rel=next tags** remains a separate setting.

**Prefer the matched page rule for titles, metadata and robots** (`prefer_listing_rules`) is off by default. Other modules that set titles or robots late in rendering can affect the final output. **Yes** restores the H1, page title, description, keywords, and robots explicitly configured for filters and landings. Other modules continue to manage fields with no navigation setting. If pagination suffixes alone are enabled, they extend the title and description generated by the other module. An existing number before the store name is retained once. `inherit` allows the existing directive to stand. Before enabling priority, check whether an explicit `INDEX` can expose listings excluded by the general SEO policy.

With KramKit SEO Suite active, explicit navigation canonical, prev, and next URLs take precedence over URLs the suite regenerates. With canonical inheritance selected, SEO Suite determines the target. A tag removed by an SEO Suite exclusion stays omitted. Check the final robots directive where both modules set indexing rules.

`title_page_number` and `description_page_number` independently enable the page suffix for meta title and meta description. The suffix applies to nonempty text from page two onward. Rerendering the same page retains one copy.

In Hyvä and Luma, check the same URL by direct navigation, after applying filters, and after navigating back. Compare the H1, description order, image, both CMS blocks, and HTML metadata.
