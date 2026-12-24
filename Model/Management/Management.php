<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\Management;

use KramKit\LayerNavigation\Api\Data\RecordInterface;
use KramKit\LayerNavigation\Api\Data\RecordSearchResultsInterface;
use KramKit\LayerNavigation\Api\ManagementInterface;
use Magento\Framework\Api\SearchCriteria;
use Magento\Framework\Api\SearchCriteriaInterface;
use Magento\Framework\Exception\AlreadyExistsException;
use Magento\Framework\Exception\InputException;
use Magento\Framework\Exception\NoSuchEntityException;
use stdClass;

class Management implements ManagementInterface
{
    public function __construct(
        private readonly ScopeResolver $scopes,
        private readonly Storage $storage,
        private readonly Schema $schema,
        private readonly References $references
    ) {
    }

    public function getList(
        string $resource,
        string $scope,
        string $code,
        ?SearchCriteriaInterface $searchCriteria = null
    ): RecordSearchResultsInterface {
        $scope = $this->scopes->resolve($scope, $code);
        $criteria = $searchCriteria ?? new SearchCriteria();
        $page = (int) ($criteria->getCurrentPage() ?? 1);
        $size = (int) ($criteria->getPageSize() ?? 20);
        if ($page < 1 || $page > 10000 || $size < 1 || $size > 100) {
            throw new InputException(__('Use a page size between 1 and 100 and a page between 1 and 10000.'));
        }
        $criteria->setCurrentPage($page);
        $criteria->setPageSize($size);
        $map = get_object_vars($this->storage->read($resource, $scope));
        foreach ($this->filterGroups($criteria) as $group) {
            if ($group) {
                $map = array_intersect_key($map, $group);
            }
        }
        $orders = $criteria->getSortOrders() ?? [];
        if (count($orders) > 1) {
            throw new InputException(__('Only one sort order on the key field is supported.'));
        }
        $order = reset($orders);
        $direction = $order ? strtoupper((string) $order->getDirection()) : 'ASC';
        if ($order && ($order->getField() !== 'key' || !in_array($direction, ['ASC', 'DESC'], true))) {
            throw new InputException(__('Sort by key using ASC or DESC.'));
        }
        $direction === 'ASC' ? ksort($map, SORT_STRING) : krsort($map, SORT_STRING);
        $items = [];
        foreach (array_slice($map, ($page - 1) * $size, $size, true) as $key => $row) {
            $items[] = $this->record($key, $row);
        }

        return (new SearchResults())->setItems($items)->setSearchCriteria($criteria)->setTotalCount(count($map));
    }

    public function get(string $resource, string $scope, string $code, string $key): RecordInterface
    {
        $key = $this->schema->key($key);
        $map = $this->storage->read($resource, $this->scopes->resolve($scope, $code));
        return $this->record($key, $this->existing($map, $key));
    }

    public function create(string $resource, string $scope, string $code, RecordInterface $record): RecordInterface
    {
        $key = $this->schema->key($record->getKey());
        $target = $this->scopes->resolve($scope, $code);
        $row = $this->schema->object($record->getPayload());
        $this->storage->write($target, function () use ($resource, $target, $key, $row): array {
            $map = $this->storage->read($resource, $target);
            if (property_exists($map, $key)) {
                throw new AlreadyExistsException(__('Navigation record "%1" already exists in this scope.', $key));
            }
            return $this->saveRecord($resource, $target, $map, $key, $row);
        });

        return $this->record($key, $row);
    }

    public function update(
        string $resource,
        string $scope,
        string $code,
        string $key,
        RecordInterface $record
    ): RecordInterface {
        $key = $this->schema->key($key);
        if ($record->getKey() !== '' && $record->getKey() !== $key) {
            throw new InputException(__('The record key must match the URL key.'));
        }
        $target = $this->scopes->resolve($scope, $code);
        $row = $this->schema->object($record->getPayload());
        $this->storage->write($target, function () use ($resource, $target, $key, $row): array {
            $map = $this->storage->read($resource, $target);
            $this->existing($map, $key);
            return $this->saveRecord($resource, $target, $map, $key, $row);
        });

        return $this->record($key, $row);
    }

    public function delete(string $resource, string $scope, string $code, string $key): bool
    {
        $key = $this->schema->key($key);
        $target = $this->scopes->resolve($scope, $code);
        $this->storage->write($target, function () use ($resource, $target, $key): array {
            $map = $this->storage->read($resource, $target);
            $this->existing($map, $key);
            unset($map->{$key});
            $this->schema->validate($resource, $map);
            return [$resource => $map];
        });

        return true;
    }

    /** @return array<int, array<string, true>> */
    private function filterGroups(SearchCriteriaInterface $criteria): array
    {
        $result = [];
        $groups = $criteria->getFilterGroups() ?? [];
        if (count($groups) > 10) {
            throw new InputException(__('Use at most 10 filter groups.'));
        }
        foreach ($groups as $group) {
            $filters = $group->getFilters() ?? [];
            $keys = [];
            if (count($filters) > 10) {
                throw new InputException(__('Use at most 10 filters per filter group.'));
            }
            foreach ($filters as $filter) {
                $condition = $filter->getConditionType() ?: 'eq';
                $value = $filter->getValue();
                if (
                    $filter->getField() !== 'key' || !is_string($value) || strlen($value) > 6500
                    || !in_array($condition, ['eq', 'in'], true)
                ) {
                    throw new InputException(__('Filter by key with eq or a comma-delimited in value.'));
                }
                foreach ($condition === 'in' ? explode(',', $value) : [$value] as $key) {
                    $keys[$this->schema->key($key)] = true;
                }
            }
            $result[] = $keys;
        }

        return $result;
    }

    private function existing(stdClass $map, string $key): stdClass
    {
        $row = $map->{$key} ?? null;
        if (!$row instanceof stdClass) {
            throw new NoSuchEntityException(__('Navigation record "%1" was not found.', $key));
        }
        return $row;
    }

    private function record(string $key, stdClass $row): RecordInterface
    {
        return new Record(['key' => $key, 'payload' => $this->schema->encode($row)]);
    }

    private function saveRecord(string $resource, Scope $scope, stdClass $map, string $key, stdClass $row): array
    {
        $map->{$key} = $row;
        $decoded = $this->schema->validate($resource, $map);
        $this->references->validate($resource, $key, $decoded[$key], $scope);
        return [$resource => $map];
    }
}
