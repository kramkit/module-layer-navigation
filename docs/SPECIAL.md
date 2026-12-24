# Special catalog filters

Open **Stores → Configuration → KramKit → KramKit Improved Layered Navigation → Filter Layout Editor**. In **Arrange storefront filters**, find Availability, New arrivals, Special offers, or Customer rating under **Filters outside both panels**. Use the button or drag to add a filter to **Beside the Product List** or **Across the Product List Header**, open **Edit**, and click **Save Config** after editing. Choose **Beside and Above the Product List** under **Show in** to show a filter in both panels. Profiles save to the selected scope. Inheritance applies to the entire collection of profiles. Keep any required parent profiles when overriding the collection for a store view.

| Field | Value |
| --- | --- |
| Enabled | `inherit` uses **Product Conditions**. `yes` and `no` override it at the selected scope. |
| Placement | `inherit` uses the global **Filter Placement**. Use `sidebar`, `top`, or `both` for the corresponding panels. Configured filters appear above products on pages that have no sidebar. |
| Default position | `position` sets the common position. Lower integers sort first. |
| Above products position, Sidebar position | `top_position` and `side_position` override the common position in each panel. An empty field uses the common or default position. Changing placement preserves both values. |
| Storefront label | `label` changes the filter label, including the applied selection. Leave it blank to use the default label. Up to 255 plain-text characters. |
| Help text | `help_text` displays keyboard-accessible help when **Show Filter Help** is enabled. Up to 1,000 plain-text characters. |
| Initially open | `auto` uses the theme's default, `desktop` initially opens the group from 768 px, and `always` opens it at all widths. The shopper can still collapse the group. |

An **Advanced JSON** example follows.

```json
{
  "kk_stock": {
    "placement": "both",
    "position": 30,
    "top_position": 10,
    "label": "Availability",
    "help_text": "Choose a stock status.",
    "expansion": "desktop"
  },
  "kk_sale": {
    "enabled": "yes",
    "placement": "top",
    "position": 20
  }
}
```

Both panels use the same URLs and selection state. A selected value can be removed from the applied filters. Where the profile inherits values, **Product Conditions** and the global placement settings determine its behavior.

## Tax and price filtering

The filter uses Magento's indexed prices and displays bounds in the store currency. **Sales → Tax → Calculation Settings → Catalog Prices** sets the tax basis of the index. Product cards use **Sales → Tax → Price Display Settings → Display Product Prices in Catalog**. When the settings differ or product cards show both tax-exclusive and tax-inclusive prices, the price controls explain the difference. The explanation also appears when prices are entered and displayed inclusive of tax and **Enable Cross-Border Trade** is disabled, because the shopper's tax rate can change the displayed price. [Magento tax settings](https://experienceleague.adobe.com/en/docs/commerce-admin/stores-sales/site-store/taxes/tax-settings-general)
