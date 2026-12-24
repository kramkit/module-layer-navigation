<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Test\Unit;

use KramKit\LayerNavigation\Model\Content\Composition;
use KramKit\LayerNavigation\Model\Content\ListingLinks;
use KramKit\LayerNavigation\Model\Content\ListingState;
use KramKit\LayerNavigation\Model\Facet\ListingUrl;
use KramKit\LayerNavigation\Model\Presentation\CategoryScope;
use KramKit\LayerNavigation\Model\Presentation\CategoryTree;
use KramKit\LayerNavigation\Model\Presentation\Hierarchy;
use KramKit\LayerNavigation\Model\Presentation\Settings;
use Magento\Catalog\Model\Category;
use Magento\Catalog\Model\Layer;
use Magento\Catalog\Model\Layer\Filter\Item;
use Magento\CatalogSearch\Model\Layer\Filter\Attribute;
use Magento\CatalogSearch\Model\Layer\Filter\Price;
use Magento\CatalogSearch\Model\ResourceModel\Fulltext\Collection;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\UrlInterface;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Theme\Block\Html\Pager;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionProperty;
use WeakMap;

final class ContentListingStateTest extends TestCase
{
    public function testAppliedCategoriesAffectStrictLandingCanonicalAndNavigation(): void
    {
        $category = $this->createStub(Category::class);
        $category->method('getId')->willReturn(4);
        $layer = $this->createStub(Layer::class);
        $layer->method('getCurrentCategory')->willReturn($category);
        $collection = $this->createStub(Collection::class);
        $layer->method('getProductCollection')->willReturn($collection);
        $url = $this->createStub(UrlInterface::class);
        $url->method('getUrl')->willReturnCallback(static function (string $path, array $options): string {
            $query = array_filter($options['_query'] ?? [], static fn (mixed $value): bool => $value !== null);
            return ListingLinks::target('/trail.html', $query + ['color' => '9']);
        });
        $pager = $this->createStub(Pager::class);
        $pager->method('getPageVarName')->willReturn('p');
        $color = $this->createStub(Attribute::class);
        $color->method('getRequestVar')->willReturn('color');
        $item = new Item($url, $pager, ['value' => '9', 'label' => 'Amber', 'filter' => $color]);
        $layer->method('getState')->willReturn(new Layer\State(['filters' => [$item]]));

        $tree = $this->tree();
        $scopes = new WeakMap();
        $scopes[$collection] = new CategoryScope([72, 75], [72, 75, 89], false);
        (new ReflectionProperty(CategoryTree::class, 'scopes'))->setValue($tree, $scopes);
        $state = new ListingState($tree, new ListingUrl($url, $pager));
        $applied = $state->applied($layer);
        self::assertSame(['color' => ['9'], 'kk_categories' => ['72', '75']], $applied);
        self::assertSame([], Composition::landing(['amber' => [
            'category' => 4, 'conditions' => ['color' => ['9']], 'strict' => true,
        ]], 4, $applied));
        self::assertSame('/trail.html?color=9&kk_categories=72%2C75&p=2', ListingLinks::canonical(
            'current',
            '/trail.html',
            '/trail.html',
            ListingLinks::filters($applied),
            [],
            'p',
            2
        ));
        $active = $state->active($layer);
        self::assertCount(3, $active);
        self::assertSame([
            'code' => 'kk_categories',
            'label' => 'Day hikes',
            'value' => '72',
            'remove' => '/trail.html?color=9&kk_categories=75',
        ], $active[1]);
        self::assertSame([
            'code' => 'kk_categories',
            'label' => 'Expeditions',
            'value' => '75',
            'remove' => '/trail.html?color=9&kk_categories=72',
        ], $active[2]);
    }

    public function testCollectionWithoutAnAcceptedCategoryScopeDoesNotReportCategoryState(): void
    {
        $collection = $this->createStub(Collection::class);
        $layer = $this->createStub(Layer::class);
        $layer->method('getProductCollection')->willReturn($collection);
        $url = $this->createStub(UrlInterface::class);
        $url->method('getUrl')->willReturn('/trail.html');
        $pager = $this->createStub(Pager::class);
        $pager->method('getPageVarName')->willReturn('p');
        $filter = $this->createStub(Price::class);
        $filter->method('getRequestVar')->willReturn('price');
        $item = new Item($url, $pager, ['value' => ['10', '20'], 'label' => '$10–$20', 'filter' => $filter]);
        $layer->method('getState')->willReturn(new Layer\State(['filters' => [$item]]));
        $state = new ListingState($this->tree(), new ListingUrl($url, $pager));
        self::assertSame(['price' => ['10-20']], $state->applied($layer));
        self::assertSame(['10', '20'], $state->active($layer)[0]['value']);
        self::assertCount(1, $state->active($layer));
    }

    private function tree(): CategoryTree
    {
        $store = $this->createStub(Store::class);
        $store->method('getId')->willReturn(2);
        $stores = $this->createStub(StoreManagerInterface::class);
        $stores->method('getStore')->willReturn($store);
        $tree = new CategoryTree(
            new Settings($this->createStub(ScopeConfigInterface::class)),
            (new ReflectionClass(Hierarchy::class))->newInstanceWithoutConstructor(),
            $stores
        );
        (new ReflectionProperty(CategoryTree::class, 'trees'))->setValue($tree, ['2:4' => [
            ['id' => 72, 'label' => 'Day hikes', 'children' => [
                ['id' => 75, 'label' => 'Expeditions', 'children' => []],
            ]],
        ]]);
        return $tree;
    }
}
