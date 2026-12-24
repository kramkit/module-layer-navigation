<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\Content;

use KramKit\LayerNavigation\Model\Facet\ListingUrl;
use KramKit\LayerNavigation\Model\Presentation\CategoryScope;
use KramKit\LayerNavigation\Model\Presentation\CategoryTree;
use Magento\Catalog\Model\Layer;
use Magento\CatalogSearch\Model\Layer\Filter\Price;
use Magento\CatalogSearch\Model\ResourceModel\Fulltext\Collection;

final class ListingState
{
    public function __construct(
        private readonly CategoryTree $categories,
        private readonly ListingUrl $urls
    ) {
    }

    /** @return array<string, list<string>> */
    public function applied(Layer $layer): array
    {
        $applied = [];
        foreach ($layer->getState()->getFilters() as $item) {
            $filter = $item->getFilter();
            $code = $filter->getRequestVar();
            $value = $item->getValue();
            $values = $filter instanceof Price && is_array($value) ? [implode('-', $value)] : (array) $value;
            foreach ($values as $choice) {
                if (is_scalar($choice) && (string) $choice !== '') {
                    $applied[$code][(string) $choice] = (string) $choice;
                }
            }
        }
        $ids = $this->categoryIds($layer);
        if ($ids !== []) {
            $applied[CategoryScope::FIELD] = array_map('strval', $ids);
        }
        return array_map('array_values', $applied);
    }

    public function active(Layer $layer): array
    {
        $state = [];
        foreach ($layer->getState()->getFilters() as $item) {
            $state[] = [
                'code' => $item->getFilter()->getRequestVar(),
                'label' => (string) $item->getLabel(),
                'value' => $item->getValue(),
                'remove' => $item->getRemoveUrl(),
            ];
        }
        $ids = $this->categoryIds($layer);
        if ($ids === []) {
            return $state;
        }
        $labels = $this->labels($this->categories->items($layer->getCurrentCategory()));
        foreach ($ids as $id) {
            $remaining = array_diff($ids, [$id]);
            $state[] = [
                'code' => CategoryScope::FIELD,
                'label' => $labels[$id] ?? (string) $id,
                'value' => (string) $id,
                'remove' => $this->urls->refinement([
                    CategoryScope::FIELD => $remaining === [] ? null : implode(',', $remaining),
                ], true),
            ];
        }
        return $state;
    }

    private function categoryIds(Layer $layer): array
    {
        $collection = $layer->getProductCollection();
        if (!$collection instanceof Collection) {
            return [];
        }
        return $this->categories->scope($collection)?->selected ?? [];
    }

    private function labels(array $nodes): array
    {
        $labels = [];
        foreach ($nodes as $node) {
            $labels[$node['id']] = $node['label'];
            $labels += $this->labels($node['children']);
        }
        return $labels;
    }
}
