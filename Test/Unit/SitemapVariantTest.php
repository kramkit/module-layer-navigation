<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Test\Unit;

use KramKit\LayerNavigation\Model\Config;
use KramKit\LayerNavigation\Model\Content\Settings;
use KramKit\LayerNavigation\Model\Content\Sitemap;
use KramKit\LayerNavigation\Model\Facet\FacetCounts;
use KramKit\LayerNavigation\Model\FriendlyUrl\Conflicts;
use KramKit\LayerNavigation\Model\FriendlyUrl\Filters;
use KramKit\LayerNavigation\Model\FriendlyUrl\Settings as FriendlySettings;
use KramKit\LayerNavigation\Model\FriendlyUrl\Transport;
use KramKit\LayerNavigation\Model\Group\Settings as GroupSettings;
use KramKit\LayerNavigation\Model\Range\Config as RangeConfig;
use KramKit\LayerNavigation\Model\Range\PriceUnion;
use KramKit\LayerNavigation\Model\Range\Statistics;
use KramKit\LayerNavigation\Model\Special\Facets;
use KramKit\LayerNavigation\Model\Variant\Attributes;
use KramKit\LayerNavigation\Model\Variant\Query;
use KramKit\LayerNavigation\Plugin\Search\VariantQueries;
use Magento\Catalog\Api\CategoryRepositoryInterface;
use Magento\Catalog\Model\Category;
use Magento\Catalog\Model\Product\Visibility;
use Magento\Catalog\Model\ResourceModel\Eav\Attribute;
use Magento\Catalog\Model\ResourceModel\Product\Attribute\CollectionFactory as AttributeCollectionFactory;
use Magento\CatalogSearch\Model\Layer\Category\ItemCollectionProvider;
use Magento\CatalogSearch\Model\ResourceModel\Fulltext\Collection;
use Magento\Eav\Model\Config as Eav;
use Magento\Eav\Model\Entity\Attribute\Source\AbstractSource;
use Magento\Elasticsearch\Model\Adapter\FieldMapperInterface;
use Magento\Framework\Api\Filter;
use Magento\Framework\Api\Search\FilterGroup;
use Magento\Framework\Api\Search\SearchCriteria;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Http\Context;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\RequestInterface as AppRequest;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DataObject;
use Magento\Framework\EntityManager\MetadataPool;
use Magento\Framework\Search\RequestInterface;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use Magento\Framework\UrlInterface;
use Magento\OpenSearch\SearchAdapter\Mapper;
use Magento\Search\Api\SearchInterface;
use Magento\Sitemap\Model\ResourceModel\Catalog\Category as CategoryResource;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use Magento\UrlRewrite\Model\UrlFinderInterface;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionProperty;

final class SitemapVariantTest extends TestCase
{
    public function testSitemapOmitsIncompatibleChildrenAndKeepsMatchingLanding(): void
    {
        $scope = $this->createStub(ScopeConfigInterface::class);
        $scope->method('isSetFlag')->willReturnCallback(
            static fn (string $path): bool => in_array(
                $path,
                ['kramkit_navigation/general/enabled', 'kramkit_navigation/content/enabled'],
                true
            )
        );
        $scope->method('getValue')->willReturnCallback(
            static fn (string $path): string => match ($path) {
                'kramkit_navigation/content/landings' => '{
                    "incompatible":{
                        "category":4,"conditions":{"kk_tone":[4],"kk_fit":[15]},
                        "strict":true,"sitemap":true,"canonical":"current","robots":"INDEX,FOLLOW"
                    },
                    "compatible":{
                        "category":4,"conditions":{"kk_tone":[4],"kk_fit":[14]},
                        "strict":true,"sitemap":true,"canonical":"inherit","robots":"INDEX,FOLLOW",
                        "canonical_path":"kramkit-trail.html?kk_tone=4&kk_fit=14"
                    }
                }',
                default => '',
            }
        );

        $store = $this->createStub(Store::class);
        $current = 5;
        $store->method('getId')->willReturnCallback(static function () use (&$current): int {
            return $current;
        });
        $stores = $this->createMock(StoreManagerInterface::class);
        $stores->method('getStore')->willReturn($store);
        $stores->expects(self::exactly(2))->method('setCurrentStore')->willReturnCallback(
            static function (int $storeId) use (&$current): void {
                $current = $storeId;
            }
        );

        $category = (new ReflectionClass(Category::class))->newInstanceWithoutConstructor();
        $category->setData(['entity_id' => 4, 'display_mode' => Category::DM_PRODUCT, 'is_anchor' => true]);
        $repository = $this->createMock(CategoryRepositoryInterface::class);
        $repository->expects(self::exactly(2))->method('get')->with(4, 2)->willReturn($category);
        $categoryResource = $this->createMock(CategoryResource::class);
        $categoryResource->expects(self::once())->method('getCollection')->with(2)->willReturn([
            4 => new DataObject(['url' => 'kramkit-trail.html']),
        ]);

        $source = $this->createStub(AbstractSource::class);
        $source->method('getAllOptions')->willReturn([['value' => 4], ['value' => 14], ['value' => 15]]);
        $attribute = $this->createStub(Attribute::class);
        $attribute->method('getId')->willReturn(10);
        $attribute->method('getIsFilterable')->willReturn(1);
        $attribute->method('getFrontendInput')->willReturn('select');
        $attribute->method('getSource')->willReturn($source);
        $eav = $this->createStub(Eav::class);
        $eav->method('getAttribute')->willReturn($attribute);

        $visibility = $this->createStub(Visibility::class);
        $visibility->method('getVisibleInCatalogIds')->willReturn([2, 4]);
        $collections = $this->createMock(ItemCollectionProvider::class);
        $collections->expects(self::exactly(2))->method('getCollection')->with($category)
            ->willReturnOnConsecutiveCalls(
                $this->collection(15, 0),
                $this->collection(14, 1)
            );
        $config = new Config($scope);
        $settings = new Settings($scope);
        $filters = new Filters($eav, $config);
        $friendly = new FriendlySettings(
            $scope,
            $config,
            $settings,
            new GroupSettings($scope, $config, $stores),
            $this->createStub(AttributeCollectionFactory::class)
        );
        $transport = new Transport(
            $friendly,
            $filters,
            new Conflicts($this->createStub(ResourceConnection::class), $stores),
            $this->createStub(Http::class),
            $this->createStub(UrlInterface::class)
        );
        $sitemap = new Sitemap(
            $scope,
            $settings,
            $categoryResource,
            $repository,
            $collections,
            $visibility,
            $filters,
            $friendly,
            $transport,
            $stores,
            $this->createStub(UrlFinderInterface::class)
        );

        $items = $sitemap->getItems(2);
        self::assertCount(1, $items);
        self::assertSame('kramkit-trail.html?kk_fit=14&kk_tone=4', $items[0]->getUrl());
        self::assertSame(5, $current);
    }

    public function testNonHttpSearchChecksBothAxesOnTheSameChildOnlyForTheMarkedStore(): void
    {
        $scope = $this->createStub(ScopeConfigInterface::class);
        $scope->method('isSetFlag')->willReturn(true);
        $request = $this->createStub(AppRequest::class);
        $store = $this->createStub(Store::class);
        $store->method('getId')->willReturn(2);
        $stores = $this->createStub(StoreManagerInterface::class);
        $stores->method('getStore')->willReturn($store);
        $attributes = new Attributes(
            $this->createStub(ResourceConnection::class),
            $this->createStub(MetadataPool::class)
        );
        (new ReflectionProperty(Attributes::class, 'codes'))->setValue($attributes, ['kk_tone' => 71, 'kk_fit' => 72]);
        $config = new Config($scope);
        $search = $this->createStub(SearchInterface::class);
        $interceptor = new VariantQueries(
            new Facets(
                $config,
                $request,
                $this->createStub(Context::class),
                $this->createStub(TimezoneInterface::class)
            ),
            new FacetCounts($search),
            $attributes,
            new PriceUnion($this->createStub(FieldMapperInterface::class)),
            $config,
            $request,
            new Query(),
            $stores,
            new \KramKit\LayerNavigation\Model\Brand\IndexedCounts(),
            new GroupSettings($scope, $config, $stores),
            new Statistics(new RangeConfig($scope, $config), $this->createStub(FieldMapperInterface::class))
        );
        $mapper = $this->createStub(Mapper::class);
        $indexRequest = $this->createStub(RequestInterface::class);
        $indexRequest->method('getName')->willReturn('catalog_view_container');
        $body = ['body' => ['query' => ['term' => ['category_ids' => 4]]]];
        $render = fn (SearchCriteria $criteria): array => $interceptor->aroundSearch(
            $search,
            fn (): array => $interceptor->afterBuildQuery($mapper, $body, $indexRequest),
            $criteria
        );

        $variants = [['kk_tone' => 4, 'kk_fit' => 14], ['kk_tone' => 5, 'kk_fit' => 15]];
        foreach ([15 => [], 14 => [$variants[0]]] as $fit => $expected) {
            $result = $render($this->criteria($fit, '2'));
            $nested = $result['body']['query']['bool']['filter'][0]['bool']['should'][1]['nested'];
            self::assertSame('kramkit_variants', $nested['path']);
            $terms = array_map(
                static fn (array $clause): array => $clause['bool']['should'][1]['terms'],
                $nested['query']['bool']['filter']
            );
            self::assertSame([['kramkit_variants.kk_tone' => [4]], ['kramkit_variants.kk_fit' => [$fit]]], $terms);
            $matches = array_filter($variants, static function (array $child) use ($terms): bool {
                foreach ($terms as $term) {
                    $key = array_key_first($term);
                    $axis = substr($key, strlen('kramkit_variants.'));
                    if (!in_array($child[$axis], $term[$key], true)) {
                        return false;
                    }
                }
                return true;
            });
            self::assertSame($expected, array_values($matches));
        }
        self::assertSame($body, $render($this->criteria(14, '5')));
        self::assertSame($body, $render($this->criteria(14, null)));
    }

    private function collection(int $fit, int $size): Collection
    {
        $collection = $this->createMock(Collection::class);
        $collection->expects(self::once())->method('addStoreFilter')->with(2)->willReturnSelf();
        $collection->expects(self::once())->method('setVisibility')->with([2, 4])->willReturnSelf();
        $collection->expects(self::once())->method('setPageSize')->with(1)->willReturnSelf();
        $conditions = [];
        $collection->expects(self::exactly(3))->method('addFieldToFilter')->willReturnCallback(
            static function (string $field, string $value) use (&$conditions, $collection): Collection {
                $conditions[$field] = $value;
                return $collection;
            }
        );
        $collection->expects(self::once())->method('getSize')->willReturnCallback(
            static function () use (&$conditions, $fit, $size): int {
                self::assertSame(
                    [Sitemap::SEARCH_MARKER => '2', 'kk_tone' => '4', 'kk_fit' => (string) $fit],
                    $conditions
                );
                return $size;
            }
        );
        return $collection;
    }

    private function criteria(int $fit, ?string $store): SearchCriteria
    {
        $criteria = new SearchCriteria();
        $criteria->setRequestName('catalog_view_container')->setPageSize(1);
        $filters = [
            (new Filter())->setField('category_ids')->setValue(4),
            (new Filter())->setField('kk_tone')->setValue('4'),
            (new Filter())->setField('kk_fit')->setValue((string) $fit),
        ];
        if ($store !== null) {
            $filters[] = (new Filter())->setField(Sitemap::SEARCH_MARKER)->setValue($store);
        }
        $criteria->setFilterGroups([(new FilterGroup())->setFilters($filters)]);
        return $criteria;
    }
}
