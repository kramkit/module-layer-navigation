<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Test\Unit;

use KramKit\LayerNavigation\Model\Brand\IndexedCounts;
use Magento\Framework\Search\Request;
use Magento\Framework\Search\Request\BucketInterface;
use Magento\Framework\Search\Request\QueryInterface;
use PHPUnit\Framework\TestCase;

final class BrandIndexedCountsTest extends TestCase
{
    public function testEveryExactBatchKeepsTheScopeAndOnlyProcessesItsBrandBucket(): void
    {
        $counts = new IndexedCounts();
        $scope = ['bool' => ['filter' => [['term' => ['category_ids' => 3]], ['term' => ['visibility' => 4]]]]];
        $body = ['query' => $scope, 'size' => 1, 'aggregations' => [
            'manufacturer_bucket' => ['terms' => ['field' => 'manufacturer', 'size' => 10000]],
            'price_bucket' => ['terms' => ['field' => 'price']],
        ]];
        $brand = $this->createStub(BucketInterface::class);
        $brand->method('getName')->willReturn('manufacturer_bucket');
        $price = $this->createStub(BucketInterface::class);
        $price->method('getName')->willReturn('price_bucket');
        $query = $this->createStub(QueryInterface::class);
        $request = new Request('catalog_view_container', 'catalogsearch_fulltext', $query, 0, 1, [], [$brand, $price]);
        $batches = [];

        $result = $counts->collect('manufacturer', range(1, 503), function () use (
            $counts,
            $body,
            $scope,
            $request,
            $brand,
            &$batches
        ): array {
            $shaped = $counts->apply($body, 'catalog_view_container');
            self::assertSame($scope, $shaped['query']);
            self::assertSame(0, $shaped['size']);
            self::assertSame(['manufacturer_bucket'], array_keys($shaped['aggregations']));
            $terms = $shaped['aggregations']['manufacturer_bucket']['terms'];
            self::assertSame('manufacturer', $terms['field']);
            self::assertSame(count($terms['include']), $terms['size']);
            self::assertSame($terms['size'], $terms['shard_size']);
            $batches[] = $terms['include'];
            $restricted = $counts->restrict($request);
            self::assertSame($request->getQuery(), $restricted->getQuery());
            self::assertSame([$brand], $restricted->getAggregation());
            return [$terms['include'][0] => ['count' => 3], 700 => ['count' => 80]];
        });

        self::assertSame([range(1, 250), range(251, 500), range(501, 503)], $batches);
        self::assertSame([1 => 3, 251 => 3, 501 => 3], $result);
        self::assertSame($body, $counts->apply($body, 'catalog_view_container'));
        self::assertSame($request, $counts->restrict($request));
    }

    public function testUnrelatedOrMissingNativeBucketsLeaveTheBackendUntouched(): void
    {
        $counts = new IndexedCounts();
        $body = ['aggregations' => ['brand_bucket' => ['terms' => ['field' => 'brand']]]];
        self::assertNull($counts->collect('manufacturer', [1, 2], function () use ($counts, $body): array {
            self::assertSame($body, $counts->apply($body, 'catalog_view_container'));
            self::assertSame($body, $counts->apply($body, 'quick_search_container'));
            return [];
        }));
        self::assertSame($body, $counts->apply($body, 'catalog_view_container'));
    }

    public function testExceptionDoesNotCarryARestrictedBucketIntoTheNextSearch(): void
    {
        $counts = new IndexedCounts();
        $body = ['aggregations' => ['brand_bucket' => ['terms' => ['field' => 'brand']]]];
        try {
            $counts->collect('brand', [20], function () use ($counts, $body): array {
                $counts->apply($body, 'catalog_view_container');
                throw new \RuntimeException('Test backend error');
            });
            self::fail('The backend exception should propagate.');
        } catch (\RuntimeException $exception) {
            self::assertSame('Test backend error', $exception->getMessage());
        }
        self::assertSame($body, $counts->apply($body, 'catalog_view_container'));
    }
}
