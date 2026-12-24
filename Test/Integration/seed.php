<?php

declare(strict_types=1);

// Explicit, local-only fixture installer. Emits a JSON manifest on stdout.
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

    // Check the application origin using a read-only connection before Magento bootstrap.
    $pdo = new PDO(
        'mysql:host=127.0.0.1;port=13384;dbname=kramkit;charset=utf8mb4',
        (string) ($db['username'] ?? ''),
        (string) ($db['password'] ?? ''),
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );
    $prefix = (string) ($env['db']['table_prefix'] ?? '');
    if (!preg_match('/^[a-zA-Z0-9_]*$/D', $prefix)) {
        throw new RuntimeException('Unexpected table prefix.');
    }
    $urls = $pdo->query(
        "SELECT value FROM `{$prefix}core_config_data` WHERE path IN ('web/unsecure/base_url', 'web/secure/base_url')"
    )->fetchAll(PDO::FETCH_COLUMN);
    if (!$urls) {
        throw new RuntimeException('No configured application origin; refusing fixtures.');
    }
    foreach ($urls as $url) {
        if (parse_url((string) $url, PHP_URL_HOST) !== 'local.magento2') {
            throw new RuntimeException('Every configured base URL must use local.magento2.');
        }
    }
    unset($pdo);

    require $root . '/app/bootstrap.php';
    $bootstrap = \Magento\Framework\App\Bootstrap::create($root, $_SERVER);
    $om = $bootstrap->getObjectManager();
    $om->get(\Magento\Framework\App\State::class)->setAreaCode('adminhtml');
    $stores = $om->get(\Magento\Store\Model\StoreManagerInterface::class);
    $store = $stores->getDefaultStoreView();
    if (!$store) {
        throw new RuntimeException('A default storefront is required.');
    }
    $storeId = (int) $store->getId();
    $stores->setCurrentStore(0);
    $rootCategoryId = (int) $store->getRootCategoryId();
    $websiteIds = [(int) $store->getWebsiteId()];
    $luma = $stores->getStores(false, true)['luma'] ?? null;
    if ($luma !== null) {
        if (
            $luma->getBaseUrl() !== 'http://local.magento2:8185/'
            || (int) $luma->getRootCategoryId() !== $rootCategoryId
        ) {
            throw new RuntimeException('Unexpected local Luma site or catalog root.');
        }
        $websiteIds[] = (int) $luma->getWebsiteId();
        $websiteIds = array_values(array_unique($websiteIds));
    }
    $scopeConfig = $om->get(\Magento\Framework\App\Config\ScopeConfigInterface::class);
    foreach (['product', 'category'] as $entity) {
        if ($scopeConfig->getValue('catalog/seo/' . $entity . '_url_suffix', 'store', $storeId) !== '.html') {
            throw new RuntimeException('Fixture tests require .html product and category URL suffixes.');
        }
    }
    $marker = '[KramKit local smoke fixture v1]';
    $tones = ['Amber', 'Blue', 'Coral', 'Denim', 'Emerald', 'Fuchsia', 'Gold', 'Ivory', 'Jade', 'Khaki'];
    $colors = [
        '#ffbf00', '#2163d6', '#ff7f50', '#1560bd', '#50c878', '#cc0088', '#d4a017', '#fffff0', '#00a86b', '#c3b091'
    ];
    $matrix = [];
    foreach ($tones as $index => $tone) {
        foreach ($index < 2 ? ['Narrow', 'Wide'] : [$index % 2 === 0 ? 'Narrow' : 'Wide'] as $fit) {
            $slug = strtolower($tone . '-' . $fit);
            $matrix[] = ['sku' => 'kk-fixture-trail-' . $slug, 'name' => 'KramKit Trail ' . $tone . ' ' . $fit,
                'url_key' => 'kramkit-trail-' . $slug, 'tone' => $tone, 'fit' => $fit,
                'use' => array_merge(
                    $fit === 'Narrow' ? ['Running'] : [],
                    [$index % 2 === 0 ? 'Hiking' : 'Camping']
                )];
        }
    }

    $productRepository = $om->get(\Magento\Catalog\Api\ProductRepositoryInterface::class);
    $categoryRepository = $om->get(\Magento\Catalog\Api\CategoryRepositoryInterface::class);
    $eavConfig = $om->get(\Magento\Eav\Model\Config::class);
    // Preflight all ownership collisions before the first write.
    foreach (['kk_tone', 'kk_fit', 'kk_use', 'kk_length', 'kk_waterproof'] as $code) {
        $attribute = $eavConfig->getAttribute('catalog_product', $code);
        if ($attribute->getId() && $attribute->getNote() !== $marker) {
            throw new RuntimeException('Refusing to overwrite an unowned attribute: ' . $code);
        }
    }
    $categories = $om->create(\Magento\Catalog\Model\ResourceModel\Category\Collection::class)
        ->setStoreId(0)->addAttributeToSelect(['description', 'url_key', 'name'])
        ->addAttributeToFilter('url_key', 'kramkit-trail');
    if ($categories->getSize() > 1) {
        throw new RuntimeException('Multiple categories use the fixture URL key.');
    }
    $category = $categories->getFirstItem();
    if (
        $category->getId() && ($category->getDescription() !== $marker
        || (int) $category->getParentId() !== $rootCategoryId)
    ) {
        throw new RuntimeException('Refusing to overwrite an unowned category.');
    }
    foreach ($matrix as $row) {
        try {
            $existing = $productRepository->get($row['sku'], false, 0, true);
            if ($existing->getDescription() !== $marker) {
                throw new RuntimeException('Refusing to overwrite an unowned product: ' . $row['sku']);
            }
        } catch (\Magento\Framework\Exception\NoSuchEntityException $exception) {
            // This exact fixture SKU is free.
        }
    }
    $priceAttribute = $eavConfig->getAttribute('catalog_product', 'price');
    if (
        !$priceAttribute->getId() || $priceAttribute->getIsUserDefined()
        || $priceAttribute->getBackendType() !== 'decimal' || $priceAttribute->getFrontendInput() !== 'price'
    ) {
        throw new RuntimeException('Expected the native catalog price attribute.');
    }

    $setup = $om->create(\Magento\Eav\Setup\EavSetupFactory::class)->create([
        'setup' => $om->get(\Magento\Framework\Setup\ModuleDataSetupInterface::class),
    ]);
    $setId = (int) $setup->getDefaultAttributeSetId('catalog_product');
    $groupId = (int) $setup->getDefaultAttributeGroupId('catalog_product', $setId);
    if (!(int) $priceAttribute->getIsFilterableInSearch()) {
        $setup->updateAttribute('catalog_product', 'price', 'is_filterable_in_search', 1);
    }
    foreach (
        [
        'kk_length' => ['type' => 'decimal', 'input' => 'text', 'label' => 'Trail Length'],
        'kk_waterproof' => ['type' => 'int', 'input' => 'boolean', 'label' => 'Trail Waterproof',
            'source' => \Magento\Eav\Model\Entity\Attribute\Source\Boolean::class],
        ] as $code => $definition
    ) {
        if (!$eavConfig->getAttribute('catalog_product', $code)->getId()) {
            $setup->addAttribute('catalog_product', $code, $definition + [
                'required' => false, 'user_defined' => true, 'visible' => true, 'searchable' => false,
                'filterable' => 1, 'filterable_in_search' => 1, 'used_in_product_listing' => true,
                'global' => \Magento\Eav\Model\Entity\Attribute\ScopedAttributeInterface::SCOPE_GLOBAL,
                'note' => $marker,
            ]);
        }
        $setup->addAttributeToSet('catalog_product', $setId, $groupId, $code);
    }
    $eavConfig->clear();
    $options = [];
    foreach (
        ['kk_tone' => $tones, 'kk_fit' => ['Narrow', 'Wide'],
        'kk_use' => ['Running', 'Hiking', 'Camping']] as $code => $labels
    ) {
        $definition = [
            'type' => $code === 'kk_use' ? 'varchar' : 'int',
            'label' => ['kk_tone' => 'Trail Tone', 'kk_fit' => 'Trail Fit', 'kk_use' => 'Trail Use'][$code],
            'input' => $code === 'kk_use' ? 'multiselect' : 'select',
            'backend' => $code === 'kk_use' ? \Magento\Eav\Model\Entity\Attribute\Backend\ArrayBackend::class : null,
            'source' => \Magento\Eav\Model\Entity\Attribute\Source\Table::class,
            'required' => false, 'user_defined' => true, 'visible' => true, 'searchable' => false,
            'filterable' => 1, 'filterable_in_search' => 1, 'used_in_product_listing' => true,
            'global' => \Magento\Eav\Model\Entity\Attribute\ScopedAttributeInterface::SCOPE_GLOBAL,
            'note' => $marker,
        ];
        $attribute = $eavConfig->getAttribute('catalog_product', $code);
        if (!$attribute->getId()) {
            $setup->addAttribute('catalog_product', $code, $definition);
        }
        $setup->addAttributeToSet('catalog_product', $setId, $groupId, $code);
        $eavConfig->clear();
        $attribute = $eavConfig->getAttribute('catalog_product', $code);
        $known = [];
        foreach ($attribute->getSource()->getAllOptions(false) as $option) {
            $known[(string) $option['label']] = (string) $option['value'];
        }
        foreach ($labels as $position => $label) {
            if (!isset($known[$label])) {
                $setup->addAttributeOption(['attribute_id' => (int) $attribute->getId(),
                    'value' => ['new_option' => [$label]], 'order' => ['new_option' => $position]]);
            }
        }
        $eavConfig->clear();
        $attribute = $eavConfig->getAttribute('catalog_product', $code);
        foreach ($attribute->getSource()->getAllOptions(false) as $option) {
            if (in_array((string) $option['label'], $labels, true)) {
                $options[$code][(string) $option['label']] = (string) $option['value'];
            }
        }
    }

    $resource = $om->get(\Magento\Framework\App\ResourceConnection::class);
    $connection = $resource->getConnection();
    $swatchTable = $resource->getTableName('eav_attribute_option_swatch');
    $hasSwatches = $connection->isTableExists($swatchTable);
    if ($hasSwatches) {
        $attribute = $eavConfig->getAttribute('catalog_product', 'kk_tone');
        $additional = json_decode((string) $attribute->getAdditionalData(), true) ?: [];
        $additional['swatch_input_type'] = 'visual';
        $attribute->setAdditionalData(json_encode($additional))->save();
        foreach ($tones as $index => $tone) {
            $connection->insertOnDuplicate($swatchTable, [
                'option_id' => (int) $options['kk_tone'][$tone], 'store_id' => 0,
                'type' => 1, 'value' => $colors[$index],
            ], ['type', 'value']);
        }
    }

    if (!$category->getId()) {
        $category = $om->create(\Magento\Catalog\Model\Category::class);
        $category->setParentId($rootCategoryId);
        $category->setPath($categoryRepository->get($rootCategoryId, 0)->getPath());
    }
    $category->setStoreId(0)->setName('KramKit Trail')->setUrlKey('kramkit-trail')
        ->setDescription($marker)->setIsActive(true)->setIsAnchor(true)->setIncludeInMenu(true)
        ->setDisplayMode('PRODUCTS');
    $category = $categoryRepository->save($category);
    $parentPath = $categoryRepository->get($rootCategoryId, 0)->getPath();
    $expectedPath = $parentPath . '/' . $category->getId();
    if ($category->getPath() === $parentPath && $category->getDescription() === $marker) {
        // Some versions persist the parent path alone when creating categories via the repository.
        $category->setPath($expectedPath);
        $om->get(\Magento\Catalog\Model\ResourceModel\Category::class)->save($category);
    }
    if ($category->getPath() !== $expectedPath) {
        throw new RuntimeException('Unexpected category path. Check the fixture category before continuing.');
    }

    $moduleManager = $om->get(\Magento\Framework\Module\Manager::class);
    $manifestProducts = [];
    $summaryTable = $resource->getTableName('review_entity_summary');
    $reviewEntity = (int) $connection->fetchOne(
        $connection->select()->from($resource->getTableName('review_entity'), ['entity_id'])
            ->where('entity_code = ?', 'product')
    );
    foreach ($matrix as $position => $row) {
        $price = 20 + 10 * $position;
        $special = in_array($position, [0, 2, 5], true) ? $price - 5 : null;
        $length = 10.5 + $position;
        $waterproof = $position % 2 === 0;
        $new = in_array($position, [0, 1, 3], true);
        $rating = [100, 80, 79, 60, 59, 40, 20, 0, 85, 45, 30, 99][$position];
        try {
            $product = $productRepository->get($row['sku'], false, 0, true);
        } catch (\Magento\Framework\Exception\NoSuchEntityException $exception) {
            $product = $om->create(\Magento\Catalog\Model\Product::class);
        }
        $product->setStoreId(0)->setSku($row['sku'])->setName($row['name'])->setTypeId('simple')
            ->setAttributeSetId($setId)->setWebsiteIds($websiteIds)
            ->setStatus(1)->setVisibility(4)->setPrice($price)->setSpecialPrice($special)
            ->setNewsFromDate($new ? '2020-01-01' : '2000-01-01')
            ->setNewsToDate($new ? '2099-01-01' : '2001-01-01')
            ->setWeight(1)->setTaxClassId(0)
            ->setDescription($marker)->setShortDescription('Local layered navigation fixture.')
            ->setUrlKey($row['url_key'])->setCategoryIds([(int) $category->getId()])
            ->setData('kk_tone', $options['kk_tone'][$row['tone']])
            ->setData('kk_fit', $options['kk_fit'][$row['fit']])
            ->setData('kk_use', array_map(static fn (string $label): string => $options['kk_use'][$label], $row['use']))
            ->setData('kk_length', $length)
            ->setData('kk_waterproof', (int) $waterproof)
            ->setStockData(['use_config_manage_stock' => 0, 'manage_stock' => 1, 'qty' => 100, 'is_in_stock' => 1]);
        $saved = $productRepository->save($product);
        // Synthetic summaries belong exclusively to the guarded test SKUs. No customer reviews are created.
        foreach (array_filter([$store, $luma]) as $view) {
            $keys = [
                'entity_pk_value' => (int) $saved->getId(),
                'entity_type' => $reviewEntity,
                'store_id' => (int) $view->getId(),
            ];
            $where = [];
            foreach ($keys as $column => $value) {
                $where[$column . ' = ?'] = $value;
            }
            $connection->delete($summaryTable, $where);
            if ($rating > 0) {
                $connection->insert($summaryTable, $keys + ['rating_summary' => $rating, 'reviews_count' => 1]);
            }
        }
        if ($moduleManager->isEnabled('Magento_InventoryApi')) {
            $source = $om->create(\Magento\InventoryApi\Api\Data\SourceItemInterface::class);
            $source->setSourceCode('default');
            $source->setSku($row['sku']);
            $source->setQuantity(100);
            $source->setStatus(1);
            $om->get(\Magento\InventoryApi\Api\SourceItemsSaveInterface::class)->execute([$source]);
        }
        $manifestProducts[] = ['sku' => $row['sku'], 'name' => $row['name'],
            'url' => '/' . $row['url_key'] . '.html',
            'tone' => $row['tone'], 'fit' => $row['fit'], 'use' => $row['use'],
            'price' => $special ?? $price, 'new' => $new, 'sale' => $special !== null, 'rating' => $rating,
            'length' => $length, 'waterproof' => $waterproof];
    }
    echo json_encode([
        'version' => 1, 'origin' => 'http://local.magento2:8184',
        'category' => ['id' => (int) $category->getId(), 'url' => '/kramkit-trail.html'],
        'search' => ['url' => '/catalogsearch/result/', 'query' => 'KramKit Trail'],
        'attributes' => $options, 'swatches' => $hasSwatches, 'products' => $manifestProducts,
        'expected' => ['total' => 12, 'amber' => 2, 'blue' => 2, 'amber_or_blue' => 4, 'amber_or_blue_narrow' => 2],
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
} catch (Throwable $exception) {
    fwrite(STDERR, $exception->getMessage() . "\n");
    exit(1);
}
