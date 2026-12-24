<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Plugin\Brand;

use KramKit\LayerNavigation\Model\Brand\Context;
use KramKit\LayerNavigation\Model\Brand\ManualOrder;
use KramKit\LayerNavigation\Model\Brand\Settings;
use KramKit\LayerNavigation\Model\Brand\Sort;
use Magento\Catalog\Block\Product\ProductList\Toolbar as ProductToolbar;
use Magento\CatalogSearch\Model\ResourceModel\Fulltext\Collection;

final class Toolbar
{
    public function __construct(
        private readonly Context $brandContext,
        private readonly Settings $settings,
        private readonly Sort $sort
    ) {
    }

    public function beforeSetCollection(ProductToolbar $subject, $collection): array
    {
        $brand = $this->brandContext->brand();
        if ($brand) {
            $options = array_column($this->sort->toOptionArray(), 'label', 'value');
            if (!$collection instanceof Collection || ($brand['product_positions'] ?? []) === []) {
                unset($options[ManualOrder::OPTION]);
            }
            $default = $this->settings->sortMode();
            $subject->setAvailableOrders($options);
            $subject->setDefaultOrder(isset($options[$default]) ? $default : 'position');
            $subject->unsetData('_current_grid_order');
            $subject->unsetData('_current_grid_direction');
            $subject->setDefaultDirection($subject->getCurrentOrder() === 'created_at' ? 'desc' : 'asc');
        }
        return [$collection];
    }

    public function aroundSetCollection(ProductToolbar $subject, callable $proceed, $collection): ProductToolbar
    {
        $brand = $this->brandContext->brand();
        if (!$brand || !$collection instanceof Collection || $subject->getCurrentOrder() !== ManualOrder::OPTION) {
            return $proceed($collection);
        }
        if (!$collection->getFlag(ManualOrder::CRITERION)) {
            $collection->addFieldToFilter(ManualOrder::CRITERION, new ManualOrder($brand['product_positions']));
            $collection->setFlag(ManualOrder::CRITERION, true);
        }
        // The adapter adds the indexed ranking. Magento keeps only its own known fallback sort fields.
        $subject->setData('_current_grid_order', 'position');
        $subject->setData('_current_grid_direction', 'asc');
        try {
            return $proceed($collection);
        } finally {
            $subject->setData('_current_grid_order', ManualOrder::OPTION);
        }
    }

    public function afterSetCollection(ProductToolbar $subject, ProductToolbar $result): ProductToolbar
    {
        $collection = $subject->getCollection();
        if ($this->brandContext->brand() && $collection instanceof Collection) {
            $collection->setOrder('entity_id', 'ASC');
        }
        return $result;
    }

    public function afterGetCurrentDirection(ProductToolbar $subject, string $direction): string
    {
        if (!$this->brandContext->brand()) {
            return $direction;
        }
        $fixed = ['is_out_of_stock', ManualOrder::OPTION];
        return in_array($subject->getCurrentOrder(), $fixed, true) ? 'asc' : $direction;
    }
}
