<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Test\Unit;

use KramKit\LayerNavigation\Model\Special\Definitions;
use KramKit\LayerNavigation\Model\Special\SalableQuantity;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\InventoryConfigurationApi\Api\Data\StockItemConfigurationInterface;
use Magento\InventoryConfigurationApi\Api\GetStockItemConfigurationInterface;
use Magento\InventorySalesApi\Api\GetProductSalableQtyInterface;
use Magento\InventorySalesApi\Api\StockResolverInterface;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\TestCase;

final class SalableTest extends TestCase
{
    public function testQuantityIsOptInAndOnlyUsedForManagedSimpleProducts(): void
    {
        $item = $this->createStub(StockItemConfigurationInterface::class);
        $item->method('isManageStock')->willReturn(false, true, true);
        $config = $this->createMock(GetStockItemConfigurationInterface::class);
        $config->expects(self::exactly(3))->method('execute')->with('shirt', 2)->willReturn($item);
        $qty = $this->createMock(GetProductSalableQtyInterface::class);
        $qty->expects(self::exactly(2))->method('execute')->with('shirt', 2)->willReturn(0.0, 0.5);
        $model = new SalableQuantity(
            $this->createStub(ScopeConfigInterface::class),
            $this->createStub(StoreManagerInterface::class),
            $this->createStub(StockResolverInterface::class),
            $config,
            $qty
        );
        self::assertFalse($model->exhausted(null, 'simple', 'shirt'));
        self::assertFalse($model->exhausted(2, 'configurable', 'parent'));
        self::assertFalse($model->exhausted(2, 'simple', 'shirt'));
        self::assertTrue($model->exhausted(2, 'simple', 'shirt'));
        self::assertFalse($model->exhausted(2, 'simple', 'shirt'));
    }

    public function testExhaustionMovesStockIntoOppositeBucket(): void
    {
        $empty = ['term' => [SalableQuantity::FIELD => true]];
        $available = Definitions::condition('kk_stock', 'in', 0, 0, true);
        $unavailable = Definitions::condition('kk_stock', 'out', 0, 0, true);
        self::assertSame([$empty], $available['bool']['must_not']);
        self::assertContains($empty, $unavailable['bool']['should']);
        self::assertSame(['term' => ['is_out_of_stock' => 0]], Definitions::condition('kk_stock', 'in', 0, 0));
    }
}
