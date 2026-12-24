<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\Group;

use KramKit\LayerNavigation\Model\Brand\ManualOrder;
use KramKit\LayerNavigation\Model\RequestResetInterface;
use Magento\Framework\Api\Filter;
use Magento\Framework\Api\Search\FilterGroup;
use Magento\Framework\Api\Search\SearchCriteriaInterface;
use Magento\Framework\Search\Request\EmptyRequestDataException;
use Magento\Search\Api\SearchInterface;

final class Counts implements RequestResetInterface
{
    private ?SearchCriteriaInterface $listing = null;
    private ?string $requestName = null;
    private array $counts = [];

    public function __construct(private readonly SearchInterface $search)
    {
    }

    // phpcs:ignore PSR2.Methods.MethodDeclaration.Underscore -- Magento lifecycle contract.
    public function _resetState(): void
    {
        $this->listing = null;
        $this->requestName = null;
        $this->counts = [];
    }

    public function remember(SearchCriteriaInterface $criteria): void
    {
        $this->listing ??= $criteria;
    }

    public function isCounting(?string $request = null): bool
    {
        return $this->requestName !== null && ($request === null || $request === $this->requestName);
    }

    public function get(string $attribute, array $ids): ?int
    {
        if ($this->listing === null) {
            return null;
        }
        $key = $attribute . ':' . implode(',', $ids);
        if (array_key_exists($key, $this->counts)) {
            return $this->counts[$key];
        }
        $criteria = self::criteria($this->listing, $attribute, $ids);
        $this->requestName = $criteria->getRequestName();
        try {
            // One terms union counts a product with several members only once.
            $count = (int) $this->search->search($criteria)->getTotalCount();
        } catch (EmptyRequestDataException) {
            $count = null;
        } finally {
            $this->requestName = null;
        }
        return $this->counts[$key] = $count;
    }

    public static function criteria(
        SearchCriteriaInterface $listing,
        string $attribute,
        array $ids
    ): SearchCriteriaInterface {
        $criteria = clone $listing;
        $remaining = [];
        foreach ($listing->getFilterGroups() as $group) {
            $filters = array_values(array_filter($group->getFilters(), static fn (Filter $filter): bool =>
                $filter->getField() !== $attribute && $filter->getField() !== ManualOrder::CRITERION));
            if ($filters !== []) {
                $remaining[] = (clone $group)->setFilters($filters);
            }
        }
        $memberFilter = new Filter();
        $memberFilter->setField($attribute)->setValue($ids)->setConditionType('in');
        $remaining[] = (new FilterGroup())->setFilters([$memberFilter]);
        $criteria->setFilterGroups($remaining);
        $criteria->setCurrentPage(0);
        $criteria->setPageSize(0);
        $criteria->setSortOrders([]);
        return $criteria;
    }
}
