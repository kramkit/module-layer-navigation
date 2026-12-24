<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\Variant;

use Magento\AdvancedSearch\Model\Adapter\DataMapper\AdditionalFieldsProviderInterface;
use Magento\Catalog\Model\Product\Attribute\Source\Status;
use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory;
use Magento\InventorySalesApi\Api\AreProductsSalableInterface;
use Magento\InventorySalesApi\Api\Data\SalesChannelInterface;
use Magento\InventorySalesApi\Api\StockResolverInterface;
use Magento\Store\Model\StoreManagerInterface;

final class IndexData implements AdditionalFieldsProviderInterface
{
    public function __construct(
        private readonly Attributes $attributes,
        private readonly CollectionFactory $products,
        private readonly StoreManagerInterface $stores,
        private readonly StockResolverInterface $stocks,
        private readonly AreProductsSalableInterface $availability
    ) {
    }

    public function getFields(array $productIds, $storeId): array
    {
        if (!$productIds) {
            return [];
        }
        $parents = $codes = $result = [];
        foreach ($this->attributes->links($productIds) as $link) {
            $parent = (int) $link['parent'];
            $code = $link['code'];
            $codes[$code] = true;
            $parents[$link['child']][$parent][$code] = true;
            $result[$parent][Mapping::ATTRIBUTES][$code] = (int) $link['attr_id'];
        }
        if (!$parents) {
            return [];
        }
        $store = $this->stores->getStore($storeId);
        $stock = $this->stocks->execute(SalesChannelInterface::TYPE_WEBSITE, $store->getWebsite()->getCode());
        foreach (array_chunk(array_keys($parents), 500) as $batch) {
            $children = $this->products->create()->setStoreId($storeId)
                ->addWebsiteFilter((int) $store->getWebsiteId())
                ->addIdFilter($batch)
                ->addAttributeToFilter('status', Status::STATUS_ENABLED)
                ->addAttributeToSelect(array_keys($codes));
            $skus = $children->getColumnValues('sku');
            if (!$skus) {
                continue;
            }
            $available = [];
            foreach ($this->availability->execute($skus, (int) $stock->getStockId()) as $item) {
                $available[$item->getSku()] = $item->isSalable();
            }
            foreach ($children as $child) {
                if (empty($available[$child->getSku()])) {
                    continue;
                }
                foreach ($parents[$child->getId()] as $parent => $axes) {
                    $variant = [];
                    foreach ($axes as $code => $_) {
                        $id = (int) $child->getData($code);
                        if ($id > 0) {
                            $variant[$code] = $id;
                        }
                    }
                    if (count($variant) === count($axes)) {
                        $result[$parent][Mapping::VARIANTS][] = $variant;
                    }
                }
            }
        }
        foreach ($result as &$fields) {
            $fields[Mapping::ATTRIBUTES] = array_values($fields[Mapping::ATTRIBUTES]);
        }
        return $result;
    }
}
