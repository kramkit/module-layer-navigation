<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Test\Unit\Facet;

use KramKit\LayerNavigation\Model\Facet\FacetCounts;
use KramKit\LayerNavigation\Model\Facet\Selection;
use KramKit\LayerNavigation\Plugin\Facet\Collection as CollectionPlugin;
use KramKit\LayerNavigation\Plugin\Facet\SearchCriteria as CriteriaPlugin;
use KramKit\LayerNavigation\Plugin\Facet\RequestConfig;
use Magento\CatalogSearch\Model\ResourceModel\Fulltext\Collection;
use Magento\Framework\Api\Filter;
use Magento\Framework\Api\Search\FilterGroup;
use Magento\Framework\Api\Search\SearchCriteria;
use Magento\Framework\Api\Search\SearchResult;
use Magento\Framework\Search\Request\Config;
use Magento\Framework\Search\Request\EmptyRequestDataException;
use Magento\Framework\Search\Response\Aggregation;
use Magento\Framework\Search\Response\Aggregation\Value;
use Magento\Framework\Search\Response\Bucket;
use Magento\Search\Api\SearchInterface;
use PHPUnit\Framework\TestCase;

final class FacetCountsTest extends TestCase
{
    public function testNativeSearchUsesOrValuesAndCountsOmitOnlyTheRequestedFacet(): void
    {
        $collection = $this->createStub(Collection::class);
        $colorSelection = new Selection($collection, [11 => 'Blue', 14 => 'Green']);
        $sizeSelection = new Selection($collection, [9 => 'Large']);
        $criteria = (new SearchCriteria())
            ->setRequestName('quick_search_container')
            ->setCurrentPage(4)
            ->setPageSize(24)
            ->setFilterGroups([
                $this->group('search_term', 'dress'),
                $this->group('category_ids', 27),
                $this->group('price.from', 12),
                $this->group('visibility', [3, 4]),
                $this->group('color', $colorSelection),
                $this->group('size', $sizeSelection),
            ]);

        $search = $this->createMock(SearchInterface::class);
        $search->expects($this->once())->method('search')->willReturnCallback(
            function (SearchCriteria $query): SearchResult {
                self::assertSame('quick_search_container', $query->getRequestName());
                self::assertSame(0, $query->getPageSize());
                self::assertSame(0, $query->getCurrentPage());
                self::assertSame([
                    'search_term' => 'dress',
                    'category_ids' => 27,
                    'price.from' => 12,
                    'visibility' => [3, 4],
                    'size' => ['9'],
                ], $this->conditions($query));

                return (new SearchResult())->setAggregations(new Aggregation([
                    'color_bucket' => new Bucket('color_bucket', [
                        new Value(11, ['value' => 11, 'count' => 2]),
                        new Value(16, ['value' => 16, 'count' => 8]),
                    ]),
                ]));
            }
        );
        $counts = new FacetCounts($search);
        $criteriaPlugin = new CriteriaPlugin($counts);
        $collectionPlugin = new CollectionPlugin($counts);
        [$mainQuery] = $criteriaPlugin->beforeSearch($search, $criteria);

        self::assertSame(['11', '14'], $this->conditions($mainQuery)['color']);
        self::assertSame(['9'], $this->conditions($mainQuery)['size']);
        self::assertSame($colorSelection, $this->conditions($criteria)['color']);
        self::assertSame(4, $mainQuery->getCurrentPage());
        self::assertSame(24, $mainQuery->getPageSize());

        $native = [11 => ['value' => 11, 'count' => 2]];
        $excluded = $native + [16 => ['value' => 16, 'count' => 8]];
        self::assertSame($excluded, $collectionPlugin->afterGetFacetedData($collection, $native, 'color'));
        self::assertSame($excluded, $collectionPlugin->afterGetFacetedData($collection, $native, 'color'));
        self::assertSame($native, $collectionPlugin->afterGetFacetedData($collection, $native, 'brand'));
        self::assertSame($native, $collectionPlugin->afterGetFacetedData(
            $this->createStub(Collection::class),
            $native,
            'color'
        ));

        $counts->_resetState();
        self::assertSame($native, $collectionPlugin->afterGetFacetedData($collection, $native, 'color'));
    }

    public function testOptionalQueryUsesOneBucketAndRestoresNativeCountsOnFailure(): void
    {
        $config = $this->createStub(Config::class);
        $search = $this->createMock(SearchInterface::class);
        $counts = new FacetCounts($search);
        $limiter = new RequestConfig($counts);
        $plugin = new CollectionPlugin($counts);
        $collection = $this->createStub(Collection::class);
        $criteria = (new SearchCriteria())->setRequestName('catalog')->setFilterGroups([]);
        $definition = ['aggregations' => ['color_bucket' => [], 'size_bucket' => []], 'query' => 'catalog'];
        $native = [11 => ['value' => 11, 'count' => 3]];
        $search->expects($this->exactly(2))->method('search')->willReturnCallback(
            function () use ($limiter, $definition, $config): SearchResult {
                static $first = true;
                self::assertSame($definition, $limiter->afterGet($config, $definition, 'unrelated'));
                self::assertSame(
                    ['aggregations' => ['color_bucket' => []], 'query' => 'catalog'],
                    $limiter->afterGet($config, $definition, 'catalog')
                );
                if ($first) {
                    $first = false;
                    throw new EmptyRequestDataException();
                }
                return (new SearchResult())->setAggregations(new Aggregation([]));
            }
        );
        for ($attempt = 0; $attempt < 2; $attempt++) {
            $counts->remember($collection, 'color', $criteria);
            self::assertSame($native, $plugin->afterGetFacetedData($collection, $native, 'color'));
            self::assertSame($native, $plugin->afterGetFacetedData($collection, $native, 'color'));
            self::assertSame($definition, $limiter->afterGet($config, $definition, 'catalog'));
        }
    }

    public function testSearchWithoutASelectionPassesThrough(): void
    {
        $search = $this->createStub(SearchInterface::class);
        $criteria = (new SearchCriteria())->setFilterGroups([$this->group('color', ['11', '14'])]);
        $plugin = new CriteriaPlugin(new FacetCounts($search));

        self::assertNull($plugin->beforeSearch($search, $criteria));
    }

    private function group(string $field, mixed $value): FilterGroup
    {
        return (new FilterGroup())->setFilters([(new Filter())->setField($field)->setValue($value)]);
    }

    private function conditions(SearchCriteria $criteria): array
    {
        $values = [];
        foreach ($criteria->getFilterGroups() as $group) {
            foreach ($group->getFilters() as $filter) {
                $values[$filter->getField()] = $filter->getValue();
            }
        }
        return $values;
    }
}
