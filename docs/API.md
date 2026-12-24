# REST and configuration transfer

REST manages attribute profiles, option content, and landing rules. Landing rules apply to native category pages. Records follow the same configuration scopes as Magento Admin.

```text
/rest/<store-code>/V1/kramkit/navigation/<scope>/<code>/<resource>
```

Use `default/default`, `websites/<website-code>`, or `stores/<store-code>`. The first code after `/rest/` sets the Magento store context. The `<scope>/<code>` pair selects the configuration the request will access. Permissions apply to a resource and operation across its configuration scopes.

| Resource | Key | Magento permissions |
| --- | --- | --- |
| `profiles` | Attribute code | `KramKit_LayerNavigation::profiles_read`, `profiles_write`, `profiles_delete` |
| `options` | Unique content record name | `KramKit_LayerNavigation::options_read`, `options_write`, `options_delete` |
| `landings` | Unique rule name | `KramKit_LayerNavigation::landings_read`, `landings_write`, `landings_delete` |

Prefix each permission ID with `KramKit_LayerNavigation::`. Use HTTPS and pass an authorized Magento token in the authorization header. The read permission grants `GET`, the write permission grants `POST` and `PUT`, and the delete permission grants `DELETE`.

| Method | Path after resource | Action |
| --- | --- | --- |
| GET | Empty | List records and total count |
| GET | `/<key>` | Retrieve one record |
| POST | Empty | Create a record with a new key |
| PUT | `/<key>` | Replace the record fields |
| DELETE | `/<key>` | Remove the record from the scope's effective configuration |

Both `key` and `payload` are strings. Pass the JSON-encoded configuration object through `payload`. It accepts the fields used by the corresponding Magento configuration entry. For `PUT`, omit `record.key` or provide the key from the route.

```json
{
  "record": {
    "key": "color",
    "payload": "{\"mode\":\"any\",\"counts\":\"yes\"}"
  }
}
```

Reads use the effective inherited value. Writing at website or store scope creates a complete local copy of the resource including the change. Deleting the final record saves an empty object. Restore inheritance in Magento Admin.

List operations support `searchCriteria`, with a default page size of 20 and a maximum of 100. Sort on `key` with `ASC` or `DESC` and filter that field using `eq` or comma-separated `in` values. Filters within one group use OR, while separate groups use AND.

An unknown key or scope code returns HTTP 404. Invalid field structure, missing referenced entities, duplicate keys, locked configuration, and invalid list parameters return HTTP 400. Magento checks authentication and permission before invoking the service.

## Importing and exporting one scope

```sh
bin/magento kramkit:navigation:export stores default > navigation.json
bin/magento kramkit:navigation:import navigation.json stores default --dry-run
bin/magento kramkit:navigation:import navigation.json stores default
```

A version 1 archive contains `scope.type`, `scope.code`, and the `records.profiles`, `records.options`, and `records.landings` objects. The command checks that the explicit scope matches the archive. Import writes all three complete resources at the selected scope. The target catalog must use matching structures and identifiers.

Validation covers field types, attribute codes, option ownership, scoped category IDs, and CMS block identifiers. A referenced CMS block must be available in at least one store view within the selected scope. Image paths and canonical URLs are checked for valid syntax. The exported values contain configuration references to CMS blocks and images.

The `--dry-run` command reports the number of validated records. It returns the first configuration error and a nonzero exit status. Import writes the three resources in one transaction and rolls back on write failure. After commit, Magento clears the configuration cache and invalidates catalog pages for the affected scope. Export the existing records to a separate file if you need to restore them.
