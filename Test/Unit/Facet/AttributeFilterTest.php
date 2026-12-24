<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Test\Unit\Facet;

use KramKit\LayerNavigation\Model\Config;
use KramKit\LayerNavigation\Model\Facet\Selection;
use KramKit\LayerNavigation\Model\Group\Settings as GroupSettings;
use KramKit\LayerNavigation\Plugin\Facet\AttributeFilter;
use Magento\Catalog\Model\Layer;
use Magento\Catalog\Model\Layer\Filter\Item;
use Magento\Catalog\Model\Layer\Filter\ItemFactory;
use Magento\Catalog\Model\Layer\State;
use Magento\Catalog\Model\ResourceModel\Eav\Attribute as EavAttribute;
use Magento\CatalogSearch\Model\Layer\Filter\Attribute;
use Magento\CatalogSearch\Model\ResourceModel\Fulltext\Collection;
use Magento\Eav\Model\Entity\Attribute\Frontend\DefaultFrontend;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Filter\StripTags;
use Magento\Framework\UrlInterface;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Theme\Block\Html\Pager;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class AttributeFilterTest extends TestCase
{
    #[DataProvider('multiselectRoutes')]
    public function testValidOptionIdsBecomeIndividualSelections(string $route, string $input): void
    {
        $collection = $this->createMock(Collection::class);
        $collection->expects($this->once())->method('addFieldToFilter')->with(
            'color',
            self::callback(static function (Selection $selection): bool {
                return $selection->values() === ['12', '18'];
            })
        );
        $state = new State();
        $filter = $this->filter($collection, $state, $input, [
            ['value' => '', 'label' => 'Choose'],
            ['value' => '12', 'label' => 'Blue'],
            ['value' => '18', 'label' => 'Green'],
            ['value' => '24', 'label' => 'Black'],
        ]);

        $request = $this->createStub(Http::class);
        $request->method('getFullActionName')->willReturn($route);
        $request->method('getParam')->willReturn('18,0,12,12,-13,unknown,999,012');
        $plugin = $this->plugin();

        self::assertSame($filter, $plugin->aroundApply($filter, fn () => self::fail('Native apply ran'), $request));
        self::assertSame(
            ['12', '18'],
            array_map(static fn (Item $item): string => $item->getValue(), $state->getFilters())
        );
        $items = $plugin->afterGetItems($filter, [$this->item(['value' => '24', 'count' => 5])]);
        self::assertSame(['24', '12', '18'], array_map(static fn (Item $item): string => $item->getValue(), $items));
        self::assertSame([false, true, true], array_map(
            static fn (Item $item): bool => $item->getData(Selection::ITEM_SELECTED),
            $items
        ));
    }

    public static function multiselectRoutes(): array
    {
        return [
            'category select' => ['catalog_category_view', 'select'],
            'search multiselect' => ['catalogsearch_result_index', 'multiselect'],
        ];
    }

    public function testGroupedStateUsesStoreLabelAndRemovesAllRealMembers(): void
    {
        $collection = $this->createMock(Collection::class);
        $collection->expects($this->once())->method('addFieldToFilter')->with(
            'color',
            self::callback(static fn (Selection $selection): bool => $selection->values() === ['12', '18', '24'])
        );
        $state = new State();
        $filter = $this->filter($collection, $state, 'multiselect', [
            ['value' => '12', 'label' => 'Blue'],
            ['value' => '18', 'label' => 'Green'],
            ['value' => '24', 'label' => 'Black'],
        ]);
        $request = $this->createStub(Http::class);
        $request->method('getFullActionName')->willReturn('catalog_category_view');
        $request->method('getParam')->willReturn('12,18,24');
        $plugin = $this->plugin(groups: <<<'JSON'
            {"cool":{"attribute":"color","members":[12,18],"label":"Cool","labels":{"outlet":"Outlet Cool Tones"}},
             "inactive":{"attribute":"color","members":[12,24],"label":"Inactive","enabled":false}}
            JSON);

        $plugin->aroundApply($filter, fn () => self::fail('Native apply ran'), $request);
        $items = $state->getFilters();
        self::assertCount(2, $items);
        self::assertSame('Outlet Cool Tones', $items[0]->getLabel());
        self::assertSame('Black', $items[1]->getLabel());
        $selection = $items[0]->getData(Selection::ITEM_SELECTION);
        self::assertSame('24', $selection->queryValue($items[0]->getValue(), true));
    }

    #[DataProvider('invalidParameters')]
    public function testInvalidParametersLeaveTheFacetUnfiltered(mixed $value): void
    {
        $collection = $this->createMock(Collection::class);
        $collection->expects($this->never())->method('addFieldToFilter');
        $state = new State();
        $filter = $this->filter($collection, $state, 'select', [['value' => '12', 'label' => 'Blue']]);
        $request = $this->createStub(Http::class);
        $request->method('getFullActionName')->willReturn('catalog_category_view');
        $request->method('getParam')->willReturn($value);

        $plugin = $this->plugin();
        self::assertSame($filter, $plugin->aroundApply($filter, fn () => self::fail('Native apply ran'), $request));
        self::assertSame([], $state->getFilters());
    }

    public static function invalidParameters(): array
    {
        return [
            'array parameter' => [['12']],
            'unknown and malformed IDs' => ['999,-12,12x,0,1.2,2e1'],
            'oversized parameter' => ['12,' . str_repeat('9', 4097)],
            'too many values' => [str_repeat('12,', Selection::MAX_VALUES) . '12'],
        ];
    }

    public function testCustomZeroOptionRetainsNativeBehavior(): void
    {
        $collection = $this->createMock(Collection::class);
        $collection->expects($this->never())->method('addFieldToFilter');
        $filter = $this->filter($collection, new State(), 'select', [
            ['value' => 0, 'label' => 'Custom value'],
            ['value' => '12', 'label' => 'Blue'],
        ]);
        $request = $this->createStub(Http::class);
        $request->method('getFullActionName')->willReturn('catalog_category_view');
        $request->method('getParam')->willReturn('0');
        $native = $this->createStub(Attribute::class);

        self::assertSame($native, $this->plugin()->aroundApply($filter, fn () => $native, $request));
        self::assertNull($filter->getData(Selection::ITEM_SELECTION));
    }

    public static function disabledConfigurations(): array
    {
        return [['none', true], ['all', false]];
    }

    #[DataProvider('disabledConfigurations')]
    public function testDisabledModeDefersToMagento(string $mode, bool $enabled): void
    {
        $request = $this->createStub(Http::class);
        $request->method('getFullActionName')->willReturn('catalog_category_view');
        $filter = $this->createStub(Attribute::class);
        $filter->method('getRequestVar')->willReturn('color');
        $native = $this->createStub(Attribute::class);

        $plugin = $this->plugin($mode, $enabled);
        self::assertSame($native, $plugin->aroundApply($filter, fn () => $native, $request));
        $items = [$this->item(['value' => '12'])];
        self::assertSame($items, $plugin->afterGetItems($filter, $items));
        self::assertNull($items[0]->getData(Selection::ITEM_SELECTED));
    }

    private function filter(Collection $collection, State $state, string $input, array $options): Attribute
    {
        $layer = $this->createStub(Layer::class);
        $layer->method('getProductCollection')->willReturn($collection);
        $layer->method('getState')->willReturn($state);
        $frontend = $this->createStub(DefaultFrontend::class);
        $frontend->method('getSelectOptions')->willReturn($options);
        $attribute = $this->createStub(EavAttribute::class);
        $attribute->method('getAttributeCode')->willReturn('color');
        $attribute->method('getFrontendInput')->willReturn($input);
        $attribute->method('getFrontend')->willReturn($frontend);
        $filter = $this->getMockBuilder(Attribute::class)->disableOriginalConstructor()
            ->onlyMethods(['getLayer', 'getAttributeModel'])->getMock();
        $filter->expects($this->once())->method('getLayer')->willReturn($layer);
        $filter->method('getAttributeModel')->willReturn($attribute);
        $filter->setRequestVar('color');

        return $filter;
    }

    private function plugin(string $mode = 'all', bool $enabled = true, string $groups = ''): AttributeFilter
    {
        $scope = $this->createStub(ScopeConfigInterface::class);
        $scope->method('isSetFlag')->willReturn($enabled);
        $scope->method('getValue')->willReturnCallback(static fn (string $path): string =>
            $path === 'kramkit_navigation/grouping/groups' ? $groups : $mode);
        $factory = $this->createStub(ItemFactory::class);
        $factory->method('create')->willReturnCallback(fn ($args): Item => $this->item($args['data']));
        $stripTags = $this->createStub(StripTags::class);
        $stripTags->method('filter')->willReturnArgument(0);
        $store = $this->createStub(Store::class);
        $store->method('getCode')->willReturn('outlet');
        $stores = $this->createStub(StoreManagerInterface::class);
        $stores->method('getStore')->willReturn($store);

        $config = new Config($scope);
        return new AttributeFilter(
            $config,
            $factory,
            $stripTags,
            new GroupSettings($scope, $config, $stores)
        );
    }

    private function item(array $data): Item
    {
        return new Item($this->createStub(UrlInterface::class), $this->createStub(Pager::class), $data);
    }
}
