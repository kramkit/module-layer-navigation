<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\Facet;

use KramKit\LayerNavigation\Model\RequestResetInterface;
use Magento\CatalogSearch\Model\ResourceModel\Fulltext\Collection;
use Magento\CatalogSearch\Model\Search\RequestGenerator;
use Magento\Framework\Api\Search\SearchCriteriaInterface;
use Magento\Framework\Search\Request\EmptyRequestDataException;
use Magento\Search\Api\SearchInterface;

final class FacetCounts implements RequestResetInterface
{
    /** @var \WeakMap<Collection, array<string, SearchCriteriaInterface>> */
    private \WeakMap $criteria;

    /** @var \WeakMap<Collection, array<string, array|null>> */
    private \WeakMap $counts;

    private ?string $requestName = null;
    private ?string $bucket = null;

    public function __construct(private readonly SearchInterface $search)
    {
        $this->_resetState();
    }

    // phpcs:ignore PSR2.Methods.MethodDeclaration.Underscore -- Magento defines the request reset method.
    public function _resetState(): void
    {
        $this->requestName = null;
        $this->bucket = null;
        $this->criteria = new \WeakMap();
        $this->counts = new \WeakMap();
    }

    public function remember(Collection $collection, string $field, SearchCriteriaInterface $criteria): void
    {
        unset($this->counts[$collection]);
        $this->criteria[$collection] = array_replace($this->criteria[$collection] ?? [], [$field => $criteria]);
    }

    public function get(Collection $collection, string $field): ?array
    {
        $criteria = ($this->criteria[$collection] ?? [])[$field] ?? null;
        if ($criteria === null) {
            return null;
        }

        $counts = $this->counts[$collection] ?? [];
        if (!array_key_exists($field, $counts)) {
            $counts[$field] = $this->searchCounts($criteria, $field);
            $this->counts[$collection] = $counts;
        }

        return $counts[$field];
    }

    public function requestedBucket(?string $name): ?string
    {
        return $name !== null && $name === $this->requestName ? $this->bucket : null;
    }

    private function searchCounts(SearchCriteriaInterface $criteria, string $field): ?array
    {
        $facetCriteria = clone $criteria;
        $groups = [];
        foreach ($criteria->getFilterGroups() as $group) {
            $filters = array_values(array_filter(
                $group->getFilters(),
                static fn ($filter): bool => $filter->getField() !== $field
            ));
            if ($filters !== []) {
                $facetGroup = clone $group;
                $facetGroup->setFilters($filters);
                $groups[] = $facetGroup;
            }
        }

        $facetCriteria->setFilterGroups($groups);
        $facetCriteria->setCurrentPage(0);
        $facetCriteria->setPageSize(0);
        $facetCriteria->setSortOrders([]);

        $previous = [$this->requestName, $this->bucket];
        $this->requestName = $criteria->getRequestName();
        $bucketName = $this->bucket = $field . RequestGenerator::BUCKET_SUFFIX;
        try {
            $aggregations = $this->search->search($facetCriteria)->getAggregations();
        } catch (EmptyRequestDataException) {
            return null;
        } finally {
            [$this->requestName, $this->bucket] = $previous;
        }

        $bucket = $aggregations?->getBucket($bucketName);
        if ($bucket === null) {
            return null;
        }
        $counts = [];
        foreach ($bucket->getValues() as $value) {
            $metrics = $value->getMetrics();
            $counts[$metrics['value']] = $metrics;
        }

        return $counts;
    }
}
