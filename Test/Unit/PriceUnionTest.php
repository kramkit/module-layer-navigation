<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Test\Unit;

use KramKit\LayerNavigation\Model\Config;
use KramKit\LayerNavigation\Model\Facet\FacetCounts;
use KramKit\LayerNavigation\Model\Group\Settings as GroupSettings;
use KramKit\LayerNavigation\Model\Range\Config as RangeConfig;
use KramKit\LayerNavigation\Model\Range\PriceUnion;
use KramKit\LayerNavigation\Model\Range\Statistics;
use KramKit\LayerNavigation\Model\Special\Facets;
use KramKit\LayerNavigation\Model\Special\SaleIndex;
use KramKit\LayerNavigation\Model\Variant\Attributes;
use KramKit\LayerNavigation\Model\Variant\Query;
use KramKit\LayerNavigation\Plugin\Search\VariantQueries;
use Magento\Elasticsearch\Model\Adapter\FieldMapperInterface;
use Magento\Framework\Api\Filter;
use Magento\Framework\Api\Search\FilterGroup;
use Magento\Framework\Api\Search\SearchCriteria;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Http\Context;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Search\RequestInterface;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use Magento\OpenSearch\SearchAdapter\Mapper;
use Magento\Search\Api\SearchInterface;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

final class PriceUnionTest extends TestCase
{
    public function testUnionUsesNativePriceFieldAndExactBoundaries(): void
    {
        $mapper = $this->createMock(FieldMapperInterface::class);
        $mapper->expects($this->once())->method('getFieldName')->with('price')->willReturn('price_3_8');
        $union = new PriceUnion($mapper);
        $body = ['query' => ['term' => ['category_ids' => 12]], 'aggregations' => ['color' => []]];
        $bounds = PriceUnion::parse('20-10|15-25|-0|30-|44.0001-44.0001|10-20');
        $query = $union->apply($body, $bounds);
        self::assertSame($body['query'], $query['query']['bool']['must'][0]);
        self::assertSame($body['aggregations'], $query['aggregations']);
        self::assertSame([
            ['range' => ['price_3_8' => ['gte' => 10.0, 'lt' => 20.0]]],
            ['range' => ['price_3_8' => ['gte' => 15.0, 'lt' => 25.0]]],
            ['range' => ['price_3_8' => ['lte' => 0.0]]],
            ['range' => ['price_3_8' => ['gte' => 30.0]]],
            ['range' => ['price_3_8' => ['gte' => 44.0001, 'lte' => 44.0001]]],
        ], $query['query']['bool']['filter'][0]['bool']['should']);
        self::assertSame(1, $query['query']['bool']['filter'][0]['bool']['minimum_should_match']);
        self::assertSame($body, $union->apply($body, []));
    }

    public function testRejectsMalformedAndOversizedUnions(): void
    {
        $valid = [];
        foreach (range(1, 9) as $option) {
            $valid[] = $option . '-' . ($option + 1);
        }
        self::assertCount(8, PriceUnion::parse(implode('|', array_slice($valid, 0, 8))));
        self::assertSame(['1-2', '5-6'], array_map(
            static fn ($bounds): string => $bounds->value(),
            PriceUnion::parse('1-2,5-6')
        ));
        foreach ([implode('|', $valid), '1-2|', '1-2|x', '1-2|-', ['1-2'], '1-2|4e2-5', '1-2|3-4,5-6'] as $invalid) {
            self::assertSame([], PriceUnion::parse($invalid));
        }
    }

    public function testCustomFiltersStayOnTheListingCriteriaDuringNestedSearches(): void
    {
        $scope = $this->createStub(ScopeConfigInterface::class);
        $scope->method('isSetFlag')->willReturnCallback(
            static fn ($path) => $path !== \KramKit\LayerNavigation\Model\Special\SalableQuantity::PATH
        );
        $config = new Config($scope);
        $request = $this->createStub(Http::class);
        $request->method('getFullActionName')->willReturn('catalog_category_view');
        $indexRequest = $this->createStub(RequestInterface::class);
        $indexRequest->method('getName')->willReturn('catalog_view_container');
        $search = $this->createStub(SearchInterface::class);
        $mapper = $this->createStub(Mapper::class);
        $fieldMapper = $this->createStub(FieldMapperInterface::class);
        $fieldMapper->method('getFieldName')->willReturn('price_3_8');
        $attributes = (new ReflectionClass(Attributes::class))->newInstanceWithoutConstructor();
        (new \ReflectionProperty(Attributes::class, 'codes'))->setValue($attributes, []);
        $clock = $this->createStub(TimezoneInterface::class);
        $clock->method('scopeDate')->willReturn(new \DateTime('2026-12-21'));
        $stores = $this->createStub(StoreManagerInterface::class);
        $plugin = new VariantQueries(
            new Facets($config, $request, $this->createStub(Context::class), $clock),
            new FacetCounts($search),
            $attributes,
            new PriceUnion($fieldMapper),
            $config,
            $request,
            new Query(),
            $stores,
            new \KramKit\LayerNavigation\Model\Brand\IndexedCounts(),
            new GroupSettings($scope, $config, $stores),
            new Statistics(new RangeConfig($scope, $config), $fieldMapper)
        );

        $listing = (new SearchCriteria())->setRequestName('catalog_view_container');
        $listing->setFilterGroups([(new FilterGroup())->setFilters([
            (new Filter())->setField(PriceUnion::FIELD)->setValue('10-20|50-'),
            (new Filter())->setField(Facets::FIELD_PREFIX . 'kk_stock')->setValue('in'),
        ])]);
        $unrelated = (new SearchCriteria())->setRequestName('catalog_view_container');
        $unrelated->setFilterGroups([]);
        $plain = ['body' => ['query' => ['match_all' => new \stdClass()]]];

        $render = function () use ($plugin, $search, $mapper, $indexRequest, $plain, $unrelated): void {
            $applied = $plugin->afterBuildQuery($mapper, $plain, $indexRequest);
            self::assertSame(['term' => ['is_out_of_stock' => 0]], $applied['body']['query']['bool']['filter'][0]);
            $ranges = $applied['body']['query']['bool']['must'][0]['bool']['filter'][0]['bool']['should'];
            self::assertCount(2, $ranges);
            $plugin->aroundSearch($search, function () use ($plugin, $mapper, $indexRequest, $plain): void {
                self::assertSame($plain, $plugin->afterBuildQuery($mapper, $plain, $indexRequest));
            }, $unrelated);
            self::assertSame($applied, $plugin->afterBuildQuery($mapper, $plain, $indexRequest));
        };
        $plugin->aroundSearch($search, $render, $listing);
        self::assertSame($plain, $plugin->afterBuildQuery($mapper, $plain, $indexRequest));
    }

    public function testSaleGroupsIncludeOnlyAvailableChildrenAndDoNotCrossGroupBoundaries(): void
    {
        $rows = [
            ['entity_id' => '4', 'customer_group_id' => '0'],
            ['entity_id' => '4', 'customer_group_id' => '2'],
            ['entity_id' => '5', 'customer_group_id' => '2'],
            ['entity_id' => '6', 'customer_group_id' => '3'],
            ['entity_id' => '31', 'customer_group_id' => '1'],
        ];
        $groups = SaleIndex::map(
            $rows,
            [21, 31],
            [4 => [21 => true], 5 => [21 => true], 6 => [21 => true]],
            [4 => true, 5 => true]
        );
        self::assertSame([21 => [0, 2], 31 => [1]], $groups);
    }
}
