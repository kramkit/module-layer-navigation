<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Test\Unit;

use KramKit\LayerNavigation\Model\Config;
use KramKit\LayerNavigation\Observer\AddAssets;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Event;
use Magento\Framework\Event\Observer;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\DesignInterface;
use Magento\Framework\View\Layout\ProcessorInterface;
use Magento\Framework\View\LayoutInterface;
use PHPUnit\Framework\TestCase;

final class CategoryAssetsTest extends TestCase
{
    public function testCategoryStylesFollowTheCurrentThemeAndEnabledState(): void
    {
        $catalog = ['kramkit_navigation_identity', 'kramkit_navigation_assets'];
        $luma = 'frontend/Magento/luma';
        self::assertSame(
            [...$catalog, 'kramkit_navigation_luma_category'],
            $this->handles('catalog_category_view', $luma)
        );
        self::assertSame($catalog, $this->handles('catalog_category_view', 'frontend/Hyva/default'));
        self::assertSame($catalog, $this->handles('catalog_category_view', 'frontend/Example/luma-child'));
        self::assertSame($catalog, $this->handles('catalogsearch_result_index', $luma));
        self::assertSame(['kramkit_navigation_identity'], $this->handles('catalog_category_view', $luma, false));
        self::assertSame(['kramkit_navigation_identity'], $this->handles('catalog_product_view', $luma));
        self::assertSame([], $this->handles('checkout_index_index', $luma));
    }

    private function handles(string $action, string $fullPath, bool $enabled = true): array
    {
        $scope = $this->createStub(ScopeConfigInterface::class);
        $scope->method('isSetFlag')->willReturn($enabled);
        $theme = $this->createStub(ThemeInterface::class);
        $theme->method('getFullPath')->willReturn($fullPath);
        $design = $this->createStub(DesignInterface::class);
        $design->method('getDesignTheme')->willReturn($theme);
        $handles = [];
        $update = $this->createStub(ProcessorInterface::class);
        $update->method('addHandle')->willReturnCallback(static function (string $handle) use (&$handles): void {
            $handles[] = $handle;
        });
        $layout = $this->createStub(LayoutInterface::class);
        $layout->method('getUpdate')->willReturn($update);
        $event = new Event(['full_action_name' => $action, 'layout' => $layout]);
        (new AddAssets(new Config($scope), $design))->execute(new Observer(['event' => $event]));
        return $handles;
    }
}
