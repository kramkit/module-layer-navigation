<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Test\Unit;

use InvalidArgumentException;
use KramKit\LayerNavigation\Model\Config;
use KramKit\LayerNavigation\Model\Content\Settings as ContentSettings;
use KramKit\LayerNavigation\Model\FriendlyUrl\Codec;
use KramKit\LayerNavigation\Model\FriendlyUrl\Settings;
use KramKit\LayerNavigation\Model\FriendlyUrl\Syntax;
use KramKit\LayerNavigation\Model\Group\Settings as GroupSettings;
use Magento\Catalog\Model\ResourceModel\Product\Attribute\Collection;
use Magento\Catalog\Model\ResourceModel\Product\Attribute\CollectionFactory;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class FriendlyUrlTest extends TestCase
{
    public function testReversibleUnicodeAliasesAndQueryState(): void
    {
        $codec = new Codec(
            Syntax::config('{"key":"filters","suffix":".html","attributes":{"color":"café","size":"fit"}}'),
            ['color' => [9 => 'résumé']]
        );
        $result = $codec->build(
            'gear/trail.html',
            ['size' => '19', 'color' => '12,9,09', 'price' => '50-100', 'p' => '2']
        );
        self::assertSame(
            'gear/trail.html/filters/' . rawurlencode('café') . '~' . rawurlencode('résumé') . '+o12/fit~o19.html',
            $result['path']
        );
        self::assertSame(['price' => '50-100', 'p' => '2'], $result['query']);
        self::assertSame(
            ['base' => 'gear/trail.html', 'filters' => ['color' => '9,12', 'size' => '19']],
            $codec->parse('/' . $result['path'])
        );
    }

    public function testEquivalentRawValuesConvergeToOnePath(): void
    {
        $codec = new Codec(Syntax::config('{"attributes":{"color":"tone","size":"size"},"join":","}'));
        $parsed = $codec->parse('/trail.html/f/size~o018/tone%00~o9');
        self::assertNull($parsed);
        $parsed = $codec->parse('/trail.html/f/size~o018/tone~o12,o009,o12');
        self::assertSame(
            'trail.html/f/tone~o9,o12/size~o18',
            $codec->build($parsed['base'], $parsed['filters'])['path']
        );
        self::assertNull($codec->parse('/trail.html/f/tone~o9/tone~o18'));
        self::assertNull($codec->parse('/trail.html/f/tone~unknown'));
        self::assertNull($codec->parse('//outside.test/f/tone~o9'));
        self::assertNull($codec->parse('/one/%2e%2e/f/tone~o9'));
    }

    public function testExclusionsAndUnsupportedValuesStayInQuery(): void
    {
        $codec = new Codec(Syntax::config('{"attributes":{"color":"tone"},"exclude":["sale.html"]}'));
        self::assertSame(
            ['path' => 'sale.html', 'query' => ['color' => '9']],
            $codec->build('sale.html', ['color' => '9'])
        );
        self::assertNull($codec->parse('/sale.html/f/tone~o9'));
        self::assertSame(
            ['path' => 'trail.html', 'query' => ['color' => ['9']]],
            $codec->build('trail.html', ['color' => ['9']])
        );
        self::assertSame(
            ['path' => 'trail.html', 'query' => ['price' => '10-20']],
            $codec->build('trail.html', ['price' => '10-20'])
        );
    }

    public function testScopedAttributeDefaultWithExplicitOverrides(): void
    {
        $scope = $this->createStub(ScopeConfigInterface::class);
        $scope->method('isSetFlag')->willReturn(true);
        $scope->method('getValue')->willReturnMap([
            [Syntax::PATH . 'rules', ScopeInterface::SCOPE_STORE, 2, <<<'JSON'
                {"attribute_default":"friendly","attributes":{"color":false,"brand":"fit","kk_tone":true}}
                JSON
            ],
            [Syntax::PATH . 'rules', ScopeInterface::SCOPE_STORE, 3, '{"attributes":{"color":"tone"}}'],
        ]);
        $collection = $this->createMock(Collection::class);
        $collection->expects(self::once())->method('addIsFilterableFilter')->willReturnSelf();
        $collection->expects(self::once())->method('addFieldToFilter')
            ->with('main_table.frontend_input', ['in' => ['select', 'multiselect', 'boolean']])->willReturnSelf();
        $collection->expects(self::once())->method('setOrder')
            ->with('main_table.attribute_code', 'ASC')->willReturnSelf();
        $collection->expects(self::once())->method('getColumnValues')->with('attribute_code')
            ->willReturn(['brand', 'color', 'fit', 'kk_tone', 'price', 'size']);
        $factory = $this->createMock(CollectionFactory::class);
        $factory->expects(self::once())->method('create')->willReturn($collection);
        $config = new Config($scope);
        $settings = new Settings(
            $scope,
            $config,
            new ContentSettings($scope),
            new GroupSettings($scope, $config, $this->createStub(StoreManagerInterface::class)),
            $factory
        );

        $query = ['brand' => '4', 'color' => '5', 'fit' => '6', 'kk_tone' => '7', 'price' => '10-20', 'size' => '8'];
        self::assertNull($settings->codec(2, '/trail.html'));
        self::assertSame(
            ['path' => 'trail.html/f/fit~o4/kk_tone~o7/size~o8', 'query' => array_intersect_key($query, [
                'color' => true, 'fit' => true, 'price' => true,
            ])],
            $settings->codec(2)?->build('trail.html', $query)
        );
        self::assertSame(
            ['path' => 'trail.html/f/tone~o5', 'query' => array_diff_key($query, ['color' => true])],
            $settings->codec(3)?->build('trail.html', $query)
        );
    }

    public function testCodeFreePathUsesOnlyUniqueReversibleTokens(): void
    {
        $options = [
            'color' => [4 => 'amber', 5 => 'wide', 6 => 'blue'],
            'fit' => [14 => 'wide', 15 => 'regular', 16 => 'f'],
        ];
        $groups = ['color' => ['g-warm' => ['4', '6']]];
        $settings = Syntax::config('{"include_attribute":false,"attributes":{"color":"tone","fit":true}}');
        $codec = new Codec($settings, $options, $groups);
        $base = 'gear/f/trail.html';
        $paths = [
            ['g-warm/regular', ['color' => '4,6', 'fit' => '15']],
            ['amber/fit~o19', ['color' => '4', 'fit' => '19']],
            ['tone~amber+wide/fit~wide', ['color' => '4,5', 'fit' => '14']],
            ['fit~f', ['fit' => '16']],
        ];
        foreach ($paths as [$tail, $selection]) {
            self::assertSame(['path' => $base . '/f/' . $tail, 'query' => []], $codec->build($base, $selection));
            self::assertSame(['base' => $base, 'filters' => $selection], $codec->parse($base . '/f/' . $tail));
        }
        self::assertSame(['base' => $base, 'filters' => ['color' => '4']], $codec->parse($base . '/f/tone~amber'));
        self::assertNull($codec->parse($base . '/f/wide'));
        self::assertNull($codec->parse($base . '/f/amber+regular'));
        self::assertNull($codec->parse($base . '/f/o4'));
        self::assertNull($codec->parse($base . '/f/amber/blue'));
        $default = new Codec(Syntax::config('{"attributes":{"color":"tone"}}'), $options);
        self::assertNull($default->parse($base . '/f/amber'));
        self::assertSame($base . '/f/tone~amber', $default->build($base, ['color' => '4'])['path']);
    }

    public function testSlugNormalizationAndExplicitOptionOverrides(): void
    {
        $scope = $this->createStub(ScopeConfigInterface::class);
        $scope->method('isSetFlag')->willReturn(true);
        $scope->method('getValue')->willReturnMap([
            [Syntax::PATH . 'rules', ScopeInterface::SCOPE_STORE, 2, <<<'JSON'
                {"slug_replacement":"_","attributes":{"color":" To\u0308ne / Fit "},
                "option_aliases":{"color":{"4":"Naïve / résumé"}}}
                JSON
            ],
            ['kramkit_navigation/content/options', ScopeInterface::SCOPE_STORE, 2, <<<'JSON'
                [{"attribute":"color","option":4,"alias":"amber"},
                {"attribute":"color","option":5,"alias":"Blue-Gray"},
                {"attribute":"color","option":6,"alias":"Blue_Gray"}]
                JSON
            ],
        ]);
        $config = new Config($scope);
        $factory = $this->createMock(CollectionFactory::class);
        $factory->expects(self::never())->method('create');
        $settings = new Settings(
            $scope,
            $config,
            new ContentSettings($scope),
            new GroupSettings($scope, $config, $this->createStub(StoreManagerInterface::class)),
            $factory
        );
        $selection = ['color' => '4,5,6'];
        $path = 'trail.html/f/' . rawurlencode('töne_fit') . '~' . rawurlencode('naïve_résumé') . '+o5+o6';
        $codec = $settings->codec(2);
        self::assertNotNull($codec);
        self::assertSame(['path' => $path, 'query' => []], $codec->build('trail.html', $selection));
        self::assertSame(['base' => 'trail.html', 'filters' => $selection], $codec->parse($path));
        self::assertSame('Blue_Gray', Syntax::slug('Blue_Gray', null));
        self::assertSame('blue-gray', Syntax::slug('Blue / Gray', '-'));
    }

    #[DataProvider('invalidSettings')]
    public function testRejectsInvalidConfiguration(string $settings): void
    {
        $this->expectException(InvalidArgumentException::class);
        Syntax::config($settings);
    }

    public static function invalidSettings(): array
    {
        return [
            ['{"attributes":{"color":"tone","size":"tone"}}'],
            ['{"attributes":{"price":"price"}}'],
            ['{"attributes":{"color":"bad/name"}}'],
            ['{"attributes":{"color":"bad~name"}}'],
            ['{"key":"../shop"}'],
            ['{"suffix":"/bad"}'],
            ['{"join":"~"}'],
            ['{"exclude":["//other.test/a"]}'],
            ['{"attribute_default":true}'],
            ['{"include_attribute":"false"}'],
            ['{"slug_replacement":"~"}'],
            ['{"slug_replacement":"-","attributes":{"color":"Blue / Gray","size":"blue_gray"}}'],
            ['{"option_aliases":{"color":{"04":"amber"}}}'],
            ['{"option_aliases":{"color":{"4":"o4"}}}'],
            ['{"slug_replacement":"-","option_aliases":{"color":{"4":"A / B","5":"A B"}}}'],
        ];
    }
}
