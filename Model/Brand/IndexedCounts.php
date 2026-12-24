<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\Brand;

use Magento\CatalogSearch\Model\Search\RequestGenerator;
use Magento\Framework\Search\Request;
use Magento\Framework\Search\Request\BucketInterface;
use Magento\Framework\Search\RequestInterface;

final class IndexedCounts
{
    private const BATCH_SIZE = 250;
    private const MAX_BATCH_SIZE = 500;
    private const REQUEST = 'catalog_view_container';

    private ?string $bucket = null;
    private array $ids = [];
    private bool $applied = false;

    /** @param list<int> $ids @return array<int, int>|null Null when the native mapper did not supply the target bucket. */
    public function collect(string $field, array $ids, callable $lookup, int $limit = self::BATCH_SIZE): ?array
    {
        $previous = [$this->bucket, $this->ids, $this->applied];
        $counts = [];
        try {
            $this->bucket = $field . RequestGenerator::BUCKET_SUFFIX;
            $limit = max(1, min(self::MAX_BATCH_SIZE, $limit));
            foreach (array_chunk(array_values(array_unique($ids)), $limit) as $batch) {
                $this->ids = $batch;
                $this->applied = false;
                $rows = $lookup();
                if (!$this->applied) {
                    return null;
                }
                foreach ($batch as $id) {
                    $count = (int) ($rows[$id]['count'] ?? 0);
                    if ($count > 0) {
                        $counts[$id] = $count;
                    }
                }
            }
            return $counts;
        } finally {
            [$this->bucket, $this->ids, $this->applied] = $previous;
        }
    }

    public function apply(array $body, string $request): array
    {
        if (
            $request !== self::REQUEST || $this->bucket === null
            || !isset($body['aggregations'][$this->bucket]['terms'])
        ) {
            return $body;
        }
        $bucket = $body['aggregations'][$this->bucket];
        $bucket['terms'] = array_replace($bucket['terms'], [
            'include' => $this->ids,
            'size' => count($this->ids),
            'shard_size' => count($this->ids),
        ]);
        // This request returns no product cards. Only the bounded brand bucket is needed.
        $body['aggregations'] = [$this->bucket => $bucket];
        $body['size'] = 0;
        $this->applied = true;
        return $body;
    }

    public function restrict(RequestInterface $request): RequestInterface
    {
        if (!$this->applied || $request->getName() !== self::REQUEST) {
            return $request;
        }
        $bucket = $this->bucket;
        $aggregations = array_filter(
            $request->getAggregation(),
            static fn (BucketInterface $aggregation): bool => $aggregation->getName() === $bucket
        );
        return new Request(
            $request->getName(),
            $request->getIndex(),
            $request->getQuery(),
            $request->getFrom(),
            $request->getSize(),
            $request->getDimensions(),
            $aggregations,
            $request instanceof Request ? $request->getSort() : []
        );
    }
}
