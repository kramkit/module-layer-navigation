<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Plugin\Search;

use Magento\Framework\Search\RequestInterface;
use Magento\Framework\Search\Response\QueryResponse;
use Magento\OpenSearch\SearchAdapter\Adapter;

// The adapter and its client both define query() with different contracts.
final class AggregationScope
{
    public function __construct(private readonly AggregationPointInTime $snapshot)
    {
    }

    public function aroundQuery(Adapter $subject, callable $proceed, RequestInterface $request): QueryResponse
    {
        return $this->snapshot->withAggregations($proceed, $request);
    }
}
