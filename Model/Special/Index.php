<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\Special;

use Magento\AdvancedSearch\Model\Adapter\DataMapper\AdditionalFieldsProviderInterface;
use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory;
use Magento\Framework\App\ResourceConnection;

final class Index implements AdditionalFieldsProviderInterface
{
    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly CollectionFactory $products,
        private readonly SalableQuantity $salable,
        private readonly SaleIndex $sales
    ) {
    }

    public function getFields(array $productIds, $storeId): array
    {
        if (!$productIds) {
            return [];
        }
        $db = $this->resource->getConnection();
        $fields = [];
        $reviews = $db->select()->from(
            ['r' => $this->resource->getTableName('review_entity_summary')],
            ['entity_pk_value', 'rating_summary']
        )->join(['t' => $this->resource->getTableName('review_entity')], 't.entity_id = r.entity_type', [])
            ->where('t.entity_code = ?', 'product')->where('r.store_id = ?', $storeId)
            ->where('r.entity_pk_value IN (?)', $productIds)->where('r.reviews_count > 0');
        foreach ($db->fetchPairs($reviews) as $id => $rating) {
            $fields[$id]['kramkit_rating'] = (int) $rating;
        }

        foreach ($this->sales->groups($productIds, (int) $storeId) as $id => $groups) {
            $fields[$id]['kramkit_sale_group'] = $groups;
        }
        $collection = $this->products->create()->setStoreId($storeId)
            ->addIdFilter($productIds)->addAttributeToSelect(['news_from_date', 'news_to_date']);
        $stock = $this->salable->stock((int) $storeId);
        foreach ($collection as $product) {
            if ($this->salable->exhausted($stock, (string) $product->getTypeId(), (string) $product->getSku())) {
                $fields[$product->getId()][SalableQuantity::FIELD] = true;
            }
            $from = $product->getData('news_from_date');
            $to = $product->getData('news_to_date');
            if ($from || $to) {
                $fields[$product->getId()]['kramkit_new_from'] = $from ? $this->day($from) : 0;
                $fields[$product->getId()]['kramkit_new_to'] = $to ? $this->day($to) : 99991231;
            }
        }
        return $fields;
    }

    private function day(string $date): int
    {
        return (int) str_replace('-', '', substr($date, 0, 10));
    }
}
