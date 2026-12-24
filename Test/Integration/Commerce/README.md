# Commerce navigation acceptance

Use a disposable Magento CLI installation with KramKit Layer Navigation enabled, the native Bundle and Grouped Product modules, and Multi-Source Inventory. The scripts use the local archive harness environment.

- Export `TEST_DB` as `kkfresh` followed by 12 random lowercase hexadecimal digits. Use that value for the database, its restricted MySQL user, and the OpenSearch index prefix.
- Export `TEST_PW` as the restricted user's 42-digit lowercase hexadecimal password. Configure MySQL at `127.0.0.1:13384`, with the user's privileges confined to the disposable database. Use the default database connection and empty table prefix.
- Configure OpenSearch at `127.0.0.1:19214`, or set `TEST_SEARCH_PORT=19215` for the separate loopback test instance. Set the installation's storefront base URL to `http://local.magento2:8184/`, with EUR as the base currency. Complete Magento setup and schema upgrades before starting the fixture.
- Keep the database, its user and generated OpenSearch indices under the archive harness cleanup trap. The seed adds a second indexed store view and reserves stock directly through Magento's reservation API. Its cleanup is the disposal of the entire fixture database, user, Magento root and all product indices in the exact run namespace, including both storefronts. Verify that each is gone even after a failed check.

Run the following from the disposable Magento root. Set `commerce_tests` to the absolute path of this directory.

```sh
php "$commerce_tests/seed.php"
php bin/magento cache:clean config
php -d memory_limit=2G bin/magento indexer:reindex inventory
php -d memory_limit=2G bin/magento indexer:reindex
php "$commerce_tests/run.php"
```

Inventory must be indexed before the full pass builds the OpenSearch documents. The seed is for one execution in a disposable installation. If seeding fails, prepare a fresh installation before retrying. The runner starts a separate Magento process for each case, reports each result and exits nonzero if any case fails. Pass an individual case name to rerun only that case against the seeded catalog.

## Coverage

- EUR and USD with a fixed EUR-to-USD rate of 1.25. The same product displays EUR 20 on the primary store and USD 30 with a matching 20% tax rule on the warehouse store. Its indexed exact price still matches 20. Sending either converted or tax-inclusive amounts as base parameters returns no products. Range display bounds are converted to USD, and removing one selected range preserves the other interval and selected facets.
- Guest and member pricing, with a quantity-one member price of EUR 50 against a EUR 100 regular price. The member price changes both the matching price intervals and the Special Offers results and facet count.
- Default Magento stock and a separate website's two-source MSI stock. Warehouse-only stock appears on the assigned website. A reservation exhausts the primary stock while leaving eight units in the warehouse stock. Native salability accepts an enabled zero-quantity backorder, and the module's positive salable quantity setting classifies it as out of stock.
- Grouped and dynamic bundle parents follow native MSI availability and appear in the expected exact and disjoint price searches. The simple child is hidden individually. Category and search navigation check returned SKUs, totals, relevant facet counts and active selections. A composed search requires all selected price, availability and sale conditions.

The tests run Magento's frontend layer and OpenSearch from the CLI. Theme rendering, browser currency switching, login, checkout, asynchronous reservation reconciliation, cross-border tax and prices entered inclusive of tax require separate verification. The fixture exercises the module's positive salable quantity mode and uses Magento's own native salability API to verify the backorder contrast.
