<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\Special;

use KramKit\LayerNavigation\Model\Variant\Attributes;
use Magento\Catalog\Model\Indexer\Product\Price\DimensionCollectionFactory;
use Magento\Catalog\Model\Indexer\Product\Price\PriceTableResolver;
use Magento\Framework\App\ResourceConnection;
use Magento\InventorySalesApi\Api\AreProductsSalableInterface;
use Magento\InventorySalesApi\Api\Data\SalesChannelInterface;
use Magento\InventorySalesApi\Api\StockResolverInterface;
use Magento\Store\Model\Indexer\WebsiteDimensionProvider;
use Magento\Store\Model\StoreManagerInterface;

final class SaleIndex
{
    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly PriceTableResolver $tables,
        private readonly DimensionCollectionFactory $dimensions,
        private readonly StoreManagerInterface $stores,
        private readonly Attributes $attributes,
        private readonly StockResolverInterface $stocks,
        private readonly AreProductsSalableInterface $salability
    ) {
    }

    public function groups(array $products, int $storeId): array
    {
        $store = $this->stores->getStore($storeId);
        $website = (int) $store->getWebsiteId();
        $parents = [];
        foreach ($this->attributes->links($products) as $link) {
            $parents[(int) $link['child']][(int) $link['parent']] = true;
        }
        $ids = array_values(array_unique([...$products, ...array_keys($parents)]));
        $connection = $this->resource->getConnection();
        $queries = [];
        foreach ($this->dimensions->create() as $dimensions) {
            $site = $dimensions[WebsiteDimensionProvider::DIMENSION_NAME] ?? null;
            if ($site !== null && (int) $site->getValue() !== $website) {
                continue;
            }
            $table = $this->tables->resolve('catalog_product_index_price', $dimensions);
            $queries[$table] = $connection->select()->from($table, ['entity_id', 'customer_group_id'])
                ->where('website_id = ?', $website)->where('entity_id IN (?)', $ids)
                ->where('final_price < price');
        }
        $rows = $queries === [] ? [] : $connection->fetchAll($connection->select()->union(array_values($queries)));
        $discountedChildren = [];
        foreach ($rows as $row) {
            if (isset($parents[(int) $row['entity_id']])) {
                $discountedChildren[(int) $row['entity_id']] = true;
            }
        }
        $available = [];
        if ($discountedChildren !== []) {
            $skuIds = $connection->fetchPairs($connection->select()->from(
                $this->resource->getTableName('catalog_product_entity'),
                ['sku', 'entity_id']
            )->where('entity_id IN (?)', array_keys($discountedChildren)));
            $stock = $this->stocks->execute(SalesChannelInterface::TYPE_WEBSITE, $store->getWebsite()->getCode());
            foreach (array_chunk(array_keys($skuIds), 500) as $skus) {
                foreach ($this->salability->execute(array_map('strval', $skus), (int) $stock->getStockId()) as $item) {
                    if ($item->isSalable()) {
                        $available[(int) $skuIds[$item->getSku()]] = true;
                    }
                }
            }
        }
        return self::map($rows, $products, $parents, $available);
    }

    public static function map(array $rows, array $products, array $parents, array $available): array
    {
        $batch = array_fill_keys($products, true);
        $groups = [];
        foreach ($rows as $row) {
            $id = (int) $row['entity_id'];
            $group = (int) $row['customer_group_id'];
            if (isset($batch[$id])) {
                $groups[$id][$group] = true;
            }
            if (isset($available[$id])) {
                foreach ($parents[$id] ?? [] as $parent => $_) {
                    $groups[$parent][$group] = true;
                }
            }
        }
        return array_map('array_keys', $groups);
    }
}
