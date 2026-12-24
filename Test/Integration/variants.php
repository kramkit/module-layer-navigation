<?php

/**
 * Install the isolated configurable fixture after Test/Integration/seed.php.
 * Capture stdout as JSON, then run bin/magento indexer:reindex and clear the local FPC.
 */

declare(strict_types=1);

use Magento\Catalog\Api\CategoryRepositoryInterface;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Model\Category;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\Product\Attribute\Source\Status;
use Magento\Catalog\Model\Product\Type;
use Magento\Catalog\Model\Product\Visibility;
use Magento\Catalog\Model\ResourceModel\Category as CategoryResource;
use Magento\Catalog\Model\ResourceModel\Category\Collection as CategoryCollection;
use Magento\ConfigurableProduct\Helper\Product\Options\Factory as ConfigurableOptionsFactory;
use Magento\ConfigurableProduct\Model\Product\Type\Configurable;
use Magento\Eav\Model\Config as EavConfig;
use Magento\Framework\App\Bootstrap;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\State;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Module\Manager as ModuleManager;
use Magento\Framework\UrlInterface;
use Magento\InventoryApi\Api\Data\SourceItemInterface;
use Magento\InventoryApi\Api\SourceItemsSaveInterface;
use Magento\InventoryCatalogApi\Api\DefaultStockProviderInterface;
use Magento\InventorySalesApi\Api\Data\SalesChannelInterface;
use Magento\InventorySalesApi\Api\StockResolverInterface;
use Magento\Store\Model\StoreManagerInterface;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
if (getenv('KRAMKIT_TEST_FIXTURES') !== 'local.magento2') {
    fwrite(STDERR, "Requires CLI and KRAMKIT_TEST_FIXTURES=local.magento2.\n");
    exit(1);
}

try {
    $root = realpath($argv[1] ?? '');
    if (!$root || !is_file($root . '/app/etc/env.php') || !is_file($root . '/app/bootstrap.php')) {
        throw new RuntimeException('Pass the local Magento root as the first argument.');
    }
    $env = require $root . '/app/etc/env.php';
    $db = $env['db']['connection']['default'] ?? [];
    $host = (string) ($db['host'] ?? '');
    $port = (string) ($db['port'] ?? '');
    $localDatabase = ($host === '127.0.0.1:13384' && ($port === '' || $port === '13384'))
        || ($host === '127.0.0.1' && $port === '13384');
    if (($db['dbname'] ?? '') !== 'kramkit' || !$localDatabase) {
        throw new RuntimeException('Refusing fixtures: expected database kramkit at 127.0.0.1:13384.');
    }

    $origins = ['base' => 'http://local.magento2:8184/', 'luma' => 'http://local.magento2:8185/'];
    $prefix = (string) ($env['db']['table_prefix'] ?? '');
    if (!preg_match('/^[a-zA-Z0-9_]*$/D', $prefix)) {
        throw new RuntimeException('Unexpected table prefix.');
    }
    $pdo = new PDO(
        'mysql:host=127.0.0.1;port=13384;dbname=kramkit;charset=utf8mb4',
        (string) ($db['username'] ?? ''),
        (string) ($db['password'] ?? ''),
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );
    $baseUrls = $pdo->query(
        "SELECT value FROM `{$prefix}core_config_data` WHERE path IN ('web/unsecure/base_url', 'web/secure/base_url')"
    )->fetchAll(PDO::FETCH_COLUMN);
    $allowedBaseUrls = array_merge($origins, [
        'https://local.magento2:8184/',
        'https://local.magento2:8185/',
    ]);
    if (!$baseUrls || array_diff($baseUrls, $allowedBaseUrls)) {
        throw new RuntimeException('Every configured base URL must use local.magento2 on port 8184 or 8185.');
    }
    unset($pdo);

    require $root . '/app/bootstrap.php';
    $om = Bootstrap::create($root, $_SERVER)->getObjectManager();
    $om->get(State::class)->setAreaCode('adminhtml');
    $stores = $om->get(StoreManagerInterface::class);
    $scopeConfig = $om->get(ScopeConfigInterface::class);
    $rootCategoryId = null;
    $websiteIds = [];
    $storeViews = $stores->getStores(false, true);
    foreach (['base' => 'default', 'luma' => 'luma'] as $websiteCode => $storeCode) {
        $store = $storeViews[$storeCode] ?? null;
        if (
            !$store || !$store->isActive() || $store->getWebsite()->getCode() !== $websiteCode
            || $store->getBaseUrl(UrlInterface::URL_TYPE_LINK, false) !== $origins[$websiteCode]
        ) {
            throw new RuntimeException('Unexpected storefront for local website ' . $websiteCode . '.');
        }
        $rootCategoryId ??= (int) $store->getRootCategoryId();
        if ($rootCategoryId < 2 || (int) $store->getRootCategoryId() !== $rootCategoryId) {
            throw new RuntimeException('Both storefronts must share the same catalog root.');
        }
        foreach (['product', 'category'] as $entity) {
            $suffix = $scopeConfig->getValue('catalog/seo/' . $entity . '_url_suffix', 'store', $store->getId());
            if ($suffix !== '.html') {
                throw new RuntimeException('Fixture tests require .html product and category URL suffixes.');
            }
        }
        $websiteIds[] = (int) $store->getWebsiteId();
    }
    $stores->setCurrentStore(0);

    $hasInventory = $om->get(ModuleManager::class)->isEnabled('Magento_InventoryApi');
    if ($hasInventory) {
        $stockResolver = $om->get(StockResolverInterface::class);
        $defaultStockId = $om->get(DefaultStockProviderInterface::class)->getId();
        foreach (array_keys($origins) as $websiteCode) {
            $stock = $stockResolver->execute(SalesChannelInterface::TYPE_WEBSITE, $websiteCode);
            if ($stock->getStockId() !== $defaultStockId) {
                throw new RuntimeException('The two fixture websites must use the default stock.');
            }
        }
    }

    $marker = '[Local configurable fixture v1]';
    $owned = [$marker, '[KramKit local configurable fixture v1]'];
    $seedMarker = '[KramKit local smoke fixture v1]';
    $urlKey = 'kkvariantmatrix';
    $searchTerm = 'Kkvariantmatrix';
    $matrix = [
        'Diagonal' => [
            ['tone' => 'Amber', 'fit' => 'Narrow', 'salable' => true],
            ['tone' => 'Blue', 'fit' => 'Wide', 'salable' => true],
            ['tone' => 'Coral', 'fit' => 'Wide', 'salable' => false],
            ['tone' => 'Fuchsia', 'fit' => 'Narrow', 'salable' => false],
        ],
        'Bridge' => [
            ['tone' => 'Blue', 'fit' => 'Narrow', 'salable' => true],
            ['tone' => 'Coral', 'fit' => 'Narrow', 'salable' => true],
            ['tone' => 'Amber', 'fit' => 'Wide', 'salable' => false],
        ],
    ];
    $attributeCodes = ['tone' => 'kk_tone', 'fit' => 'kk_fit'];
    $eavConfig = $om->get(EavConfig::class);
    $setId = (int) $eavConfig->getEntityType(Product::ENTITY)->getDefaultAttributeSetId();
    $configurable = $om->get(Configurable::class);
    $attributes = $options = [];
    foreach ($attributeCodes as $code) {
        $attribute = $eavConfig->getAttribute(Product::ENTITY, $code);
        if (
            !$attribute->getId() || $attribute->getNote() !== $seedMarker
            || $attribute->getFrontendInput() !== 'select' || !$configurable->canUseAttribute($attribute)
        ) {
            throw new RuntimeException('Run the local smoke seed before installing variants. Expected ' . $code . '.');
        }
        $attributes[$code] = $attribute;
        foreach ($attribute->getSource()->getAllOptions(false) as $option) {
            $options[$code][(string) $option['label']] = (string) $option['value'];
        }
    }

    $productRepository = $om->get(ProductRepositoryInterface::class);
    $categoryRepository = $om->get(CategoryRepositoryInterface::class);
    $categories = $om->create(CategoryCollection::class)
        ->setStoreId(0)->addAttributeToSelect(['description', 'url_key'])
        ->addAttributeToFilter('url_key', $urlKey);
    if ($categories->getSize() > 1) {
        throw new RuntimeException('Multiple categories use the configurable fixture URL key.');
    }
    $category = $categories->getFirstItem();
    if (
        $category->getId()
        && (!in_array($category->getDescription(), $owned, true) || (int) $category->getParentId() !== $rootCategoryId)
    ) {
        throw new RuntimeException('Refusing to overwrite an unowned category.');
    }
    $parentPath = $categoryRepository->get($rootCategoryId, 0)->getPath();
    $allowedPaths = [$parentPath, $parentPath . '/' . $category->getId()];
    if ($category->getId() && !in_array($category->getPath(), $allowedPaths, true)) {
        throw new RuntimeException('Unexpected configurable fixture category path.');
    }

    $products = [];
    foreach ($matrix as $label => $variants) {
        $parentSku = $urlKey . '-' . strtolower($label);
        $products[$parentSku] = ['type' => Configurable::TYPE_CODE];
        foreach ($variants as $index => $variant) {
            $sku = $parentSku . '-' . strtolower($variant['tone'] . '-' . $variant['fit']);
            $matrix[$label][$index]['sku'] = $sku;
            $products[$sku] = ['type' => Type::TYPE_SIMPLE];
            foreach ($attributeCodes as $field => $code) {
                if (empty($options[$code][$variant[$field]])) {
                    throw new RuntimeException('Missing fixture option ' . $code . '/' . $variant[$field] . '.');
                }
            }
        }
    }
    // Preflight ownership for every target before creating or updating any fixture.
    foreach ($products as $sku => $definition) {
        try {
            $existing = $productRepository->get($sku, false, 0, true);
            if (
                !in_array($existing->getDescription(), $owned, true)
                || $existing->getTypeId() !== $definition['type']
            ) {
                throw new RuntimeException('Refusing to overwrite an unowned product: ' . $sku);
            }
            $products[$sku]['product'] = $existing;
        } catch (NoSuchEntityException $exception) {
            $products[$sku]['product'] = $om->create(Product::class);
        }
    }

    if (!$category->getId()) {
        $category = $om->create(Category::class)->setParentId($rootCategoryId)->setPath($parentPath);
    }
    $category->setStoreId(0)->setName('Variant Matrix')->setUrlKey($urlKey)
        ->setDescription($marker)->setIsActive(true)->setIsAnchor(true)->setIncludeInMenu(false)
        ->setDisplayMode('PRODUCTS');
    $category = $categoryRepository->save($category);
    $expectedPath = $parentPath . '/' . $category->getId();
    if ($category->getPath() === $parentPath) {
        // Some local versions persist the parent path alone on category creation.
        $category->setPath($expectedPath);
        $om->get(CategoryResource::class)->save($category);
    }
    if ($category->getPath() !== $expectedPath) {
        throw new RuntimeException('Unexpected category path. Check the fixture category before continuing.');
    }

    $productDefaults = static function (
        Product $product,
        string $sku,
        string $label
    ) use (
        $setId,
        $websiteIds,
        $marker
    ): Product {
        return $product->setStoreId(0)->setSku($sku)->setName($label)->setUrlKey($sku)
            ->setAttributeSetId($setId)->setWebsiteIds($websiteIds)
            ->setStatus(Status::STATUS_ENABLED)->setTaxClassId(0)
            ->setDescription($marker)->setShortDescription($marker);
    };
    $stockData = static fn (bool $salable, int $qty): array => [
        'use_config_manage_stock' => 0,
        'manage_stock' => 1,
        'use_config_backorders' => 0,
        'backorders' => 0,
        'qty' => $qty,
        'is_in_stock' => (int) $salable,
    ];
    $sourceItems = $manifestProducts = [];
    $optionsFactory = $om->get(ConfigurableOptionsFactory::class);
    foreach ($matrix as $label => $variants) {
        $sku = $urlKey . '-' . strtolower($label);
        $name = $searchTerm . ' ' . $label;
        $associatedIds = $values = [];
        foreach ($variants as $variant) {
            $childSku = $variant['sku'];
            $child = $productDefaults(
                $products[$childSku]['product'],
                $childSku,
                $name . ' ' . $variant['tone'] . ' ' . $variant['fit']
            );
            $qty = $variant['salable'] ? 100 : 0;
            $child->setTypeId(Type::TYPE_SIMPLE)->setVisibility(Visibility::VISIBILITY_NOT_VISIBLE)
                ->setPrice(20)->setWeight(1)->setCategoryIds([])->setStockData($stockData($variant['salable'], $qty));
            foreach ($attributeCodes as $field => $code) {
                $value = $options[$code][$variant[$field]];
                $child->setData($code, $value);
                $values[$code][$value] = ['value_index' => $value];
            }
            $associatedIds[] = (int) $productRepository->save($child)->getId();
            if ($hasInventory) {
                $item = $om->create(SourceItemInterface::class);
                $item->setSourceCode('default');
                $item->setSku($childSku);
                $item->setQuantity($qty);
                $item->setStatus(
                    $variant['salable']
                        ? SourceItemInterface::STATUS_IN_STOCK
                        : SourceItemInterface::STATUS_OUT_OF_STOCK
                );
                $sourceItems[] = $item;
            }
        }

        $parent = $productDefaults($products[$sku]['product'], $sku, $name);
        $parent->setTypeId(Configurable::TYPE_CODE)->setVisibility(Visibility::VISIBILITY_BOTH)
            ->setPrice(0)->setCategoryIds([(int) $category->getId()])->setStockData($stockData(true, 0));
        $optionData = [];
        foreach ($attributes as $code => $attribute) {
            $optionData[] = [
                'attribute_id' => $attribute->getId(),
                'code' => $code,
                'label' => $attribute->getStoreLabel(),
                'position' => count($optionData),
                'values' => array_values($values[$code]),
            ];
        }
        $extension = $parent->getExtensionAttributes();
        $extension->setConfigurableProductOptions($optionsFactory->create($optionData));
        $extension->setConfigurableProductLinks($associatedIds);
        $parent->setExtensionAttributes($extension);
        $saved = $productRepository->save($parent);
        $actualIds = array_map('intval', $saved->getExtensionAttributes()->getConfigurableProductLinks() ?? []);
        sort($actualIds);
        sort($associatedIds);
        if ($actualIds !== $associatedIds) {
            throw new RuntimeException('Unexpected child assignments for fixture ' . $sku . '.');
        }
        $manifestProducts[] = ['sku' => $sku, 'name' => $name, 'url' => '/' . $sku . '.html', 'variants' => $variants];
    }
    if ($sourceItems) {
        $om->get(SourceItemsSaveInterface::class)->execute($sourceItems);
    }

    echo json_encode([
        'version' => 1,
        'origins' => array_map(static fn (string $origin): string => rtrim($origin, '/'), $origins),
        'category' => ['id' => (int) $category->getId(), 'url' => '/' . $urlKey . '.html'],
        'search' => ['url' => '/catalogsearch/result/', 'query' => $searchTerm],
        'attributes' => $options,
        'products' => $manifestProducts,
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
} catch (Throwable $exception) {
    fwrite(STDERR, $exception->getMessage() . "\n");
    exit(1);
}
