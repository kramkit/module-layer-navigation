<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Plugin\Search;

use Closure;
use KramKit\LayerNavigation\Model\Config;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Search\Request\BucketInterface;
use Magento\Framework\Search\RequestInterface;
use Magento\Framework\Search\Response\QueryResponse;
use Magento\OpenSearch\Model\SearchClient;

final class AggregationPointInTime
{
    /** @var array{remaining: int, client?: SearchClient, id?: string, close?: Closure}|null */
    private ?array $scope = null;

    public function __construct(
        private readonly Config $config,
        private readonly Http $request
    ) {
    }

    public function withAggregations(callable $proceed, RequestInterface $request): QueryResponse
    {
        $previous = $this->scope;
        $this->scope = $this->needsSnapshot($request) ? ['remaining' => (int) $request->getFrom()] : null;
        try {
            return $proceed($request);
        } finally {
            $close = $this->scope['close'] ?? null;
            $this->scope = null;
            try {
                $close?->__invoke();
            } finally {
                $this->scope = $previous;
            }
        }
    }

    public function afterOpenPointInTime(SearchClient $subject, array $result): array
    {
        $id = $result['pit_id'] ?? null;
        if ($this->scope !== null && !isset($this->scope['id']) && is_string($id) && $id !== '') {
            $this->scope += ['client' => $subject, 'id' => $id];
        }
        return $result;
    }

    /** Magento uses only the last sort key from each batch before the requested page. */
    public function beforeQuery(SearchClient $subject, array $query): ?array
    {
        if (
            $subject !== ($this->scope['client'] ?? null)
            || $this->scope['remaining'] <= 0
            || ($query['body']['pit']['id'] ?? null) !== $this->scope['id']
            || isset($this->scope['close'])
        ) {
            return null;
        }
        $size = $query['body']['size'] ?? null;
        if (
            !is_int($size) || $size < 1 || $size > $this->scope['remaining']
            || ($query['body']['from'] ?? null) !== 0
            || isset($query['index']) || isset($query['scroll']) || isset($query['body']['scroll'])
            || isset($query['filter_path'])
        ) {
            // A different adapter or integration controls this snapshot. Leave the remaining calls intact.
            $this->scope['remaining'] = 0;
            return null;
        }
        $this->scope['remaining'] -= $size;
        unset($query['body']['aggs'], $query['body']['aggregations'], $query['body']['track_total_hits']);
        $query['track_total_hits'] = false;
        $query['body']['_source'] = false;
        $query['filter_path'] = 'hits.hits.sort,timed_out,_shards,error,status';
        return [$query];
    }

    public function aroundClosePointInTime(SearchClient $subject, callable $proceed, array $params = []): array
    {
        if (
            $subject !== ($this->scope['client'] ?? null)
            || ($params['body']['pit_id'] ?? null) !== [$this->scope['id']]
        ) {
            return $proceed($params);
        }

        // The adapter ignores the close result and then uses the same PIT for dynamic aggregations.
        // Re-enter the client after leaving this scope so other close plugins run only on the real close.
        $this->scope['close'] ??= static fn (): array => $subject->closePointInTime($params);
        return [];
    }

    private function needsSnapshot(RequestInterface $request): bool
    {
        if (
            !in_array(
                $this->request->getFullActionName(),
                ['catalog_category_view', 'catalogsearch_result_index'],
                true
            )
            || !in_array($request->getName(), ['catalog_view_container', 'quick_search_container'], true)
            || !$this->config->isEnabled()
        ) {
            return false;
        }
        foreach ($request->getAggregation() as $bucket) {
            if ($bucket->getType() === BucketInterface::TYPE_DYNAMIC) {
                return true;
            }
        }
        return false;
    }
}
