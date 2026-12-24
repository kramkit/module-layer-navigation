# Friendly filter URLs

Enable **Friendly Filter URLs**. In **URL Rules**, choose the path key, suffix, separator, default attribute policy, excluded paths, and aliases. Add any attribute and option overrides. Click **Apply settings** and **Save Config** at the desired Default, Website, or Store View scope. Magento inherits the full rules object. To clear inherited rules at Store View scope, deselect inheritance and save `{}`.

```json
{
  "key": "f",
  "suffix": ".html",
  "join": "+",
  "attributes": {"color": "tone", "size": true},
  "exclude": ["sale.html"]
}
```

For the `trail.html` category, use `amber` for color option ID `9` and leave option ID `26` without an alias to generate `trail.html/f/tone~amber+o26.html`. Each attribute uses its own path segment. `suffix` accepts `""`, `".html"`, and `".htm"`. `join` accepts `"+"` and `","`. `exclude` lists store-relative paths and their descendants at segment boundaries. Price, page, and parameters outside the rules stay in the query string. Enter option aliases under **Option Content**.

## Attribute and alias rules

```json
{
  "attribute_default": "friendly",
  "include_attribute": false,
  "slug_replacement": "-",
  "attributes": {"kk_tone": "Tone and color", "kk_fit": false},
  "option_aliases": {"kk_tone": {"4": "Warm / amber"}}
}
```

- `attribute_default` defaults to `query`. The `friendly` setting allows filterable select, multiselect, and boolean product attributes in the path. Within `attributes`, a string supplies an alias, `true` uses the attribute code, and `false` keeps the filter in the query string. Explicit settings take precedence. If a default alias collides with an explicit one, the default attribute stays in the query string. System parameters and invalid values stay in the standard URL.
- `include_attribute` defaults to `true`. With `false`, a segment can use only `warm-amber` when the alias identifies `kk_tone` unambiguously. The segment keeps the attribute qualifier if the alias appears in multiple attributes, the segment matches `key`, or the option has only an ID. An example is `tone-and-color~o4`. The parser accepts qualified paths in either mode. Links use the canonical case, URL encoding, and option order for the current rules.
- `slug_replacement` defaults to `null` and preserves alias case and characters. `"-"` or `"_"` applies Unicode NFC normalization, lowercasing, and replacement of runs of spaces and special characters. Aliases retain Unicode and are encoded in URLs. Use `option_aliases` to override **Option Content** aliases by option ID. Duplicate explicit attribute aliases or option overrides within one attribute are rejected after normalization. If saved option aliases collide after normalization, the affected options use their IDs.

A friendly path accepts up to 32 distinct IDs per attribute and is limited to 1,800 bytes. Changes to aliases can require Magento URL Rewrites for old links. Before changing aliases in an indexed store view, check existing addresses and collisions with category and CMS URLs.

## Redirecting legacy paths

In **Legacy Filter Redirects**, enter one exact mapping per line. Both paths are relative to the storefront and begin without a slash. The target must use an existing canonical friendly path.

```text
trail/amber.html => trail.html/f/tone~amber.html
```

Enable the extension and friendly URLs for that store view. An exact valid match returns HTTP 301 on GET and HEAD. Duplicate mappings, self-redirects, and chains are rejected. The router checks that the base page exists, the values are allowed, and the target is canonical. Magento URL rewrites and already valid friendly routes retain priority. Verify that the destination opens directly, the old path returns a single redirect, and compatible query parameters survive.
