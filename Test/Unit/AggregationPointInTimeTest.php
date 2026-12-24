<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Test\Unit;

use KramKit\LayerNavigation\Model\Config;
use KramKit\LayerNavigation\Plugin\Search\AggregationPointInTime;
use KramKit\LayerNavigation\Plugin\Search\AggregationScope;
use Magento\Elasticsearch\SearchAdapter\Aggregation\Builder;
use Magento\Elasticsearch\SearchAdapter\ConnectionManager;
use Magento\Elasticsearch\SearchAdapter\QueryContainer;
use Magento\Elasticsearch\SearchAdapter\QueryContainerFactory;
use Magento\Elasticsearch\SearchAdapter\ResponseFactory;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Search\Request\Aggregation\DynamicBucket;
use Magento\Framework\Search\RequestInterface;
use Magento\Framework\Search\Response\QueryResponse;
use Magento\OpenSearch\Model\SearchClient;
use Magento\OpenSearch\SearchAdapter\Adapter;
use Magento\OpenSearch\SearchAdapter\Mapper;
use Magento\Search\Model\Search\PageSizeProvider;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;

final class AggregationPointInTimeTest extends TestCase
{
    public function testNativeDeepPaginationKeepsItsSnapshotOpenThroughThePriceQuery(): void
    {
        $this->requireNativePointInTime();
        $plugin = $this->plugin();
        $scopePlugin = new AggregationScope($plugin);
        $scope = ['bool' => ['filter' => [
            ['term' => ['category_ids' => 42]],
            ['terms' => ['visibility' => [2, 4]]],
            ['range' => ['price_0_2' => ['gte' => 20]]],
        ]]];
        $index = 'store_two_products';
        $open = false;
        $queryCount = 0;
        $documents = [['_id' => '99997'], ['_id' => '99998'], ['_id' => '99999'], ['_id' => '100000']];
        $expectedAggregations = ['price_bucket' => [90006, 9994]];
        $client = $this->createMock(SearchClient::class);
        $client->expects(self::once())->method('openPointInTime')->willReturnCallback(
            static function (array $params) use ($plugin, $client, $index, &$open): array {
                self::assertSame(['index' => $index, 'keep_alive' => '1m'], $params);
                $open = true;
                return $plugin->afterOpenPointInTime($client, ['pit_id' => 'snapshot']);
            }
        );
        $client->expects(self::exactly(2))->method('closePointInTime')->willReturnCallback(
            static function (array $params) use ($plugin, $client, &$open, &$queryCount): array {
                return $plugin->aroundClosePointInTime(
                    $client,
                    static function (array $nativeParams) use (&$open, &$queryCount): array {
                        self::assertTrue($open);
                        self::assertSame(12, $queryCount, 'Close after eleven hit queries and one price query.');
                        self::assertSame(['body' => ['pit_id' => ['snapshot']]], $nativeParams);
                        $open = false;
                        return ['pits' => [['pit_id' => 'snapshot', 'successful' => true]]];
                    },
                    $params
                );
            }
        );
        $client->expects(self::exactly(12))->method('query')->willReturnCallback(
            static function (array $query) use ($scope, $documents, $plugin, $client, &$open, &$queryCount): array {
                $query = $plugin->beforeQuery($client, $query)[0] ?? $query;
                self::assertTrue($open, 'OpenSearch cannot use a closed PIT.');
                self::assertArrayNotHasKey('index', $query);
                self::assertSame($scope, $query['body']['query']);
                self::assertSame(['id' => 'snapshot'], $query['body']['pit']);
                self::assertSame(0, $query['body']['from']);
                $queryCount++;
                if ($queryCount <= 10) {
                    self::assertArrayNotHasKey('aggs', $query['body']);
                    self::assertFalse($query['track_total_hits']);
                    self::assertFalse($query['body']['_source']);
                    self::assertStringContainsString('hits.hits.sort', $query['filter_path']);
                    $expected = $queryCount === 10 ? 9996 : 10000;
                    self::assertSame($expected, $query['body']['size']);
                    return ['hits' => ['hits' => [['sort' => [min($queryCount * 10000, 99996)]]]]];
                }
                self::assertArrayNotHasKey('filter_path', $query);
                self::assertTrue($query['track_total_hits']);
                self::assertSame([99996], $query['body']['search_after']);
                self::assertSame(6, $query['body']['size']);
                if ($queryCount === 11) {
                    return ['hits' => ['hits' => $documents, 'total' => ['value' => 100000]]];
                }
                self::assertSame(
                    ['field' => 'price_0_2', 'interval' => 10, 'min_doc_count' => 1],
                    $query['body']['aggregations']['prices']['histogram']
                );
                return ['aggregations' => ['prices' => ['buckets' => [
                    ['key' => 20, 'doc_count' => 90006],
                    ['key' => 30, 'doc_count' => 9994],
                ]]]];
            }
        );
        $connection = $this->createStub(ConnectionManager::class);
        $connection->method('getConnection')->willReturn($client);
        $mapper = $this->createStub(Mapper::class);
        $mapper->method('buildQuery')->willReturn([
            'index' => $index, 'track_total_hits' => true,
            'body' => ['query' => $scope, 'aggs' => ['color' => ['terms' => ['field' => 'color']]]],
        ]);
        $pageSize = $this->createStub(PageSizeProvider::class);
        $pageSize->method('getMaxPageSize')->willReturn(10000);
        $queryFactory = $this->createStub(QueryContainerFactory::class);
        $queryFactory->method('create')->willReturnCallback(static fn (array $data): QueryContainer =>
            new QueryContainer($data['query']));
        $builder = $this->createMock(Builder::class);
        $aggregationQuery = null;
        $builder->expects(self::once())->method('setQuery')->willReturnCallback(
            static function (QueryContainer $container) use ($builder, &$aggregationQuery): Builder {
                $aggregationQuery = $container->getQuery();
                return $builder;
            }
        );
        $builder->expects(self::once())->method('build')->willReturnCallback(
            static function () use ($client, &$aggregationQuery): array {
                $aggregationQuery['body']['aggregations'] = ['prices' => [
                    'histogram' => ['field' => 'price_0_2', 'interval' => 10, 'min_doc_count' => 1],
                ]];
                $response = $client->query($aggregationQuery);
                return ['price_bucket' => array_column($response['aggregations']['prices']['buckets'], 'doc_count')];
            }
        );
        $responseFactory = $this->createMock(ResponseFactory::class);
        $response = $this->createStub(QueryResponse::class);
        $responseFactory->expects(self::once())->method('create')->with([
            'documents' => $documents,
            'aggregations' => $expectedAggregations,
            'total' => 100000,
        ])->willReturn($response);
        $adapter = new Adapter(
            $connection,
            $mapper,
            $responseFactory,
            $builder,
            $queryFactory,
            new NullLogger(),
            $pageSize
        );
        self::assertSame($response, $scopePlugin->aroundQuery($adapter, $adapter->query(...), $this->request()));
        self::assertFalse($open);
    }

    public function testCursorProjectionIsConfinedToUnmodifiedRequestsOnTheActiveSnapshot(): void
    {
        $plugin = $this->plugin();
        $client = $this->createStub(SearchClient::class);
        $other = $this->createStub(SearchClient::class);
        $page = ['body' => [
            'from' => 0, 'size' => 10000, 'pit' => ['id' => 'current'],
            'sort' => [['name' => 'asc']], 'search_after' => ['Product 1'],
            'aggregations' => ['price' => []],
        ]];
        $response = $this->createStub(QueryResponse::class);
        self::assertNull($plugin->beforeQuery($client, $page));
        $plugin->withAggregations(static function () use ($plugin, $client, $other, $page, $response) {
            $plugin->afterOpenPointInTime($client, ['pit_id' => 'current']);
            $foreign = $page;
            $foreign['body']['pit']['id'] = 'another';
            self::assertNull($plugin->beforeQuery($client, $foreign));
            self::assertNull($plugin->beforeQuery($other, $page));
            [$cursor] = $plugin->beforeQuery($client, $page);
            self::assertArrayNotHasKey('aggregations', $cursor['body']);
            self::assertSame($page['body']['sort'], $cursor['body']['sort']);
            self::assertSame($page['body']['search_after'], $cursor['body']['search_after']);
            self::assertNull($plugin->beforeQuery($client, ['filter_path' => 'hits.*'] + $page));
            self::assertNull($plugin->beforeQuery($client, $page));
            return $response;
        }, $this->request());
        self::assertNull($plugin->beforeQuery($client, $page));
    }

    #[DataProvider('unaffectedRequests')]
    public function testOtherRequestsKeepTheirNativeClose(
        bool $enabled,
        string $route,
        string $name,
        bool $dynamic
    ): void {
        $this->requireNativePointInTime();
        $plugin = $this->plugin($enabled, $route);
        $scopePlugin = new AggregationScope($plugin);
        $adapter = $this->createStub(Adapter::class);
        $client = $this->createMock(SearchClient::class);
        $client->expects(self::never())->method('closePointInTime');
        $response = $this->createStub(QueryResponse::class);
        $scopePlugin->aroundQuery($adapter, static function () use ($plugin, $client, $response): QueryResponse {
            $plugin->afterOpenPointInTime($client, ['pit_id' => 'snapshot']);
            $nativeCloseResult = $plugin->aroundClosePointInTime(
                $client,
                static fn (): array => ['native'],
                ['body' => ['pit_id' => ['snapshot']]]
            );
            self::assertSame(['native'], $nativeCloseResult);
            return $response;
        }, $this->request($name, $dynamic));
    }

    public static function unaffectedRequests(): array
    {
        return [
            'disabled module' => [false, 'catalog_category_view', 'catalog_view_container', true],
            'different route' => [true, 'catalog_product_view', 'catalog_view_container', true],
            'different search container' => [true, 'catalog_category_view', 'custom_container', true],
            'no dynamic facet' => [true, 'catalog_category_view', 'catalog_view_container', false],
        ];
    }

    public function testNestedSearchWithoutAPitCannotCloseOuterSnapshot(): void
    {
        $this->requireNativePointInTime();
        $plugin = $this->plugin();
        $scopePlugin = new AggregationScope($plugin);
        $adapter = $this->createStub(Adapter::class);
        $request = $this->request();
        $client = $this->createMock(SearchClient::class);
        $params = ['body' => ['pit_id' => ['outer']]];
        $client->expects(self::once())->method('closePointInTime')->with($params)->willReturn([]);
        $response = $this->createStub(QueryResponse::class);
        $scopePlugin->aroundQuery($adapter, static function () use (
            $plugin,
            $scopePlugin,
            $adapter,
            $client,
            $request,
            $response,
            $params
        ): QueryResponse {
            $plugin->afterOpenPointInTime($client, ['pit_id' => 'outer']);
            $scopePlugin->aroundQuery($adapter, static function () use ($plugin, $client, $response): QueryResponse {
                self::assertSame(['native'], $plugin->aroundClosePointInTime(
                    $client,
                    static fn (): array => ['native'],
                    ['body' => ['pit_id' => ['external']]]
                ));
                return $response;
            }, $request);
            self::assertSame([], $plugin->aroundClosePointInTime($client, static fn (): array => ['native'], $params));
            return $response;
        }, $request);
    }

    public function testDeferredCloseRunsOnExceptionAndDoesNotSurviveTheRequest(): void
    {
        $this->requireNativePointInTime();
        $plugin = $this->plugin();
        $scopePlugin = new AggregationScope($plugin);
        $adapter = $this->createStub(Adapter::class);
        $request = $this->request();
        $client = $this->createMock(SearchClient::class);
        $params = ['body' => ['pit_id' => ['snapshot']]];
        $client->expects(self::once())->method('closePointInTime')->with($params)->willReturn([]);
        try {
            $scopePlugin->aroundQuery($adapter, static function () use ($plugin, $client, $params): never {
                $plugin->afterOpenPointInTime($client, ['pit_id' => 'snapshot']);
                $closeResult = $plugin->aroundClosePointInTime($client, static fn (): array => ['native'], $params);
                self::assertSame([], $closeResult);
                throw new RuntimeException('Aggregation failed.');
            }, $request);
            self::fail('Expected the aggregation failure to propagate.');
        } catch (RuntimeException $error) {
            self::assertSame('Aggregation failed.', $error->getMessage());
        }
        $closeResult = $plugin->aroundClosePointInTime($client, static fn (): array => ['native'], $params);
        self::assertSame(['native'], $closeResult);
    }

    public function testListingThatDoesNotOpenAPitReturnsItsOriginalResponse(): void
    {
        $adapter = $this->createStub(Adapter::class);
        $request = $this->request();
        $response = $this->createStub(QueryResponse::class);
        self::assertSame($response, (new AggregationScope($this->plugin()))->aroundQuery(
            $adapter,
            static fn (): QueryResponse => $response,
            $request
        ));
    }

    private function requireNativePointInTime(): void
    {
        if (
            !method_exists(SearchClient::class, 'openPointInTime')
            || !method_exists(SearchClient::class, 'closePointInTime')
        ) {
            self::markTestSkipped('This Magento search client does not use point-in-time pagination.');
        }
    }

    private function plugin(bool $enabled = true, string $route = 'catalog_category_view'): AggregationPointInTime
    {
        $request = $this->createStub(Http::class);
        $request->method('getFullActionName')->willReturn($route);
        $scope = $this->createStub(ScopeConfigInterface::class);
        $scope->method('isSetFlag')->willReturn($enabled);
        return new AggregationPointInTime(new Config($scope), $request);
    }

    private function request(string $name = 'catalog_view_container', bool $dynamic = true): RequestInterface
    {
        $request = $this->createStub(RequestInterface::class);
        $request->method('getName')->willReturn($name);
        $request->method('getFrom')->willReturn(99996);
        $request->method('getSize')->willReturn(6);
        $request->method('getAggregation')->willReturn($dynamic ? [new DynamicBucket('price', 'price', 'auto')] : []);
        return $request;
    }
}
