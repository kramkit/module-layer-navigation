<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Plugin\Range;

use KramKit\LayerNavigation\Model\Range\Bounds;
use KramKit\LayerNavigation\Model\Range\Config;
use KramKit\LayerNavigation\Model\Range\Labels;
use Magento\Catalog\Model\Layer\Filter\ItemFactory;
use Magento\CatalogSearch\Model\Layer\Filter\Decimal as DecimalFilter;
use Magento\Framework\App\RequestInterface;

final class Decimal
{
    public function __construct(
        private readonly Config $config,
        private readonly ItemFactory $items,
        private readonly Labels $labels
    ) {
    }

    public function aroundApply(DecimalFilter $filter, callable $proceed, RequestInterface $request): DecimalFilter
    {
        $settings = $this->config->settings($filter);
        if ($settings === null) {
            return $proceed($request);
        }
        $code = $filter->getRequestVar();
        $bounds = Bounds::parse($request->getParam($code), true);
        if ($bounds === null) {
            return $filter;
        }

        $layer = $filter->getLayer();
        $collection = $layer->getProductCollection();
        foreach (['from' => $bounds->from, 'to' => $bounds->to] as $endpoint => $value) {
            if ($value !== null) {
                $collection->addFieldToFilter($code . '.' . $endpoint, $value);
            }
        }
        $layer->getState()->addFilter(
            $this->items->create()->setFilter($filter)->setValue($bounds->value())
                ->setLabel($this->labels->range($bounds, $settings))
        );

        return $filter;
    }

    public function afterGetItemsCount(DecimalFilter $filter, int $count): int
    {
        $settings = $this->config->settings($filter);
        if ($count > 0 || $settings === null || $settings['mode'] === 'intervals') {
            return $count;
        }

        return $filter->getLayer()->getProductCollection()->getSize() > 0 ? 1 : 0;
    }
}
