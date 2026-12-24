<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Plugin\Range;

use KramKit\LayerNavigation\Model\Range\Bounds;
use KramKit\LayerNavigation\Model\Range\Config;
use KramKit\LayerNavigation\Model\Range\Labels;
use KramKit\LayerNavigation\Model\Range\PriceUnion;
use Magento\Catalog\Model\Layer\Filter\ItemFactory;
use Magento\CatalogSearch\Model\Layer\Filter\Price as PriceFilter;
use Magento\CatalogSearch\Model\ResourceModel\Fulltext\Collection;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\RequestInterface;

final class Price
{
    public function __construct(
        private readonly Config $config,
        private readonly ItemFactory $items,
        private readonly Labels $labels
    ) {
    }

    public function aroundApply(PriceFilter $filter, callable $proceed, RequestInterface $request): PriceFilter
    {
        $settings = $this->config->settings($filter);
        if (!$request instanceof Http || $settings === null) {
            return $proceed($request);
        }
        $key = $filter->getRequestVar();
        $raw = $request->getParam($key);
        if (!is_string($raw) || strlen($raw) > 512) {
            return $filter;
        }
        if ($this->config->multiPrice() && strpbrk($raw, '|,') !== false) {
            $intervals = PriceUnion::parse($raw);
            if (!$intervals) {
                return $filter;
            }
            $this->applyExact($filter, $intervals, $settings);
            return $filter;
        }
        $entries = explode(',', $raw);
        $primary = Bounds::parse(array_shift($entries), false);
        if ($primary === null) {
            return $filter;
        }
        if ($primary->to === '0' || ($primary->to !== null && preg_match('/\.[0-9]{3,}$/D', $primary->to))) {
            // Native price filters subtract a fixed delta and drop zero upper bounds.
            $this->applyExact($filter, [$primary], $settings);
            return $filter;
        }

        $intervals = [$primary->value()];
        foreach ($entries as $entry) {
            $prior = Bounds::parse($entry, false);
            if ($prior !== null) {
                $intervals[] = $prior->value();
            }
        }
        $request->setParam($key, implode(',', $intervals));

        $result = $proceed($request);
        if ($settings['unit'] !== '' || $settings['hide_zero_fraction']) {
            foreach ($filter->getLayer()->getState()->getFilters() as $item) {
                if ($item->getFilter() === $filter) {
                    $item->setLabel($this->label($filter, $primary, $settings));
                }
            }
        }
        return $result;
    }

    /** @param list<Bounds> $intervals */
    private function applyExact(PriceFilter $filter, array $intervals, array $settings): void
    {
        $layer = $filter->getLayer();
        $collection = $layer->getProductCollection();
        if (!$collection instanceof Collection) {
            return;
        }
        $value = implode('|', array_map(static fn (Bounds $bounds): string => $bounds->value(), $intervals));
        $collection->addFieldToFilter(PriceUnion::FIELD, $value);
        $labels = array_map(fn (Bounds $bounds): string => $this->label($filter, $bounds, $settings), $intervals);
        $layer->getState()->addFilter(
            $this->items->create()->setFilter($filter)->setValue($value)
                ->setLabel(implode(' ' . __('or') . ' ', $labels))
        );
    }

    private function label(PriceFilter $filter, Bounds $bounds, array $settings): string
    {
        $rate = (float) $filter->getCurrencyRate();
        $display = new Bounds(
            $bounds->from === null ? null : Bounds::format((float) $bounds->from * $rate),
            $bounds->to === null ? null : Bounds::format((float) $bounds->to * $rate)
        );
        return $this->labels->range($display, $settings, true);
    }

    public function afterGetItemsCount(PriceFilter $filter, int $count): int
    {
        $settings = $this->config->settings($filter);
        if ($count > 0 || $settings === null || $settings['mode'] === 'intervals') {
            return $count;
        }

        return $filter->getLayer()->getProductCollection()->getSize() > 0 ? 1 : 0;
    }
}
