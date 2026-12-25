<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Plugin\Brand;

use KramKit\LayerNavigation\Model\Brand\Context;
use Magento\LayeredNavigation\Block\Navigation;
use Magento\LayeredNavigation\Block\Navigation\State;

final class FixedFilter
{
    public function __construct(private readonly Context $brandContext)
    {
    }

    public function afterGetFilters(Navigation $subject, array $filters): array
    {
        $code = $this->brandContext->attribute();
        return $code !== ''
            ? array_filter($filters, static fn ($filter): bool => $filter->getRequestVar() !== $code)
            : $filters;
    }

    public function afterGetActiveFilters(State|Navigation $subject, mixed $items): mixed
    {
        // Some navigation blocks use this method for serialized expansion state.
        if (!$subject instanceof State || !is_array($items)) {
            return $items;
        }
        $code = $this->brandContext->attribute();
        return $code !== ''
            ? array_filter($items, static fn ($item): bool => $item->getFilter()->getRequestVar() !== $code)
            : $items;
    }
}
