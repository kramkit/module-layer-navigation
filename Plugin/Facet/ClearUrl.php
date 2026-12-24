<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Plugin\Facet;

use KramKit\LayerNavigation\Model\Facet\ListingUrl;
use KramKit\LayerNavigation\Model\Facet\Selection;
use Magento\LayeredNavigation\Block\Navigation\State;

final class ClearUrl
{
    public function __construct(private readonly ListingUrl $url)
    {
    }

    public function aroundGetClearUrl(State $subject, callable $proceed): string
    {
        $query = [];
        $hasSelection = false;
        foreach ($subject->getActiveFilters() as $item) {
            $filter = $item->getFilter();
            $query[$filter->getRequestVar()] = $filter->getCleanValue();
            $hasSelection = $hasSelection || $item->getData(Selection::ITEM_SELECTION) instanceof Selection;
        }

        return $hasSelection ? $this->url->get($query, true) : $proceed();
    }
}
