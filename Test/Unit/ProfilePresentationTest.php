<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Test\Unit;

use KramKit\LayerNavigation\Model\Analytics\AdaptiveOrder;
use KramKit\LayerNavigation\Model\Config;
use KramKit\LayerNavigation\Model\Content\Rules as ContentRules;
use KramKit\LayerNavigation\Model\Content\Settings as ContentSettings;
use KramKit\LayerNavigation\Model\Facet\Selection;
use KramKit\LayerNavigation\Model\Options;
use KramKit\LayerNavigation\Model\Presentation\Settings;
use KramKit\LayerNavigation\Model\Profile\Definition;
use KramKit\LayerNavigation\Model\Profile\NavigationFilters;
use KramKit\LayerNavigation\Model\Special\Filter as SpecialFilter;
use Magento\Catalog\Helper\Data as Catalog;
use Magento\Catalog\Model\Category;
use Magento\Catalog\Model\Layer;
use Magento\Catalog\Model\Layer\Filter\Item;
use Magento\Catalog\Model\Layer\Filter\Item\DataBuilder;
use Magento\Catalog\Model\Layer\Filter\ItemFactory;
use Magento\Catalog\Model\ResourceModel\Eav\Attribute as AttributeModel;
use Magento\CatalogSearch\Model\Layer\Filter\Attribute;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Locale\ResolverInterface;
use Magento\Framework\UrlInterface;
use Magento\LayeredNavigation\Block\Navigation;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Swatches\Helper\Data as Swatches;
use Magento\Swatches\Helper\Media;
use Magento\Theme\Block\Html\Pager;
use PHPUnit\Framework\TestCase;

final class ProfilePresentationTest extends TestCase
{
    public function testFeaturedOptionsAndStableCountSort(): void
    {
        $scope = $this->scope(['color' => [
            'sort' => 'count', 'featured' => [4], 'counts' => 'no', 'swatches' => 'no',
            'limit' => 1, 'search_threshold' => 2, 'list_size' => 'compact', 'help_text' => 'Choose a finish',
        ]]);
        $catalog = $this->createStub(Catalog::class);
        $catalog->method('shouldDisplayProductCountOnLayer')->willReturn(true);
        $options = new Options(
            new Config($scope),
            $catalog,
            $this->createStub(Swatches::class),
            $this->createStub(Media::class),
            $this->createStub(ResolverInterface::class),
            new ContentSettings($scope)
        );
        $filter = $this->createStub(Attribute::class);
        $attribute = $this->createStub(AttributeModel::class);
        $attribute->method('getFrontendInput')->willReturn('select');
        $filter->method('getAttributeModel')->willReturn($attribute);
        $filter->method('getRequestVar')->willReturn('color');
        $filter->method('getName')->willReturn('Color');
        $filter->method('getItems')->willReturn([
            $this->item(6, 7),
            $this->item(9, 7),
            $this->item(12, 0, true),
            $this->item(4, 2),
        ]);
        $result = $options->build($filter);
        self::assertSame(['9', '4', '6', '12'], array_column($result['items'], 'value'));
        self::assertSame([true, true, false, false], array_column($result['items'], 'featured'));
        self::assertSame('/category?color=12', $result['items'][3]['url']);
        self::assertTrue($result['items'][3]['selected']);
        self::assertFalse($result['showCounts']);
        self::assertSame(1, $result['limit']);
        self::assertSame(2, $result['searchThreshold']);
        self::assertSame('compact', $result['listSize']);
        self::assertSame('Choose a finish', $result['helpText']);
        self::assertFalse($result['nofollow']);
    }

    public function testImageAndTextSwatchModesAndFeaturedOnlyDefault(): void
    {
        $swatches = $this->createStub(Swatches::class);
        $swatches->method('isSwatchAttribute')->willReturn(true);
        $swatches->method('getSwatchesByOptionsId')->willReturn([
            9 => ['type' => \Magento\Swatches\Model\Swatch::SWATCH_TYPE_TEXTUAL, 'value' => 'Nine'],
            6 => ['type' => \Magento\Swatches\Model\Swatch::SWATCH_TYPE_VISUAL_COLOR, 'value' => '#000'],
        ]);
        $filter = $this->filter('color', 4);
        $filter->method('getItems')->willReturn([$this->item(6, 7), $this->item(9, 7)]);
        $catalog = $this->createStub(Catalog::class);
        $catalog->method('shouldDisplayProductCountOnLayer')->willReturn(true);
        $media = $this->createStub(Media::class);
        $locale = $this->createStub(ResolverInterface::class);

        $scope = $this->scope(['color' => ['display' => 'images', 'expansion' => 'always']]);
        $options = new Options(new Config($scope), $catalog, $swatches, $media, $locale, new ContentSettings($scope));
        $images = $options->build($filter);
        self::assertTrue($images['featuredOnly']);
        self::assertSame('always', $images['expansion']);
        self::assertSame([null, ['type' => 'color', 'value' => '#000']], array_column($images['items'], 'swatch'));

        $scope = $this->scope(['color' => ['display' => 'text_swatches', 'limit' => 0]]);
        $options = new Options(new Config($scope), $catalog, $swatches, $media, $locale, new ContentSettings($scope));
        $tiles = $options->build($filter);
        self::assertFalse($tiles['featuredOnly']);
        self::assertSame(
            [['type' => 'text', 'value' => 'Nine'], ['type' => 'text', 'value' => 'Option 6']],
            array_column($tiles['items'], 'swatch')
        );
    }

    public function testAttributePanelOverridesFollowEachPanelAndFallback(): void
    {
        $scope = $this->scope([
            'size' => ['placement' => 'both', 'side_position' => 1, 'top_position' => 30],
            'color' => ['placement' => 'top', 'top_position' => 1],
        ]);
        $plugin = new NavigationFilters(
            new Config($scope),
            new Settings($scope),
            $this->createStub(AdaptiveOrder::class)
        );
        $panel = 'sidebar';
        $fallback = false;
        $navigation = $this->createStub(Navigation::class);
        $navigation->method('getData')->willReturnCallback(
            static function (string $key) use (&$panel, &$fallback): mixed {
                return $key === 'kk_filter_panel' ? $panel : $fallback;
            }
        );
        $request = $this->createStub(Http::class);
        $request->method('getFullActionName')->willReturn('catalogsearch_result_index');
        $navigation->method('getRequest')->willReturn($request);
        $layer = $this->createStub(Layer::class);
        $layer->method('getState')->willReturn(new Layer\State(['filters' => []]));
        $navigation->method('getLayer')->willReturn($layer);

        $color = $this->filter('color', 4);
        $size = $this->filter('size', 7);
        $brand = $this->filter('brand', 2);
        $original = [$brand, $color, $size];
        self::assertSame([$size, $brand], array_values($plugin->afterGetFilters($navigation, $original)));
        $panel = 'top';
        self::assertSame([$color, $size], array_values($plugin->afterGetFilters($navigation, $original)));
        $fallback = true;
        self::assertSame([$color, $brand, $size], array_values($plugin->afterGetFilters($navigation, $original)));
    }

    public function testRankedAttributesRespectManualAndUnrankedSlotsAndStableTies(): void
    {
        $scope = $this->scope([
            'color' => ['side_position' => 0],
            'hidden' => ['placement' => 'top'],
        ]);
        $order = $this->createMock(AdaptiveOrder::class);
        $order->expects(self::once())->method('scores')->with(8)->willReturn([
            'size' => 1, 'brand' => 2, 'color' => 1, 'fabric' => 2, 'hidden' => 3,
        ]);
        $plugin = new NavigationFilters(new Config($scope), new Settings($scope), $order);
        $navigation = $this->createStub(Navigation::class);
        $request = $this->createStub(Http::class);
        $request->method('getFullActionName')->willReturn('catalog_category_view');
        $navigation->method('getRequest')->willReturn($request);
        $layer = $this->createStub(Layer::class);
        $navigation->method('getLayer')->willReturn($layer);
        $category = $this->createStub(Category::class);
        $category->method('getId')->willReturn(8);
        $layer->method('getCurrentCategory')->willReturn($category);

        $layer->method('getState')->willReturn(new Layer\State(['filters' => []]));
        $size = $this->filter('size', 1);
        $color = $this->filter('color', 9);
        $new = $this->filter('new', 2);
        $brand = $this->filter('brand', 3);
        $fabric = $this->filter('fabric', 4);
        $input = [$size, $color, $new, $brand, $this->filter('hidden', 5), $fabric];
        self::assertSame(
            [0 => $color, 1 => $brand, 2 => $new, 3 => $fabric, 5 => $size],
            $plugin->afterGetFilters($navigation, $input)
        );
    }

    public function testProfileChangesOnlyVisibleFilters(): void
    {
        $scope = $this->scope(['color' => ['visibility' => 'hide'], 'size' => ['position' => 1]]);
        $plugin = new NavigationFilters(
            new Config($scope),
            new Settings($scope),
            $this->createStub(AdaptiveOrder::class)
        );
        $navigation = $this->createStub(Navigation::class);
        $request = $this->createStub(Http::class);
        $request->method('getFullActionName')->willReturn('catalog_category_view');
        $navigation->method('getRequest')->willReturn($request);
        $layer = $this->createStub(Layer::class);
        $navigation->method('getLayer')->willReturn($layer);
        $category = $this->createStub(Category::class);
        $category->method('getId')->willReturn(8);
        $layer->method('getCurrentCategory')->willReturn($category);

        $color = $this->filter('color', 4);
        $size = $this->filter('size', 7);
        $brand = $this->filter('brand', 2);
        $applied = $this->item(6, 1, true)->setData('filter', $color);
        $state = new Layer\State(['filters' => [$applied]]);
        $layer->method('getState')->willReturn($state);

        self::assertSame([$size, $brand], array_values($plugin->afterGetFilters($navigation, [$color, $brand, $size])));
        self::assertSame([$applied], $state->getFilters());
    }

    public function testSpecialPlacementReordersEachPanelAndPreservesAppliedState(): void
    {
        $profiles = [
            'kk_stock' => [
                'placement' => 'both', 'label' => 'Stock <US>', 'help_text' => 'Choose stock',
                'expansion' => 'always', 'top_position' => 20, 'side_position' => 0,
            ],
            'kk_rating' => ['placement' => 'top', 'position' => 1],
        ];
        $scope = $this->scope($profiles, 'both');
        $plugin = new NavigationFilters(
            new Config($scope),
            new Settings($scope),
            $this->createStub(AdaptiveOrder::class)
        );
        $panel = 'sidebar';
        $fallback = false;
        $navigation = $this->createStub(Navigation::class);
        $navigation->method('getData')->willReturnCallback(
            static function (string $key) use (&$panel, &$fallback): mixed {
                return $key === 'kk_filter_panel' ? $panel : $fallback;
            }
        );
        $request = $this->createStub(Http::class);
        $request->method('getFullActionName')->willReturn('catalogsearch_result_index');
        $navigation->method('getRequest')->willReturn($request);
        $layer = $this->createStub(Layer::class);
        $navigation->method('getLayer')->willReturn($layer);
        $stock = $this->specialFilter('kk_stock', $profiles['kk_stock']);
        $rating = $this->specialFilter('kk_rating', $profiles['kk_rating']);
        $new = $this->specialFilter('kk_new', []);
        $color = $this->filter('color', 4);
        $applied = $this->item(6, 1, true)->setData('filter', $stock);
        $state = new Layer\State(['filters' => [$applied]]);
        $layer->method('getState')->willReturn($state);
        $original = [$color, $stock, $new, $rating];

        self::assertSame([$stock, $color, $new], array_values($plugin->afterGetFilters($navigation, $original)));
        $panel = 'top';
        self::assertSame([$rating, $color, $stock, $new], $plugin->afterGetFilters($navigation, $original));
        self::assertSame([$applied], $state->getFilters());
        self::assertSame('Stock <US>', $stock->getName());
        self::assertSame('Choose stock', $stock->helpText());
        self::assertSame('always', $stock->expansion());
        self::assertSame('New arrivals', $new->getName());
        self::assertSame('auto', $new->expansion());

        $scope = $this->scope($profiles, 'sidebar');
        $plugin = new NavigationFilters(
            new Config($scope),
            new Settings($scope),
            $this->createStub(AdaptiveOrder::class)
        );
        self::assertSame([$rating, $stock], array_values($plugin->afterGetFilters($navigation, $original)));
        $fallback = true;
        self::assertSame([$rating, $color, $stock, $new], $plugin->afterGetFilters($navigation, $original));

        $scope = $this->scope($profiles, 'top');
        $plugin = new NavigationFilters(
            new Config($scope),
            new Settings($scope),
            $this->createStub(AdaptiveOrder::class)
        );
        $panel = 'sidebar';
        self::assertSame([$stock], array_values($plugin->afterGetFilters($navigation, $original)));
        self::assertSame([$applied], $state->getFilters());
    }

    private function specialFilter(string $code, array $profile): SpecialFilter
    {
        $filter = new SpecialFilter(
            $this->createStub(ItemFactory::class),
            $this->createStub(StoreManagerInterface::class),
            $this->createStub(Layer::class),
            new DataBuilder(),
            ['profile' => $profile, 'show_help' => true]
        );
        return $filter->setRequestVar($code);
    }

    private function filter(string $code, int $position): Attribute
    {
        $attribute = $this->createStub(AttributeModel::class);
        $attribute->method('getFrontendInput')->willReturn('select');
        $attribute->method('getPosition')->willReturn($position);
        $filter = $this->createStub(Attribute::class);
        $filter->method('getAttributeModel')->willReturn($attribute);
        $filter->method('getRequestVar')->willReturn($code);
        return $filter;
    }

    private function item(int $value, int $count, bool $selected = false): Item
    {
        $url = $this->createStub(UrlInterface::class);
        $url->method('getUrl')->willReturn('/category?color=' . $value);
        $pager = $this->createStub(Pager::class);
        $pager->method('getPageVarName')->willReturn('p');
        return new Item($url, $pager, [
            'value' => (string) $value,
            'count' => $count,
            'label' => 'Option ' . $value,
            'filter' => $this->filter('color', 4),
            Selection::ITEM_SELECTED => $selected,
        ]);
    }

    private function scope(array $profiles, string $placement = 'sidebar'): ScopeConfigInterface
    {
        $scope = $this->createStub(ScopeConfigInterface::class);
        $scope->method('isSetFlag')->willReturnCallback(static fn (string $path): bool => in_array($path, [
            'kramkit_navigation/general/enabled', 'kramkit_navigation/profiles/show_help',
            ContentRules::PATH . 'enabled',
        ], true));
        $scope->method('getValue')->willReturnCallback(static fn (string $path): ?string => match ($path) {
            Definition::PATH => json_encode($profiles, JSON_THROW_ON_ERROR),
            'kramkit_navigation/presentation/placement' => $placement,
            ContentRules::PATH . 'options' => '{"red":{"attribute":"color","option":9,"featured":true}}',
            ContentRules::PATH . 'seo' => '{"nofollow":true,"attributes":{"color":{"nofollow":false}}}',
            default => null,
        });
        return $scope;
    }
}
