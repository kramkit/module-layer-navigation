<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Plugin\Facet;

use KramKit\LayerNavigation\Model\Facet\FacetCounts;
use KramKit\LayerNavigation\Model\Facet\Selection;
use Magento\Framework\Api\Search\SearchCriteriaInterface;
use Magento\Search\Api\SearchInterface;

final class SearchCriteria
{
    public function __construct(private readonly FacetCounts $facetCounts)
    {
    }

    public function beforeSearch(SearchInterface $subject, SearchCriteriaInterface $criteria): ?array
    {
        $groups = $criteria->getFilterGroups();
        $selections = [];
        foreach ($groups as $index => $group) {
            $filters = $group->getFilters();
            $hasSelection = false;
            foreach ($filters as $filterIndex => $filter) {
                $selection = $filter->getValue();
                if ($selection instanceof Selection) {
                    $filters[$filterIndex] = (clone $filter)->setValue($selection->values());
                    $selections[$filter->getField()] = $selection;
                    $hasSelection = true;
                }
            }
            if ($hasSelection) {
                $groups[$index] = (clone $group)->setFilters($filters);
            }
        }

        if ($selections === []) {
            return null;
        }

        // Magento receives plain option ID arrays. Keep the originating collection attached only
        // until its full native criteria, including category, search term, and price, is assembled.
        $criteria = (clone $criteria)->setFilterGroups($groups);
        foreach ($selections as $field => $selection) {
            $this->facetCounts->remember($selection->collection, $field, $criteria);
        }
        return [$criteria];
    }
}
