# System configuration guide

Use **Stores → Configuration → KramKit → KramKit Improved Layered Navigation**. Search by label, description or field code. Press Enter to go to the first match. If another setting controls its visibility, the shortcut goes to its section. Use the store switcher to confirm scope before saving.

This guide lists 130 fields in 15 sections. Combine the section prefix and field code to get the full configuration path. An em dash indicates that the module declares no nonempty scalar default in [config.xml](../etc/config.xml). Magento scope inheritance, the data source and editor defaults may still supply a value. Use the module editors for structured settings.

[Merchant guide](MERCHANT.md) · [Configuration transfer](API.md) · [Verification](VERIFICATION.md)

## Attribute Filters

[Field definitions](../etc/adminhtml/system.xml) · `kramkit_navigation/general/`

| Setting | Field | Default | Scope |
| --- | --- | --- | --- |
| Enable KramKit Navigation | `enabled` | `0` | Default, Website, Store |
| Multiple Selection | `multi_mode` | `all` | Default, Website, Store |
| Attributes with Multiple Selection | `multi_attributes` | — | Default, Website, Store |
| Default Option Ranking | `sort` | `position` | Default, Website, Store |
| Show Swatches with Labels | `swatches` | `1` | Default, Website, Store |
| Product Counts | `show_counts` | `inherit` | Default, Website, Store |
| Initially Visible Options | `visible_limit` | `6` | Default, Website, Store |
| Minimum Options for Search | `search_threshold` | `8` | Default, Website, Store |

## Filter Updates

[Field definitions](../etc/adminhtml/system/interaction.xml) · `kramkit_navigation/interaction/`

| Setting | Field | Default | Scope |
| --- | --- | --- | --- |
| Apply Changes on Mobile | `mobile` | `off` | Default, Website, Store |
| Apply Changes on Desktop | `desktop` | `off` | Default, Website, Store |
| Filter shortcuts | `shortcuts` | `1` | Default, Website, Store |
| Scroll After Updating Products | `scroll` | `0` | Default, Website, Store |

## Filter Layout Editor

[Field definitions](../etc/adminhtml/system.xml) · `kramkit_navigation/profiles/`

| Setting | Field | Default | Scope |
| --- | --- | --- | --- |
| Filters by Panel | `attributes` | `{}` | Default, Website, Store |
| Initially Visible Active Filters | `state_limit` | `0` | Default, Website, Store |
| Scrollable Option List Height | `list_size` | `unrestricted` | Default, Website, Store |
| Show Filter Help | `show_help` | `1` | Default, Website, Store |

## Panel Behavior

[Field definitions](../etc/adminhtml/system/presentation.xml) · `kramkit_navigation/presentation/`

| Setting | Field | Default | Scope |
| --- | --- | --- | --- |
| Filter Placement | `placement` | `sidebar` | Default, Website, Store |
| Open One Filter at a Time | `accordion` | `0` | Default, Website, Store |
| Keep Desktop Filters in View | `sticky` | `0` | Default, Website, Store |

## Product Conditions

[Field definitions](../etc/adminhtml/system/special.xml) · `kramkit_navigation/special/`

| Setting | Field | Default | Scope |
| --- | --- | --- | --- |
| Customer Rating | `kk_rating` | `0` | Default, Website, Store |
| Discounted Products | `kk_sale` | `0` | Default, Website, Store |
| New Arrivals | `kk_new` | `0` | Default, Website, Store |
| Availability | `kk_stock` | `0` | Default, Website, Store |
| Require Positive Salable Quantity | `salable_quantity` | `0` | Default, Website, Store |
| Preselect Matching Swatches on Product Cards | `select_variant` | `0` | Default, Website, Store |

## Price and Numeric Ranges

[Field definitions](../etc/adminhtml/system/range.xml) · `kramkit_navigation/range/`

| Setting | Field | Default | Scope |
| --- | --- | --- | --- |
| Show Price Range Controls | `price_enabled` | `0` | Default, Website, Store |
| Price Range Display Mode | `price_mode` | — | Default, Website, Store |
| Allow Additional Price Ranges | `price_multi` | `0` | Default, Website, Store |
| Minimum Price for Range Controls | `price_min` | — | Default, Website, Store |
| Maximum Price for Range Controls | `price_max` | — | Default, Website, Store |
| Price Slider Step | `price_step` | `0.01` | Default, Website, Store |
| Custom Price Unit | `price_unit` | — | Default, Website, Store |
| Custom Price Unit Position | `price_unit_position` | — | Default, Website, Store |
| Hide Zero Fraction in Price Range Labels | `price_hide_zero_fraction` | — | Default, Website, Store |
| Price Interval Calculation | `price_interval_calculation` | — | Default, Website, Store |
| Price Interval Step | `price_interval_step` | — | Default, Website, Store |
| Decimal Attribute Range Settings | `decimal` | `{}` | Default, Website, Store |
| Handle Accent Color | `color` | — | Default, Website, Store |
| Track and Handle Design | `appearance` | `default` | Default, Website, Store |

## Grouped Filter Options

[Field definitions](../etc/adminhtml/system/grouping.xml) · `kramkit_navigation/grouping/`

| Setting | Field | Default | Scope |
| --- | --- | --- | --- |
| Enable Option Groups | `enabled` | `0` | Default, Website, Store |
| Option Groups | `groups` | `{}` | Default, Website, Store |

## Category Navigation

[Field definitions](../etc/adminhtml/system/presentation.xml) · `kramkit_navigation/category_tree/`

| Setting | Field | Default | Scope |
| --- | --- | --- | --- |
| Enable Category Tree | `enabled` | `0` | Default, Website, Store |
| Start the Tree At | `anchor` | `current` | Default, Website, Store |
| Depth | `depth` | `2` | Default, Website, Store |
| Excluded Category IDs | `exclude` | — | Default, Website, Store |
| Category Selection Mode | `mode` | `single` | Default, Website, Store |
| Open Category Branches | `display` | `fold` | Default, Website, Store |
| Place Categories Before Top Filters | `before_filters` | — | Default, Website, Store |
| Show Category Thumbnails | `thumbnails` | `0` | Default, Website, Store |
| Counts Beside Categories | `counts` | `0` | Default, Website, Store |
| Maximum Counted Categories | `count_limit` | `500` | Default, Website, Store |

## Subcategory Shortcuts

[Field definitions](../etc/adminhtml/system/presentation.xml) · `kramkit_navigation/category_links/`

| Setting | Field | Default | Scope |
| --- | --- | --- | --- |
| Shortcut Format | `view` | `off` | Default, Website, Store |
| Scroll Tiles Horizontally | `carousel` | `0` | Default, Website, Store |
| Return to the First Tile | `loop` | `0` | Default, Website, Store |
| Visible Tiles per Row | `page_size` | `4` | Default, Website, Store |
| Names Under Thumbnails | `show_labels` | `1` | Default, Website, Store |
| Tile Size (px) | `image_size` | `100` | Default, Website, Store |

## All Products

[Field definitions](../etc/adminhtml/system/allproducts.xml) · `kramkit_navigation/allproducts/`

| Setting | Field | Default | Scope |
| --- | --- | --- | --- |
| Publish the Full Catalog | `enabled` | — | Default, Website, Store |
| Catalog URL Key | `route_key` | — | Default, Website, Store |
| All Products URL Suffix | `url_suffix` | — | Default, Website, Store |

## Brand Directory and Product Pages

[Field definitions](../etc/adminhtml/system/brands.xml) · `kramkit_navigation/brands/`

| Setting | Field | Default | Scope |
| --- | --- | --- | --- |
| Enable Brands | `enabled` | `0` | Default, Website, Store |
| Product Attribute for Brand Names | `attribute` | — | Default, Website, Store |
| Directory Introduction CMS Page | `directory_page` | — | Default, Website, Store |
| Show Explicitly Listed Empty Brands | `show_empty` | — | Default, Website, Store |
| Default Brand Product Sort Order | `sort` | `position` | Default, Website, Store |
| Brand URL Prefix | `route_prefix` | `brands` | Default, Website, Store |
| Brand URL Suffix | `url_suffix` | — | Default, Website, Store |
| Brand Link Label | `link_label` | — | Default, Website, Store |
| Show Directory in Account and Top Links | `show_account` | — | Default, Website, Store |
| Show Directory in Main Menu | `show_menu` | — | Default, Website, Store |
| Brand Link Position in Main Menu | `menu_position` | `last` | Default, Website, Store |
| Open a Brand Picker in the Menu | `popup` | — | Default, Website, Store |
| Find Brands by Initial in the Menu | `popup_alphabet` | — | Default, Website, Store |
| Show Unavailable Initials in the Menu | `popup_empty_letters` | — | Default, Website, Store |
| Show Explicitly Listed Empty Brands in the Dialog | `popup_empty` | — | Default, Website, Store |
| Item Totals in the Brand Menu | `popup_counts` | — | Default, Website, Store |
| Logos in the Brand Menu | `popup_logos` | — | Default, Website, Store |
| Picker Image Width (px) | `popup_logo_width` | — | Default, Website, Store |
| Picker Image Height (px) | `popup_logo_height` | — | Default, Website, Store |
| Show Brand Logos on Product Cards | `show_listing_logo` | — | Default, Website, Store |
| Product Card Brand Logo Width | `listing_logo_width` | — | Default, Website, Store |
| Product Card Brand Logo Height | `listing_logo_height` | — | Default, Website, Store |
| Brand Name on Product Pages | `show_product_title` | — | Default, Website, Store |
| Brand Summary on Product Pages | `show_product_description` | — | Default, Website, Store |
| Show Brand on Product Pages | `show_product_logo` | — | Default, Website, Store |
| Product Page Brand Logo Width | `product_logo_width` | — | Default, Website, Store |
| Product Page Brand Logo Height | `product_logo_height` | — | Default, Website, Store |
| Recommend Products From This Brand | `show_related` | — | Default, Website, Store |
| Maximum Brand Recommendations | `more_limit` | `7` | Default, Website, Store |
| Recommendation Heading | `more_title` | — | Default, Website, Store |
| Brand Help Text Template | `tooltip_template` | — | Default, Website, Store |
| Enable Brand Help in the Directory | `tooltip_directory` | — | Default, Website, Store |
| Enable Brand Help on Product Cards | `tooltip_listing` | — | Default, Website, Store |
| Enable Brand Help on Product Pages | `tooltip_product` | — | Default, Website, Store |
| Include Brand Pages in the Sitemap | `sitemap` | `0` | Default, Website, Store |
| Limit Sitemap to Brands With Products | `exclude_empty_sitemap` | `1` | Default, Website, Store |
| Brands per Search Request (1–500) | `bucket_limit` | `500` | Default, Website, Store |

## Loading More Products

[Field definitions](../etc/adminhtml/system/scroll.xml) · `kramkit_navigation/scroll/`

| Setting | Field | Default | Scope |
| --- | --- | --- | --- |
| Mobile Loading Mode | `mobile` | `off` | Default, Website, Store |
| Desktop Loading Mode | `desktop` | `off` | Default, Website, Store |
| Pages Before Switching Modes | `transition` | `3` | Default, Website, Store |
| Automatic Batch Limit | `automatic_limit` | — | Default, Website, Store |
| Maximum Loaded Pages | `page_limit` | — | Default, Website, Store |
| Show Listing Progress | `show_counter` | `1` | Default, Website, Store |
| Mobile Information Panel | `mobile_info` | `inline` | Default, Website, Store |
| Desktop Information Panel | `desktop_info` | `inline` | Default, Website, Store |
| Separate Batches by Page | `page_markers` | `1` | Default, Website, Store |
| Page Divider Format | `marker_style` | `plain` | Default, Website, Store |
| Forward Button Label | `next_label` | — | Default, Website, Store |
| Back Button Label | `previous_label` | — | Default, Website, Store |
| Control Colors | `appearance` | `neutral` | Default, Website, Store |
| Button Label Color | `text_color` | — | Default, Website, Store |
| Button Background Color | `background` | — | Default, Website, Store |
| Button Border Color | `border_color` | — | Default, Website, Store |
| Loading Image | `loader_path` | — | Default, Website, Store |
| Product List Selector | `list_selector` | — | Default, Website, Store |
| Footer Selector | `footer_selector` | — | Default, Website, Store |

## Friendly Filter URLs

[Field definitions](../etc/adminhtml/system/friendly.xml) · `kramkit_navigation/friendly/`

| Setting | Field | Default | Scope |
| --- | --- | --- | --- |
| Enable Friendly Filter URLs | `enabled` | `0` | Default, Website, Store |
| URL Rules | `rules` | `{}` | Default, Website, Store |
| Legacy Filter Redirects | `legacy` | — | Default, Website, Store |

## Filter Content and Search Indexing

[Field definitions](../etc/adminhtml/system/content.xml) · `kramkit_navigation/content/`

| Setting | Field | Default | Scope |
| --- | --- | --- | --- |
| Enable Filter Content and SEO Rules | `enabled` | `0` | Default, Website, Store |
| Option Content | `options` | `{}` | Default, Website, Store |
| Category Landing Rules | `landings` | `{}` | Default, Website, Store |
| Content and Metadata Composition | `composition` | — | Default, Website, Store |
| Listing SEO Rules | `seo` | `{}` | Default, Website, Store |
| CMS Block Links for Hyvä Liveview | `liveview` | — | Default, Website, Store |

## Filter Usage

[Field definitions](../etc/adminhtml/system/analytics.xml) · `kramkit_navigation/analytics/`

| Setting | Field | Default | Scope |
| --- | --- | --- | --- |
| Collect Local Filter Usage | `enabled` | `0` | Default, Website, Store |
| Count Daily Filter Sessions | `sessions` | — | Default, Website, Store |
| Order Filters by Successful Use | `adaptive_order` | `0` | Default, Website, Store |
| Minimum Successful Uses per Filter | `minimum_uses` | `20` | Default, Website, Store |
| Report Options per Attribute | `report_option_limit` | `10` | Default, Website, Store |
| Retention in Days | `retention_days` | `30` | Default, Website, Store |
| Daily Retention Schedule | `schedule` | `17 3 * * *` | Default |
