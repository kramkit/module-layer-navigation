<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Test\Unit;

use KramKit\LayerNavigation\Model\Variant\CardSelection;
use PHPUnit\Framework\TestCase;

final class CardSelectionTest extends TestCase
{
    public function testPreselectionRequiresOneAvailableCombination(): void
    {
        $data = [
            'attributes' => [
                1 => ['code' => 'tone', 'options' => [
                    ['id' => '4', 'products' => [11]], ['id' => '5', 'products' => [12]],
                ]],
                2 => ['code' => 'fit', 'options' => [
                    ['id' => '8', 'products' => [11]], ['id' => '9', 'products' => [12]],
                ]],
            ],
            'index' => [11 => [1 => '4', 2 => '8'], 12 => [1 => '5', 2 => '9']],
        ];
        self::assertSame([], CardSelection::choose($data, ['tone' => [4], 'fit' => [9]]));
        self::assertSame([1 => '5', 2 => '9'], CardSelection::choose($data, ['tone' => [4, 5], 'fit' => [9]]));
        self::assertSame([2 => '8'], CardSelection::choose($data, ['fit' => [8], 'brand' => [3]]));
        $data['canDisplayShowOutOfStockStatus'] = true;
        $data['salable'] = [1 => [5 => [12]]];
        self::assertSame([1 => '5'], CardSelection::choose($data, ['tone' => [4, 5]]));
        self::assertSame([], CardSelection::choose($data, ['tone' => [4]]));
    }
}
