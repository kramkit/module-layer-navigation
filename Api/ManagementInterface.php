<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Api;

use KramKit\LayerNavigation\Api\Data\RecordInterface;
use KramKit\LayerNavigation\Api\Data\RecordSearchResultsInterface;
use Magento\Framework\Api\SearchCriteriaInterface;

/** Scoped navigation configuration service. @api */
interface ManagementInterface
{
    /**
     * @param string $resource
     * @param string $scope
     * @param string $code
     * @param \Magento\Framework\Api\SearchCriteriaInterface|null $searchCriteria
     * @return \KramKit\LayerNavigation\Api\Data\RecordSearchResultsInterface
     */
    public function getList(
        string $resource,
        string $scope,
        string $code,
        ?SearchCriteriaInterface $searchCriteria = null
    ): RecordSearchResultsInterface;

    /**
     * @param string $resource
     * @param string $scope
     * @param string $code
     * @param string $key
     * @return \KramKit\LayerNavigation\Api\Data\RecordInterface
     */
    public function get(string $resource, string $scope, string $code, string $key): RecordInterface;

    /**
     * @param string $resource
     * @param string $scope
     * @param string $code
     * @param \KramKit\LayerNavigation\Api\Data\RecordInterface $record
     * @return \KramKit\LayerNavigation\Api\Data\RecordInterface
     */
    public function create(string $resource, string $scope, string $code, RecordInterface $record): RecordInterface;

    /**
     * @param string $resource
     * @param string $scope
     * @param string $code
     * @param string $key
     * @param \KramKit\LayerNavigation\Api\Data\RecordInterface $record
     * @return \KramKit\LayerNavigation\Api\Data\RecordInterface
     */
    public function update(
        string $resource,
        string $scope,
        string $code,
        string $key,
        RecordInterface $record
    ): RecordInterface;

    /**
     * @param string $resource
     * @param string $scope
     * @param string $code
     * @param string $key
     * @return bool
     */
    public function delete(string $resource, string $scope, string $code, string $key): bool;
}
