<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Plugin\Brand;

use KramKit\LayerNavigation\Model\Brand\ManualOrder;
use Magento\Framework\Api\Search\SearchCriteriaInterface;
use Magento\Framework\Search\RequestInterface;
use Magento\OpenSearch\SearchAdapter\Mapper;
use Magento\Search\Api\SearchInterface;

final class IndexedOrder
{
    private ?ManualOrder $order = null;
    private ?string $requestName = null;

    public function aroundSearch(SearchInterface $subject, callable $proceed, SearchCriteriaInterface $criteria)
    {
        $previousOrder = $this->order;
        $previousRequest = $this->requestName;
        $this->order = null;
        $this->requestName = $criteria->getRequestName();
        try {
            $groups = $criteria->getFilterGroups();
            foreach ($groups as $index => $group) {
                $filters = $group->getFilters();
                foreach ($filters as $filterIndex => $filter) {
                    $value = $filter->getValue();
                    if ($filter->getField() === ManualOrder::CRITERION && $value instanceof ManualOrder) {
                        $this->order = $value;
                        unset($filters[$filterIndex]);
                    }
                }
                if (count($filters) !== count($group->getFilters())) {
                    if ($filters === []) {
                        unset($groups[$index]);
                    } else {
                        $groups[$index] = (clone $group)->setFilters(array_values($filters));
                    }
                }
            }
            return $proceed($this->order ? (clone $criteria)->setFilterGroups(array_values($groups)) : $criteria);
        } finally {
            $this->order = $previousOrder;
            $this->requestName = $previousRequest;
        }
    }

    public function afterBuildQuery(Mapper $subject, array $result, RequestInterface $request): array
    {
        if ($this->order && $request->getName() === $this->requestName) {
            $result['body'] = $this->order->apply($result['body']);
        }
        return $result;
    }
}
