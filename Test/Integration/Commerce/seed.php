<?php

declare(strict_types=1);

use Magento\Bundle\Api\Data\LinkInterfaceFactory as BundleLinkFactory;
use Magento\Bundle\Api\Data\OptionInterfaceFactory;
use Magento\Catalog\Api\CategoryRepositoryInterface;
use Magento\Catalog\Api\Data\ProductLinkInterfaceFactory;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Model\CategoryFactory;
use Magento\Catalog\Model\ProductFactory;
use Magento\Catalog\Model\ResourceModel\Category as CategoryResource;
use Magento\Customer\Api\Data\GroupInterfaceFactory;
use Magento\Customer\Api\GroupRepositoryInterface;
use Magento\Eav\Model\Config as EavConfig;
use Magento\Eav\Setup\EavSetupFactory;
use Magento\Framework\App\Config\Storage\WriterInterface;
use Magento\Framework\Indexer\IndexerRegistry;
use Magento\Framework\Setup\ModuleDataSetupInterface;
use Magento\InventoryApi\Api\Data\SourceInterfaceFactory;
use Magento\InventoryApi\Api\Data\SourceItemInterfaceFactory;
use Magento\InventoryApi\Api\Data\StockExtensionFactory;
use Magento\InventoryApi\Api\Data\StockInterfaceFactory;
use Magento\InventoryApi\Api\Data\StockSourceLinkInterfaceFactory;
use Magento\InventoryApi\Api\SourceItemsSaveInterface;
use Magento\InventoryApi\Api\SourceRepositoryInterface;
use Magento\InventoryApi\Api\StockRepositoryInterface;
use Magento\InventoryApi\Api\StockSourceLinksSaveInterface;
use Magento\InventoryReservationsApi\Model\AppendReservationsInterface;
use Magento\InventoryReservationsApi\Model\ReservationBuilderInterface;
use Magento\InventorySalesApi\Api\Data\SalesChannelInterface;
use Magento\InventorySalesApi\Api\Data\SalesChannelInterfaceFactory;
use Magento\InventoryCatalogApi\Api\DefaultStockProviderInterface;
use Magento\Store\Model\StoreManagerInterface;

require __DIR__ . '/bootstrap.php';

[$om, $db] = commerceBootstrap('adminhtml');

if (
    $db->fetchOne('SELECT website_id FROM store_website WHERE code = ?', COMMERCE_CODE)
    || $db->fetchOne('SELECT entity_id FROM catalog_product_entity WHERE sku LIKE ?', COMMERCE_SKU . '%')
) {
    throw new RuntimeException('The commerce fixture already exists. Start with another disposable database.');
}

$stores = $om->get(StoreManagerInterface::class);
$mainStore = $stores->getDefaultStoreView();
$root = (int) $mainStore->getRootCategoryId();
$mainWebsite = (int) $mainStore->getWebsiteId();

$db->insert('store_website', ['code' => COMMERCE_CODE, 'name' => 'Commerce Warehouse Website']);
$warehouseWebsite = (int) $db->lastInsertId();
$db->insert('store_group', [
    'website_id' => $warehouseWebsite, 'root_category_id' => $root,
    'code' => COMMERCE_CODE, 'name' => 'Commerce Warehouse Store',
]);
$storeGroup = (int) $db->lastInsertId();
$db->insert('store', [
    'website_id' => $warehouseWebsite, 'group_id' => $storeGroup,
    'is_active' => 1, 'code' => COMMERCE_CODE, 'name' => 'Commerce Warehouse Store View',
]);
$warehouseStore = (int) $db->lastInsertId();
$db->update('store_group', ['default_store_id' => $warehouseStore], ['group_id = ?' => $storeGroup]);
$db->update('store_website', ['default_group_id' => $storeGroup], ['website_id = ?' => $warehouseWebsite]);
$stores->reinitStores();
$stores->setCurrentStore(0);
// MSI source saves can reindex search immediately for every active store.
$om->get(IndexerRegistry::class)->get('catalog_category_product')->reindexAll();

$config = $om->get(WriterInterface::class);
foreach (
    [
    'kramkit_navigation/general/enabled' => '1',
    'kramkit_navigation/range/price_enabled' => '1',
    'kramkit_navigation/range/price_multi' => '1',
    'kramkit_navigation/range/price_step' => '0.01',
    'kramkit_navigation/special/kk_stock' => '1',
    'kramkit_navigation/special/kk_sale' => '1',
    'kramkit_navigation/special/salable_quantity' => '1',
    'currency/options/base' => 'EUR',
    'currency/options/default' => 'EUR',
    'currency/options/allow' => 'EUR,USD',
    'cataloginventory/options/show_out_of_stock' => '1',
    'tax/calculation/price_includes_tax' => '0',
    'tax/defaults/country' => 'US',
    'tax/defaults/region' => '0',
    'tax/defaults/postcode' => '*',
    'tax/display/type' => '1',
    ] as $path => $value
) {
    $config->save($path, $value);
}
$config->save('tax/display/type', '2', 'stores', $warehouseStore);
$db->insertOnDuplicate('directory_currency_rate', ['currency_from' => 'EUR', 'currency_to' => 'USD', 'rate' => 1.25]);

$taxGroup = (int) $db->fetchOne(
    'SELECT tax_class_id FROM customer_group WHERE customer_group_id = 1'
);
$taxProduct = (int) $db->fetchOne('SELECT class_id FROM tax_class WHERE class_type = ? ORDER BY class_id', 'PRODUCT');
if (!$taxGroup || !$taxProduct) {
    throw new RuntimeException('The starter installation should have native customer and product tax classes.');
}
$db->insert('tax_calculation_rate', [
    'tax_country_id' => 'US', 'tax_region_id' => 0, 'tax_postcode' => '*', 'code' => 'Commerce 20%', 'rate' => 20,
]);
$taxRate = (int) $db->lastInsertId();
$db->insert('tax_calculation_rule', [
    'code' => 'Commerce Tax', 'priority' => 0, 'position' => 0, 'calculate_subtotal' => 0,
]);
$db->insert('tax_calculation', [
    'tax_calculation_rate_id' => $taxRate, 'tax_calculation_rule_id' => (int) $db->lastInsertId(),
    'customer_tax_class_id' => $taxGroup, 'product_tax_class_id' => $taxProduct,
]);
$members = $om->get(GroupRepositoryInterface::class)->save(
    $om->get(GroupInterfaceFactory::class)->create()->setCode('Commerce Members')->setTaxClassId($taxGroup)
);

$parent = $om->get(CategoryRepositoryInterface::class)->get($root, 0);
$category = $om->get(CategoryFactory::class)->create();
$category->setStoreId(0)->setParentId($root)->setPath($parent->getPath())->setName('Commerce Acceptance')
    ->setUrlKey('commerce-acceptance')->setIsActive(true)->setIsAnchor(true)->setIncludeInMenu(false)
    ->setDisplayMode('PRODUCTS');
$category = $om->get(CategoryRepositoryInterface::class)->save($category);
$expectedPath = $parent->getPath() . '/' . $category->getId();
if ($category->getPath() === $parent->getPath()) {
    $om->get(CategoryResource::class)->save($category->setPath($expectedPath));
}
same($expectedPath, $category->getPath(), 'Fixture category path');

$channels = $om->get(SalesChannelInterfaceFactory::class);
$channel = $channels->create();
$channel->setType(SalesChannelInterface::TYPE_WEBSITE);
$channel->setCode(COMMERCE_CODE);
$stock = $om->get(StockInterfaceFactory::class)->create();
$stock->setName('Commerce Warehouse Stock');
$stockExtension = $om->get(StockExtensionFactory::class)->create();
$stockExtension->setSalesChannels([$channel]);
$stock->setExtensionAttributes($stockExtension);
$customStock = (int) $om->get(StockRepositoryInterface::class)->save($stock);
$defaultStock = (int) $om->get(DefaultStockProviderInterface::class)->getId();

$links = [];
foreach (['east', 'west'] as $priority => $location) {
    $sourceCode = COMMERCE_CODE . '_' . $location;
    $source = $om->get(SourceInterfaceFactory::class)->create();
    $source->setSourceCode($sourceCode);
    $source->setName('Commerce ' . $location);
    $source->setEnabled(true);
    $source->setCountryId('US');
    $source->setPostcode('10001');
    $om->get(SourceRepositoryInterface::class)->save($source);
    $link = $om->get(StockSourceLinkInterfaceFactory::class)->create();
    $link->setStockId($customStock);
    $link->setSourceCode($sourceCode);
    $link->setPriority($priority + 1);
    $links[] = $link;
}
$om->get(StockSourceLinksSaveInterface::class)->execute($links);

$attributeSet = (int) $om->get(EavConfig::class)->getEntityType('catalog_product')->getDefaultAttributeSetId();
$eavSetup = $om->get(EavSetupFactory::class)->create(['setup' => $om->get(ModuleDataSetupInterface::class)]);
$eavSetup->updateAttribute('catalog_product', 'price', 'is_filterable_in_search', 1);
$products = $om->get(ProductRepositoryInterface::class);
$productFactory = $om->get(ProductFactory::class);
$newProduct = static function (
    string $key,
    string $type,
    ?int $price
) use (
    $productFactory,
    $attributeSet,
    $category,
    $mainWebsite,
    $warehouseWebsite,
    $taxProduct
) {
    return $productFactory->create()->setSku(COMMERCE_SKU . $key)->setName('Commerce Acceptance ' . $key)
        ->setUrlKey(COMMERCE_SKU . $key)->setStoreId(0)->setAttributeSetId($attributeSet)->setTypeId($type)
        ->setPrice($price)->setTaxClassId($taxProduct)->setStatus(1)->setVisibility(4)
        ->setCategoryIds([(int) $category->getId()])->setWebsiteIds([$mainWebsite, $warehouseWebsite]);
};
$stockData = static fn (int $quantity, bool $backorders = false): array => [
    'qty' => $quantity, 'is_in_stock' => $quantity > 0 || $backorders,
    'manage_stock' => 1, 'use_config_manage_stock' => 0, 'min_qty' => 0, 'use_config_min_qty' => 0,
    'use_config_backorders' => 0, 'backorders' => $backorders ? 1 : 0,
];

// Prices distinguish exact base intervals, the wholesale tier, and the native indexed prices of both complex parents.
$sourceItems = [];
foreach (
    [
    'entry' => [20, 10, 0, 0],
    'member' => [100, 10, 3, 2],
    'warehouse' => [60, 0, 2, 3],
    'backorder' => [80, 0, 0, 0],
    'reserved' => [110, 5, 4, 4],
    'child' => [35, 10, 3, 2],
    ] as $key => [$price, $defaultQty, $eastQty, $westQty]
) {
    $backorders = $key === 'backorder';
    $product = $newProduct($key, 'simple', $price)->setWeight(1)->setStockData($stockData($defaultQty, $backorders));
    if ($key === 'child') {
        $product->setVisibility(1)->setCategoryIds([]);
    }
    $product = $products->save($product);
    if ($key === 'member') {
        $db->insert('catalog_product_entity_tier_price', [
            'entity_id' => (int) $product->getId(), 'all_groups' => 0,
            'customer_group_id' => (int) $members->getId(), 'qty' => 1, 'value' => 50, 'website_id' => 0,
        ]);
    }
    $sourceQuantities = [
        'default' => $defaultQty, COMMERCE_CODE . '_east' => $eastQty, COMMERCE_CODE . '_west' => $westQty,
    ];
    foreach ($sourceQuantities as $sourceCode => $quantity) {
        $item = $om->get(SourceItemInterfaceFactory::class)->create();
        $item->setSourceCode($sourceCode);
        $item->setSku($product->getSku());
        $item->setQuantity($quantity);
        $item->setStatus((int) ($quantity > 0 || $backorders));
        $sourceItems[] = $item;
    }
}
$om->get(SourceItemsSaveInterface::class)->execute($sourceItems);

$grouped = $newProduct('grouped', 'grouped', null)->setStockData($stockData(1))->setIgnoreLinksFlag(false);
$grouped->setProductLinks([
    $om->get(ProductLinkInterfaceFactory::class)->create()->setSku($grouped->getSku())
        ->setLinkType('associated')->setLinkedProductSku(COMMERCE_SKU . 'child')->setPosition(1),
]);
$products->save($grouped);

$bundle = $newProduct('bundle', 'bundle', null)->setStockData($stockData(1))
    ->setPriceType(0)->setPriceView(0)->setSkuType(0)->setWeightType(0)->setShipmentType(1);
$selection = $om->get(BundleLinkFactory::class)->create()->setSku(COMMERCE_SKU . 'child')
    ->setQty(1)->setIsDefault(true)->setPosition(1)->setCanChangeQuantity(0);
$option = $om->get(OptionInterfaceFactory::class)->create()->setTitle('Commerce Selection')->setSku($bundle->getSku())
    ->setType('select')->setRequired(true)->setPosition(1)->setProductLinks([$selection]);
$bundle->getExtensionAttributes()->setBundleProductOptions([$option]);
$products->save($bundle);

$reservation = $om->get(ReservationBuilderInterface::class)->setStockId($defaultStock)
    ->setSku(COMMERCE_SKU . 'reserved')->setQuantity(-5)
    ->setMetadata('{"event_type":"order_placed","object_type":"order","object_id":"commerce-fixture"}')->build();
$om->get(AppendReservationsInterface::class)->execute([$reservation]);

echo 'Seeded the commerce catalog, two websites, two warehouse sources, tax rate, and member tier.', PHP_EOL;
