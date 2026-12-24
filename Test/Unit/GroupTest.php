<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Test\Unit;

use InvalidArgumentException;
use KramKit\LayerNavigation\Model\Brand\ManualOrder;
use KramKit\LayerNavigation\Model\Config;
use KramKit\LayerNavigation\Model\Facet\FacetCounts;
use KramKit\LayerNavigation\Model\FriendlyUrl\Codec;
use KramKit\LayerNavigation\Model\FriendlyUrl\Syntax;
use KramKit\LayerNavigation\Model\Group\Counts;
use KramKit\LayerNavigation\Model\Group\Rows;
use KramKit\LayerNavigation\Model\Group\Rules;
use KramKit\LayerNavigation\Model\Group\Settings as GroupSettings;
use KramKit\LayerNavigation\Model\Presentation\CategoryScope;
use KramKit\LayerNavigation\Model\Presentation\CategoryTree;
use KramKit\LayerNavigation\Model\Presentation\Hierarchy;
use KramKit\LayerNavigation\Model\Presentation\Settings as PresentationSettings;
use KramKit\LayerNavigation\Model\Variant\Query;
use KramKit\LayerNavigation\Plugin\Group\SearchCounts;
use KramKit\LayerNavigation\Plugin\Presentation\CategoryQuery;
use Magento\Catalog\Api\CategoryRepositoryInterface;
use Magento\Catalog\Model\ResourceModel\Category\CollectionFactory;
use Magento\Framework\Api\Filter;
use Magento\Framework\Api\Search\FilterGroup;
use Magento\Framework\Api\Search\SearchCriteria;
use Magento\Framework\Api\Search\SearchResultInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Search\RequestInterface;
use Magento\OpenSearch\SearchAdapter\Mapper;
use Magento\Search\Api\SearchInterface;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class GroupTest extends TestCase
{
    public function testGroupSelectionKeepsRealOptionIds(): void
    {
        $definitions = Rules::decode('{"warm":{"attribute":"color","members":[12,9],"label":"Warm","alias":"warm"}}');
        $group = $definitions['color']['warm'];
        self::assertSame(['9', '12'], $group['members']);
        self::assertSame(
            ['selected' => false, 'values' => ['9', '12', '20']],
            Rows::toggle(['9', '20'], $group['members'])
        );
        self::assertSame(['selected' => true, 'values' => ['20']], Rows::toggle(['9', '12', '20'], $group['members']));
        $codec = new Codec(
            Syntax::config('{"attributes":{"color":"tone"}}'),
            [],
            ['color' => ['g-warm' => $group['members']]]
        );
        self::assertSame('trail.html/f/tone~g-warm+o20', $codec->build('trail.html', ['color' => '20,12,9'])['path']);
        self::assertSame(['color' => '9,12,20'], $codec->parse('/trail.html/f/tone~g-warm+o20')['filters']);
        self::assertSame('trail.html/f/tone~o9', $codec->build('trail.html', ['color' => '9'])['path']);
    }

    public function testUnionCountReplacesOwnFilterAndKeepsOtherContext(): void
    {
        $request = new SearchCriteria();
        $request->setRequestName('catalog_view_container');
        $request->setCurrentPage(2);
        $request->setPageSize(12);
        $request->setFilterGroups([
            (new FilterGroup())->setFilters([(new Filter())->setField('color')->setValue(['3'])]),
            (new FilterGroup())->setFilters([(new Filter())->setField('category_ids')->setValue(17)]),
            (new FilterGroup())->setFilters([(new Filter())->setField('size')->setValue(['30'])]),
            (new FilterGroup())->setFilters([
                (new Filter())->setField(ManualOrder::CRITERION)->setValue(new ManualOrder([12, 14])),
            ]),
        ]);
        $search = $this->createMock(SearchInterface::class);
        $result = $this->createStub(SearchResultInterface::class);
        $result->method('getTotalCount')->willReturn(4);
        $search->expects(self::once())->method('search')
            ->willReturnCallback(static function (SearchCriteria $criteria) use ($result) {
                $filters = array_map(
                    static fn (FilterGroup $group): Filter => $group->getFilters()[0],
                    $criteria->getFilterGroups()
                );
                self::assertSame(
                    ['category_ids', 'size', 'color'],
                    array_map(static fn (Filter $filter) => $filter->getField(), $filters)
                );
                self::assertSame(['9', '12'], $filters[2]->getValue());
                self::assertSame('in', $filters[2]->getConditionType());
                self::assertSame(0, $criteria->getPageSize());
                return $result;
            });
        $counts = new Counts($search);
        self::assertNull($counts->get('color', ['9', '12']));
        $counts->remember($request);
        self::assertSame(4, $counts->get('color', ['9', '12']));
        self::assertSame(4, $counts->get('color', ['9', '12']));
        self::assertSame(['3'], $request->getFilterGroups()[0]->getFilters()[0]->getValue());
        self::assertSame(12, $request->getPageSize());
        self::assertFalse($counts->isCounting());
    }

    public function testGroupedCountsKeepIndexedCategorySelectionWithoutReplacingListingAggregations(): void
    {
        $di = simplexml_load_file(dirname(__DIR__, 2) . '/etc/frontend/di.xml');
        $orders = [];
        foreach ($di->xpath('//plugin[@sortOrder]') as $plugin) {
            $orders[(string) $plugin['name']] = (int) $plugin['sortOrder'];
        }
        self::assertLessThan($orders['kramkit_group_search'], $orders['kramkit_multiselect_search_criteria']);
        self::assertLessThan($orders['kramkit_categories_search'], $orders['kramkit_group_search']);
        self::assertLessThan($orders['kramkit_group_count'], $orders['kramkit_categories_query']);

        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('isSetFlag')->willReturn(true);
        $scopeConfig->method('getValue')
            ->willReturn('{"warm":{"attribute":"color","members":[9,12],"label":"Warm"}}');
        $stores = $this->createStub(StoreManagerInterface::class);
        $stores->method('getStore')->willReturn($this->createStub(Store::class));
        $navigation = new Config($scopeConfig);
        $settings = new PresentationSettings($scopeConfig);
        $hierarchy = new Hierarchy(
            $this->createStub(CategoryRepositoryInterface::class),
            $this->createStub(CollectionFactory::class)
        );
        $request = $this->createStub(Http::class);
        $request->method('getFullActionName')->willReturn('catalogsearch_result_index');
        $search = $this->createMock(SearchInterface::class);
        $facets = new FacetCounts($search);
        $counts = new Counts($search);
        $groups = new SearchCounts(
            $navigation,
            new GroupSettings($scopeConfig, $navigation, $stores),
            $counts,
            $facets,
            $request
        );
        $categories = new CategoryQuery(
            $navigation,
            $settings,
            new CategoryTree($settings, $hierarchy, $stores),
            $facets,
            $request
        );
        $mapper = $this->createStub(Mapper::class);
        $searchRequest = $this->createStub(RequestInterface::class);
        $searchRequest->method('getName')->willReturn('quick_search_container');
        $categoryScope = new CategoryScope([24], [24, 25], false);
        $listing = (new SearchCriteria())->setFilterGroups([
            (new FilterGroup())->setFilters([(new Filter())->setField('search_term')->setValue('trail')]),
            (new FilterGroup())->setFilters([(new Filter())->setField('color')->setValue(['3'])]),
            (new FilterGroup())->setFilters([(new Filter())->setField(CategoryScope::FIELD)->setValue($categoryScope)]),
        ]);
        $listing->setRequestName('quick_search_container');
        $listing->setPageSize(12);

        $mappedBody = static fn (): array => ['body' => ['query' => ['term' => ['search_term' => 'trail']]]];
        $groups->beforeSearch($search, $listing);
        $categories->aroundSearch($search, static function () use ($categories, $mapper, $mappedBody, $searchRequest) {
            $body = $categories->afterBuildQuery($mapper, $mappedBody(), $searchRequest)['body'];
            self::assertArrayHasKey(CategoryScope::BUCKET, $body['aggregations']);
        }, $listing);

        $result = $this->createStub(SearchResultInterface::class);
        $result->method('getTotalCount')->willReturn(4);
        $search->expects(self::once())->method('search')->willReturnCallback(
            static function (SearchCriteria $criteria) use (
                $search,
                $groups,
                $categories,
                $mapper,
                $mappedBody,
                $searchRequest,
                $result
            ) {
                $groups->beforeSearch($search, $criteria);
                return $categories->aroundSearch($search, static function (SearchCriteria $coreCriteria) use (
                    $categories,
                    $mapper,
                    $mappedBody,
                    $searchRequest,
                    $groups,
                    $result
                ) {
                    $filters = [];
                    foreach ($coreCriteria->getFilterGroups() as $group) {
                        foreach ($group->getFilters() as $filter) {
                            $filters[$filter->getField()] = $filter->getValue();
                        }
                    }
                    self::assertSame(['search_term' => 'trail', 'color' => ['9', '12']], $filters);
                    $withCategory = $categories->afterBuildQuery($mapper, $mappedBody(), $searchRequest);
                    $query = $groups->afterBuildQuery($mapper, $withCategory, $searchRequest);
                    self::assertSame(
                        [['terms' => ['category_ids' => [24]]]],
                        $query['body']['query']['bool']['filter']
                    );
                    self::assertArrayNotHasKey('aggregations', $query['body']);
                    self::assertTrue($query['track_total_hits']);
                    return $result;
                }, $criteria);
            }
        );
        self::assertSame(4, $counts->get('color', ['9', '12']));
        self::assertSame(4, $counts->get('color', ['9', '12']));
    }

    public function testAllRequiresOneMemberOfEachGroupAndEveryIndependentOption(): void
    {
        $matched = Rules::decode('{"warm":{"attribute":"color","members":[9,12],"label":"Warm"},'
            . '"cool":{"attribute":"color","members":[4,5],"label":"Cool"}}')['color'];
        $all = Rules::clauses([4, 5, 9, 12, 20], $matched);
        $body = ['query' => ['term' => ['category_ids' => 12]]];
        $query = (new Query())->apply($body, [], ['color' => [4, 5, 9, 12, 20]], ['color' => $all]);
        self::assertSame([
            ['terms' => ['color' => [9, 12]]],
            ['terms' => ['color' => [4, 5]]],
            ['term' => ['color' => 20]],
        ], $query['query']['bool']['filter']);
    }

    #[DataProvider('invalidGroups')]
    public function testRejectsInvalidGroups(string $json): void
    {
        $this->expectException(InvalidArgumentException::class);
        Rules::decode($json);
    }

    public static function invalidGroups(): array
    {
        return [
            ['{"one":{"attribute":"color","members":[2],"label":"One"}}'],
            ['{"one":{"attribute":"color","members":[2,2],"label":"One"}}'],
            ['{"one":{"attribute":"color","members":[2,3],"label":"One"}'
                . ',"two":{"attribute":"color","members":[3,4],"label":"Two"}}'],
            ['{"one":{"attribute":"color","members":[2,3],"label":"One","color":"url(https://test.invalid)"}}'],
            ['{"one":{"attribute":"color","members":[2,3],"label":"One","alias":"one/two"}}'],
        ];
    }
}
