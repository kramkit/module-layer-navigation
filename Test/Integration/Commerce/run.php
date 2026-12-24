<?php

declare(strict_types=1);

use KramKit\LayerNavigation\Model\Range\ViewData;
use Magento\Catalog\Api\CategoryRepositoryInterface;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Model\Layer\Resolver;
use Magento\Customer\Model\Context as CustomerContext;
use Magento\Customer\Model\Session as CustomerSession;
use Magento\Framework\App\Http\Context;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Registry;
use Magento\InventorySalesApi\Api\Data\SalesChannelInterface;
use Magento\InventorySalesApi\Api\GetProductSalableQtyInterface;
use Magento\InventorySalesApi\Api\IsProductSalableInterface;
use Magento\InventorySalesApi\Api\StockResolverInterface;
use Magento\Store\Model\StoreManagerInterface;

require __DIR__ . '/bootstrap.php';

$all = ['backorder', 'bundle', 'entry', 'grouped', 'member', 'reserved', 'warehouse'];
$complex = ['bundle', 'grouped'];
$mainIn = ['bundle', 'entry', 'grouped', 'member'];
$warehouseIn = ['bundle', 'grouped', 'member', 'reserved', 'warehouse'];
$cases = [
    'main-catalog' => [false, 'EUR', false, false, [], $all, ['in' => 4, 'out' => 3], []],
    'warehouse-catalog' => [true, 'USD', false, false, [], $all, ['in' => 5, 'out' => 2], []],
    'main-in-stock' => [false, 'EUR', false, false, ['kk_stock' => 'in'], $mainIn],
    'main-out-of-stock' => [false, 'EUR', false, false, ['kk_stock' => 'out'], ['backorder', 'reserved', 'warehouse']],
    'warehouse-in-stock' => [true, 'USD', false, false, ['kk_stock' => 'in'], $warehouseIn],
    'warehouse-out-of-stock' => [true, 'USD', false, true, ['kk_stock' => 'out'], ['backorder', 'entry']],
    'guest-sale' => [false, 'EUR', false, false, ['kk_sale' => '1'], []],
    'member-sale' => [false, 'EUR', true, false, ['kk_sale' => '1'], ['member']],
    'member-catalog' => [true, 'USD', true, false, [], $all, ['in' => 5, 'out' => 2], ['1' => 1]],
    'guest-price-union' => [false, 'EUR', false, false, ['price' => '20-21|49-51'], ['entry']],
    'member-price-union' => [true, 'USD', true, false, ['price' => '20-21|49-51'], ['entry', 'member']],
    'base-indexed-price' => [true, 'USD', false, false, ['price' => '20-20'], ['entry']],
    'converted-price-as-base' => [true, 'USD', false, false, ['price' => '25-25'], []],
    'taxed-price-as-base' => [true, 'USD', false, false, ['price' => '30-30'], []],
    'grouped-and-bundle-price' => [true, 'USD', false, true, ['price' => '35-35'], $complex],
    'grouped-and-bundle-union' => [
        true, 'USD', false, true, ['price' => '20-21|35-36'], ['bundle', 'entry', 'grouped'],
    ],
    'price-composed-with-stock-and-sale' => [
        true, 'USD', true, true, ['price' => '20-21|49-51', 'kk_stock' => 'in', 'kk_sale' => '1'], ['member'],
    ],
];

if ($argc === 1) {
    commerceBootstrap('frontend');
    $failed = [];
    foreach (array_keys($cases) as $name) {
        passthru(escapeshellarg(PHP_BINARY) . ' -d memory_limit=1G ' . escapeshellarg(__FILE__) . ' '
            . escapeshellarg($name), $status);
        if ($status !== 0) {
            $failed[] = $name;
        }
    }
    if ($failed) {
        fwrite(STDERR, 'FAIL ' . count($failed) . ' of ' . count($cases) . ' commerce cases: '
            . implode(', ', $failed) . PHP_EOL);
        exit(1);
    }
    echo 'PASS ', count($cases), ' commerce navigation cases', PHP_EOL;
    exit;
}

$name = $argv[1];
if ($argc !== 2 || !isset($cases[$name])) {
    throw new RuntimeException('Pass one listed case name or omit the argument to run all cases.');
}
[$warehouse, $currency, $member, $search, $params, $expected] = $cases[$name];
$_SERVER['HTTP_HOST'] = 'local.magento2:8184';
$_SERVER['REQUEST_URI'] = $search ? '/catalogsearch/result/' : '/commerce-acceptance.html';
$_SERVER['REQUEST_METHOD'] = 'GET';

try {
    [$om, $db] = commerceBootstrap('frontend');
    $stores = $om->get(StoreManagerInterface::class);
    $store = $warehouse ? $stores->getStore(COMMERCE_CODE) : $stores->getDefaultStoreView();
    $stores->setCurrentStore($store);
    $store->setCurrentCurrencyCode($currency);
    $rate = $currency === 'USD' ? 1.25 : 1.0;
    same($currency, $store->getCurrentCurrencyCode(), 'Storefront currency');
    same($rate, (float) $store->getCurrentCurrencyRate(), 'Storefront currency rate');

    $memberQuery = 'SELECT customer_group_id FROM customer_group WHERE customer_group_code = ?';
    $group = $member ? (int) $db->fetchOne($memberQuery, 'Commerce Members') : 0;
    if ($member && !$group) {
        throw new RuntimeException('Missing Commerce Members customer group.');
    }
    $om->get(CustomerSession::class)->setCustomerGroupId($group);
    $context = $om->get(Context::class);
    $context->setValue(CustomerContext::CONTEXT_GROUP, $group, 0);
    $context->setValue(CustomerContext::CONTEXT_AUTH, $member, false);

    $categoryId = (int) $db->fetchOne(
        'SELECT c.entity_id FROM catalog_category_entity_varchar c'
            . ' JOIN eav_attribute a ON a.attribute_id = c.attribute_id'
            . ' WHERE c.store_id = 0 AND a.attribute_code = ? AND c.value = ?',
        ['url_key', 'commerce-acceptance']
    );
    if (!$categoryId) {
        throw new RuntimeException('Missing commerce fixture category. Run seed.php and reindex.');
    }
    $category = $om->get(CategoryRepositoryInterface::class)->get($categoryId, (int) $store->getId());
    $om->get(Registry::class)->register('current_category', $category);

    $request = $om->get(RequestInterface::class);
    $request->setRouteName($search ? 'catalogsearch' : 'catalog');
    $request->setControllerName($search ? 'result' : 'category');
    $request->setActionName($search ? 'index' : 'view');
    $request->setQueryValue(($search ? ['q' => 'Commerce Acceptance'] : []) + $params);
    if (!$search) {
        $request->setParam('id', $categoryId);
    }

    $resolver = $om->get(Resolver::class);
    $resolver->create($search ? Resolver::CATALOG_LAYER_SEARCH : Resolver::CATALOG_LAYER_CATEGORY);
    $layer = $resolver->get();
    $layer->setCurrentCategory($category);
    $filters = [];
    foreach ($om->get($search ? 'searchFilterList' : 'categoryFilterList')->getFilters($layer) as $filter) {
        $filters[$filter->getRequestVar()] = $filter;
        $filter->apply($request);
    }
    $layer->apply();
    $collection = $layer->getProductCollection();
    same(count($expected), (int) $collection->getSize(), 'Navigation result total');
    $actual = [];
    foreach ($collection as $product) {
        $actual[] = substr((string) $product->getSku(), strlen(COMMERCE_SKU));
    }
    sort($actual);
    same($expected, $actual, 'Navigation result SKUs');

    if (isset($cases[$name][6])) {
        foreach (['kk_stock' => $cases[$name][6], 'kk_sale' => $cases[$name][7]] as $key => $counts) {
            $actualCounts = [];
            foreach ($filters[$key]->getItems() as $item) {
                $actualCounts[$item->getValue()] = (int) $item->getCount();
            }
            same($counts, $actualCounts, $key . ' facet counts');
        }
    }

    $selected = [];
    foreach ($layer->getState()->getFilters() as $item) {
        $selected[$item->getFilter()->getRequestVar()] = $item->getValue();
    }
    foreach ($params as $key => $value) {
        if ($key !== 'price' || str_contains($value, '|')) {
            same($value, $selected[$key] ?? null, $key . ' active selection');
        }
    }

    if ($actual && isset($params['price']) && str_contains($params['price'], '|')) {
        $view = $om->get(ViewData::class)->build($filters['price'], $request);
        same($currency, $view['currency'], 'Range widget currency');
        same($rate, $view['rate'], 'Range widget conversion rate');
        same(
            $warehouse ? 'The price filter uses prices before tax.' : null,
            $view['price_tax_notice'],
            'Store-scoped range tax notice'
        );
        same($currency === 'USD' ? '25' : '20', $view['from'], 'Converted range lower input');
        same($currency === 'USD' ? '26.25' : '21', $view['to'], 'Converted range upper input');
        same($params['price'], $view['existing'], 'Canonical base intervals');
        same(2, count($view['remove']), 'Remove-range links');
        parse_str((string) parse_url($view['remove'][0]['url'], PHP_URL_QUERY), $removal);
        same(explode('|', $params['price'])[1], $removal['price'] ?? null, 'Other interval survives removal');
        foreach (array_diff_key($params, ['price' => null]) as $code => $value) {
            same($value, $removal[$code] ?? null, 'Removal preserves ' . $code);
        }
    }

    if (in_array($name, ['main-catalog', 'warehouse-catalog'], true)) {
        $entry = $om->get(ProductRepositoryInterface::class)->get(COMMERCE_SKU . 'entry', false, (int) $store->getId());
        $price = $entry->getPriceInfo()->getPrice('final_price')->getAmount()->getValue();
        same($warehouse ? 30.0 : 20.0, (float) $price, 'Displayed entry final price under store tax and currency');

        $stock = (int) $om->get(StockResolverInterface::class)->execute(
            SalesChannelInterface::TYPE_WEBSITE,
            $store->getWebsite()->getCode()
        )->getStockId();
        same($warehouse, $stock !== 1, 'Website-specific MSI stock');
        $quantity = $om->get(GetProductSalableQtyInterface::class);
        same($warehouse ? 5.0 : 0.0, $quantity->execute(COMMERCE_SKU . 'warehouse', $stock), 'Multi-source quantity');
        same($warehouse ? 8.0 : 0.0, $quantity->execute(COMMERCE_SKU . 'reserved', $stock), 'Stock-scoped reservation');
        if (!$warehouse) {
            same(
                true,
                $om->get(IsProductSalableInterface::class)->execute(COMMERCE_SKU . 'backorder', $stock),
                'Magento admits the enabled backorder'
            );
            same(0.0, $quantity->execute(COMMERCE_SKU . 'backorder', $stock), 'Backorder has zero salable quantity');
        }
    }

    echo 'PASS ', $name, PHP_EOL;
} catch (Throwable $exception) {
    fwrite(STDERR, 'FAIL ' . $name . ' ' . $exception->getMessage() . PHP_EOL);
    exit(1);
}
