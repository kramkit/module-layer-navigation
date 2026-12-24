<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Test\Unit;

use InvalidArgumentException;
use KramKit\LayerNavigation\Model\Config;
use KramKit\LayerNavigation\Model\Profile\Definition;
use KramKit\LayerNavigation\Model\Profile\Visibility;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ProfileTest extends TestCase
{
    public function testCustomHeightMustBeAnIntegerInTheSupportedRange(): void
    {
        $profile = Definition::decode('{"color":{"list_height":230}}');
        self::assertSame(230, $profile['color']['list_height']);
        $this->expectException(InvalidArgumentException::class);
        Definition::decode('{"color":{"list_height":1201}}');
    }

    public function testOverridesAndScopeChange(): void
    {
        $values = [
            Definition::PATH => '{"color":{"mode":"single","counts":"no","swatches":"yes","sort":"count","limit":0},'
                . '"size":{"mode":"all"}}',
        ];
        $scope = $this->createStub(ScopeConfigInterface::class);
        $scope->method('isSetFlag')->willReturn(false);
        $scope->method('getValue')->willReturnCallback(static function (
            string $path,
            string $scope
        ) use (&$values): ?string {
            self::assertSame(ScopeInterface::SCOPE_STORE, $scope);
            return $values[$path] ?? match ($path) {
                'kramkit_navigation/general/multi_mode' => 'all',
                'kramkit_navigation/general/sort' => 'position',
                'kramkit_navigation/profiles/list_size' => 'regular',
                default => null,
            };
        });
        $config = new Config($scope);
        $color = $config->profile('color');
        self::assertFalse($config->isMultiselect('color'));
        self::assertSame('all', $config->selectionMode('size'));
        self::assertSame('any', $config->selectionMode('material'));
        self::assertFalse($config->showCounts(true, $color));
        self::assertTrue($config->swatches($color));
        self::assertSame('count', $config->sort($color));
        self::assertSame(0, $color['limit']);
        self::assertSame('regular', $config->listSize($color));
        self::assertSame('', $config->listSize(['list_size' => 'unrestricted']));

        $values[Definition::PATH] = '{"color":{"mode":"any"}}';
        self::assertTrue($config->isMultiselect('color'));
        self::assertSame('position', $config->sort($config->profile('color')));

        $values[Definition::PATH] = 'invalid';
        self::assertSame([], $config->profiles());
        self::assertTrue($config->isMultiselect('color'));
    }

    public function testDependenciesAndCategories(): void
    {
        $profile = Definition::decode('{"color":{
            "include_categories":[4,5],"exclude_categories":[5],
            "dependencies":[{"size":[2],"material":[]},{"brand":[10,12],"condition":[0]}],"featured":[19,19]
        }}')['color'];
        self::assertSame([19], $profile['featured']);
        self::assertTrue(Visibility::matches($profile, 4, ['size' => [2], 'brand' => [10]]));
        self::assertTrue(Visibility::matches($profile, 4, ['material' => [7], 'condition' => [0]]));
        self::assertFalse(Visibility::matches($profile, 4, ['size' => [2], 'brand' => [11]]));
        self::assertFalse(Visibility::matches($profile, 4, ['brand' => [12]]));
        self::assertFalse(Visibility::matches($profile, 5, ['size' => [2], 'brand' => [12]]));
        self::assertFalse(Visibility::matches($profile, null, ['size' => [2], 'brand' => [12]]));
        self::assertFalse(Visibility::matches(['visibility' => 'hide'], 4, []));
        self::assertTrue(Visibility::matches(['exclude_categories' => [5]], null, []));
    }

    public function testRegularProfileSupportsPanelAndDisplaySettings(): void
    {
        $profile = Definition::decode('{
            "color":{"placement":"both","expansion":"desktop","side_position":0,"top_position":20,"display":"images"}
        }')['color'];
        self::assertSame('both', $profile['placement']);
        self::assertSame('desktop', $profile['expansion']);
        self::assertSame(0, $profile['side_position']);
        self::assertSame(20, $profile['top_position']);
        self::assertSame('images', $profile['display']);
    }

    public function testSpecialProfileEnablementAndStoreScope(): void
    {
        $values = [
            1 => '{"kk_stock":{"enabled":"yes","label":"  Stock <US> & EU  ","position":10,'
                . '"placement":"both","side_position":30,"top_position":0,"expansion":"desktop"}}',
            2 => '{"kk_stock":{"enabled":"no","label":"Store 2 availability"},"kk_rating":{"enabled":"inherit"}}',
        ];
        $scope = $this->createStub(ScopeConfigInterface::class);
        $scope->method('getValue')->willReturnCallback(
            static fn (string $path, string $scope, ?int $storeId): ?string =>
                $path === Definition::PATH && $scope === ScopeInterface::SCOPE_STORE
                    ? ($storeId === null ? null : ($values[$storeId] ?? null))
                    : null
        );
        $scope->method('isSetFlag')->willReturnCallback(
            static fn (string $path, string $scope, ?int $storeId): bool =>
                $path === 'kramkit_navigation/special/kk_rating' && $scope === ScopeInterface::SCOPE_STORE
                    && $storeId === 2
        );
        $config = new Config($scope);

        self::assertTrue($config->specialEnabled('kk_stock', 1));
        self::assertFalse($config->specialEnabled('kk_stock', 2));
        self::assertTrue($config->specialEnabled('kk_rating', 2));
        self::assertFalse($config->specialEnabled('kk_rating', 1));
        self::assertFalse($config->specialEnabled('kk_stock'));
        self::assertSame('Store 2 availability', $config->profile('kk_stock', 2)['label']);
        self::assertSame('Stock <US> & EU', $config->profile('kk_stock', 1)['label']);
        self::assertSame(0, $config->profile('kk_stock', 1)['top_position']);
    }

    #[DataProvider('invalidProfiles')]
    public function testRejectsInvalidProfiles(string $json): void
    {
        $this->expectException(InvalidArgumentException::class);
        Definition::decode($json);
    }

    public static function invalidProfiles(): array
    {
        return [
            ['{'],
            ['[]'],
            ['{"bad code":{}}'],
            ['{"color":[]}'],
            ['{"color":{"mode":"all-of"}}'],
            ['{"color":{"limit":-1}}'],
            ['{"color":{"search_threshold":"5"}}'],
            ['{"color":{"featured":[0]}}'],
            ['{"color":{"exclude_categories":[null]}}'],
            ['{"color":{"dependencies":[{}]}}'],
            ['{"color":{"dependencies":[{"size":"2"}]}}'],
            ['{"color":{"help_text":true}}'],
            ['{"color":{"unknown":true}}'],
            ['{"color":{"placement":"center"}}'],
            ['{"color":{"display":"dropdown"}}'],
            ['{"kk_new":{"placement":"middle"}}'],
            ['{"kk_new":{"enabled":true}}'],
            ['{"kk_rating":{"expansion":"closed"}}'],
            ['{"kk_rating":{"top_position":"10"}}'],
            ['{"kk_sale":{"side_position":-1}}'],
            ['{"kk_stock":{"label":"' . str_repeat('é', 256) . '"}}'],
        ];
    }
}
