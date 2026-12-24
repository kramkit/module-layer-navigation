<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Test\Unit;

use InvalidArgumentException;
use KramKit\LayerNavigation\Model\Config as NavigationConfig;
use KramKit\LayerNavigation\Model\Range\Appearance;
use KramKit\LayerNavigation\Model\Range\Bounds;
use KramKit\LayerNavigation\Model\Range\Config;
use KramKit\LayerNavigation\Model\Range\Labels;
use KramKit\LayerNavigation\Model\Range\Statistics;
use KramKit\LayerNavigation\Model\Range\ViewData;
use KramKit\LayerNavigation\Plugin\Range\Decimal;
use KramKit\LayerNavigation\Plugin\Range\Price;
use Magento\Catalog\Model\Layer;
use Magento\Catalog\Model\Layer\Filter\Item;
use Magento\Catalog\Model\Layer\Filter\ItemFactory;
use Magento\Catalog\Model\Layer\State;
use Magento\Catalog\Model\ResourceModel\Eav\Attribute;
use Magento\CatalogSearch\Model\Layer\Filter\Decimal as DecimalFilter;
use Magento\CatalogSearch\Model\Layer\Filter\Price as PriceFilter;
use Magento\CatalogSearch\Model\ResourceModel\Fulltext\Collection;
use Magento\Elasticsearch\Model\Adapter\FieldMapperInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\DataObject;
use Magento\Framework\Escaper;
use Magento\Framework\Locale\ResolverInterface;
use Magento\Framework\Pricing\PriceCurrencyInterface;
use Magento\Framework\Search\Request\BucketInterface;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

final class RangeTest extends TestCase
{
    public function testSliderStylesKeepTheirStoredValuesWhenReordered(): void
    {
        $options = (new Appearance())->toOptionArray();
        self::assertSame(
            ['default', 'light', 'improved', 'dark', 'gradient', 'accent'],
            array_column($options, 'value')
        );
        foreach ($options as $option) {
            $scope = $this->createStub(ScopeConfigInterface::class);
            $scope->method('getValue')->willReturn($option['value']);
            $config = new Config($scope, new NavigationConfig($scope));
            self::assertSame($option['value'], $config->appearance());
        }
    }

    public function testRangeParsingKeepsZeroOpenBoundsAndSignedDecimals(): void
    {
        $cases = [
            ['-4', '-4'], ['-4-', '-4-'], ['8--2.5', '-2.5-8'],
            ['-3--5', '-5--3'], ['0001.2000-0', '0-1.2'], ['0-0', '0-0'],
            ['999999999999.9999-999999999999.9998', '999999999999.9998-999999999999.9999'],
        ];
        foreach ($cases as [$input, $expected]) {
            self::assertSame($expected, Bounds::parse($input, true)?->value());
        }
        foreach (['-', '1e2-4', '1.12345-2', '1-2;any', ['1-2'], '1,5-2', '--3'] as $input) {
            self::assertNull(Bounds::parse($input, false));
        }
        self::assertSame([null, '0'], [Bounds::parse('-0', false)?->from, Bounds::parse('-0', false)?->to]);
    }

    public function testDecimalConfigurationSeparatesUnitAndSliderStep(): void
    {
        self::assertSame(
            ['weight' => ['min' => '-2', 'max' => '10', 'step' => '0.5', 'unit' => 'kg',
                'unit_position' => 'after', 'hide_zero_fraction' => true, 'mode' => 'slider_fields']],
            Config::decimalSettings('{"weight":{"min":-2,"max":10,"step":0.5,"unit":"kg"}}')
        );
        $this->expectException(InvalidArgumentException::class);
        Config::decimalSettings('{"weight":{"min":-2,"max":10,"step":0,"unit":"kg"}}');
    }

    public function testDecimalUsesNativeSearchEndpointsIncludingZero(): void
    {
        $filter = $this->createStub(DecimalFilter::class);
        $attribute = $this->createStub(Attribute::class);
        $attribute->method('getBackendType')->willReturn('decimal');
        $filter->method('getAttributeModel')->willReturn($attribute);
        $filter->method('getRequestVar')->willReturn('weight');
        $collection = $this->createMock(Collection::class);
        $calls = [];
        $collection->expects($this->exactly(2))->method('addFieldToFilter')->willReturnCallback(
            static function ($field, $value) use (&$calls, $collection): Collection {
                $calls[$field] = $value;
                return $collection;
            }
        );
        $layer = $this->createStub(Layer::class);
        $layer->method('getProductCollection')->willReturn($collection);
        $state = $this->createMock(State::class);
        $item = (new ReflectionClass(Item::class))->newInstanceWithoutConstructor();
        $state->expects($this->once())->method('addFilter')->with($item);
        $layer->method('getState')->willReturn($state);
        $filter->method('getLayer')->willReturn($layer);
        $items = $this->createStub(ItemFactory::class);
        $items->method('create')->willReturn($item);
        $request = $this->createStub(RequestInterface::class);
        $request->method('getParam')->willReturn('0--1.25');
        $plugin = new Decimal($this->config(), $items, $this->labels());

        self::assertSame($filter, $plugin->aroundApply($filter, fn () => self::fail('Native decimal label'), $request));
        self::assertSame(['weight.from' => '-1.25', 'weight.to' => '0'], $calls);
        self::assertSame('-1.25-0', $item->getValue());
        self::assertStringEndsWith(' kg', $item->getLabel());
    }

    public function testPriceNormalizesTheRequestAndDelegatesNativeIndexQuery(): void
    {
        $filter = $this->createStub(PriceFilter::class);
        $filter->method('getRequestVar')->willReturn('price');
        $request = (new ReflectionClass(Http::class))->newInstanceWithoutConstructor();
        $request->setParam('price', '21-4.50,-3,bad');
        $plugin = new Price(
            $this->config(),
            $this->createStub(ItemFactory::class),
            $this->labels()
        );
        $called = false;
        $result = $plugin->aroundApply($filter, static function (Http $input) use ($filter, &$called): PriceFilter {
            $called = true;
            self::assertSame('4.5-21,-3', $input->getParam('price'));
            return $filter;
        }, $request);
        self::assertTrue($called);
        self::assertSame($filter, $result);
    }

    public function testPriceUnionBindsOnlyItsListingCollection(): void
    {
        $filter = $this->createStub(PriceFilter::class);
        $filter->method('getRequestVar')->willReturn('price');
        $filter->method('getCurrencyRate')->willReturn(2.0);
        $layer = $this->createStub(Layer::class);
        $collection = $this->createMock(Collection::class);
        $collection->expects($this->once())->method('addFieldToFilter')
            ->with(\KramKit\LayerNavigation\Model\Range\PriceUnion::FIELD, '4.5-21|-0')
            ->willReturnSelf();
        $layer->method('getProductCollection')->willReturn($collection);
        $item = (new ReflectionClass(Item::class))->newInstanceWithoutConstructor();
        $state = $this->createMock(State::class);
        $state->expects($this->once())->method('addFilter')->with($item);
        $layer->method('getState')->willReturn($state);
        $filter->method('getLayer')->willReturn($layer);
        $factory = $this->createStub(ItemFactory::class);
        $factory->method('create')->willReturn($item);
        $currency = $this->createStub(PriceCurrencyInterface::class);
        $currency->method('format')->willReturnCallback(static fn (float $value): string => '$' . $value);
        $request = (new ReflectionClass(Http::class))->newInstanceWithoutConstructor();
        $request->setParam('price', '21-4.50|-0|4.5-21');
        $plugin = new Price($this->config(true), $factory, $this->labels($currency));

        self::assertSame($filter, $plugin->aroundApply($filter, fn () => self::fail('Native price query'), $request));
        self::assertSame('4.5-21|-0', $item->getValue());
        self::assertStringContainsString('$9', $item->getLabel());
        self::assertStringContainsString('$42', $item->getLabel());
    }

    public function testSliderUsesSteppedBoundsAndSuppressesDisjointIntervals(): void
    {
        $settings = ['min' => '1', 'max' => '11', 'step' => '0.5'];
        self::assertSame(['1', '10.5'], ViewData::sliderBounds([0.0, 10.0], $settings, true));
        self::assertSame(['1', '10'], ViewData::sliderBounds([0.0, 10.0], $settings, false));
        self::assertSame([null, null], ViewData::sliderBounds([-3.0, -1.0], $settings, false));
        self::assertSame([null, null], ViewData::sliderBounds([14.0, 16.0], $settings, true));
    }

    public function testRangeLabelsSupportCustomUnitsAndPrecision(): void
    {
        $settings = ['unit' => 'kg', 'unit_position' => 'before', 'hide_zero_fraction' => true];
        self::assertSame('kg 5', $this->labels()->number('5.0', $settings));
        self::assertSame('kg 5.25', $this->labels()->number('5.25', $settings));
        self::assertSame('5.00 kg', $this->labels()->number('5.0', [
            'unit' => 'kg', 'unit_position' => 'after', 'hide_zero_fraction' => false,
        ]));
    }

    public function testPriceTaxNoticeFollowsEffectiveStoreSettings(): void
    {
        $exclusive = 'The price filter uses prices before tax.';
        $inclusive = 'The price filter uses catalog prices entered including tax. Displayed prices may vary.';
        $cases = [
            [0, false, false, null],
            [1, false, false, null],
            [2, false, false, $exclusive],
            [3, false, false, $exclusive],
            [1, true, false, $inclusive],
            [1, true, true, $inclusive],
            [2, true, false, $inclusive],
            [2, true, true, null],
            [3, true, true, $inclusive],
        ];
        foreach ($cases as [$display, $includesTax, $crossBorder, $notice]) {
            $scope = $this->createMock(ScopeConfigInterface::class);
            $scope->expects($this->once())->method('getValue')
                ->with('tax/display/type', ScopeInterface::SCOPE_STORE)->willReturn((string) $display);
            $scope->method('isSetFlag')->willReturnMap([
                ['tax/calculation/price_includes_tax', ScopeInterface::SCOPE_STORE, null, $includesTax],
                ['tax/calculation/cross_border_trade_enabled', ScopeInterface::SCOPE_STORE, null, $crossBorder],
            ]);
            self::assertSame($notice, (new Config($scope, new NavigationConfig($scope)))->priceTaxNotice());
        }
    }

    public function testIntervalOnlyPriceControlRendersTheTaxNotice(): void
    {
        $notice = 'The price filter uses prices before tax.';
        $intervals = [['url' => '/jackets?price=20-40', 'label' => '$25 to under $50', 'count' => 3]];
        $html = $this->renderIntervals($notice, $intervals);

        self::assertStringContainsString($notice, $html);
        self::assertStringContainsString('href="/jackets?price=20-40"', $html);
        self::assertLessThan(strpos($html, '<ol '), strpos($html, $notice));
        self::assertStringNotContainsString('<fieldset', $html);
        self::assertStringNotContainsString($notice, $this->renderIntervals(null, $intervals));
        self::assertSame('', trim($this->renderIntervals($notice, [])));
    }

    public function testStatisticsUseTheSameMappedFieldsAsTheSearch(): void
    {
        $mapper = $this->createStub(FieldMapperInterface::class);
        $mapper->method('getFieldName')->willReturnMap([['price', [], 'price_3_8'], ['weight', [], 'weight']]);
        $price = $this->createStub(BucketInterface::class);
        $price->method('getField')->willReturn('price');
        $weight = $this->createStub(BucketInterface::class);
        $weight->method('getField')->willReturn('weight');
        $statistics = new Statistics($this->config(), $mapper);
        self::assertSame([
            'kk_range_stats_weight' => ['stats' => ['field' => 'weight']],
            'kk_range_stats_price' => ['stats' => ['field' => 'price_3_8']],
        ], $statistics->add([], [$price, $weight])['aggregations']);
        $statistics->capture(['aggregations' => [
            'kk_range_stats_price' => ['count' => 2, 'min' => 4.5, 'max' => 10],
        ]]);
        self::assertSame([4.5, 10.0], $statistics->get('price'));
        $statistics->capture(['aggregations' => ['kk_range_stats_price' => ['count' => 0]]]);
        self::assertNull($statistics->get('price'));
    }

    private function labels(?PriceCurrencyInterface $currency = null): Labels
    {
        $locale = $this->createStub(ResolverInterface::class);
        $locale->method('getLocale')->willReturn('en_US');
        return new Labels(
            $locale,
            $this->createStub(StoreManagerInterface::class),
            $currency ?? $this->createStub(PriceCurrencyInterface::class)
        );
    }

    private function renderIntervals(?string $notice, array $intervals): string
    {
        $block = new DataObject(['kk_range' => [
            'unit' => '', 'currency' => 'USD', 'fields' => false, 'slider' => false, 'remove' => [],
            'price_tax_notice' => $notice, 'intervals' => $intervals,
        ]]);
        $escaper = $this->getMockBuilder(Escaper::class)->onlyMethods(['escapeUrl'])->getMock();
        $escaper->expects($this->exactly(count($intervals)))->method('escapeUrl')->willReturnArgument(0);
        ob_start();
        try {
            require dirname(__DIR__, 2) . '/view/frontend/templates/range.phtml';
            return (string) ob_get_contents();
        } finally {
            ob_end_clean();
        }
    }

    private function config(bool $multi = false): Config
    {
        $scope = $this->createStub(ScopeConfigInterface::class);
        $scope->method('isSetFlag')->willReturn(true);
        $scope->method('getValue')->willReturnCallback(
            static fn (string $path): string => match ($path) {
                'kramkit_navigation/range/decimal' => '{"weight":{"unit":"kg"}}',
                'kramkit_navigation/range/price_multi' => $multi ? '1' : '0',
                default => '',
            }
        );

        return new Config($scope, new NavigationConfig($scope));
    }
}
