<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Test\Unit;

use KramKit\LayerNavigation\Model\Brand\Settings;
use KramKit\LayerNavigation\Model\Config;
use Magento\Framework\App\Config\ScopeConfigInterface;
use PHPUnit\Framework\TestCase;

final class BrandPresentationSettingsTest extends TestCase
{
    public function testUnsetAppearancePreservesExistingSizesAndTitleFallback(): void
    {
        $settings = $this->settings(['show_product_logo' => '1', 'show_empty' => '1']);
        self::assertSame([120, 80], $settings->logoDimensions('popup'));
        self::assertSame([100, 60], $settings->logoDimensions('product'));
        self::assertSame([100, 60], $settings->logoDimensions('listing'));
        self::assertTrue($settings->showsProductTitle(false));
        self::assertFalse($settings->showsProductTitle(true));
        self::assertTrue($settings->popupShowsEmpty());
    }

    public function testPopupAndProductAppearanceControlsAreIndependentAndBounded(): void
    {
        $settings = $this->settings([
            'link_label' => 'Shop by brand',
            'show_product_title' => '1',
            'show_empty' => '1',
            'popup_empty' => '0',
            'popup_logo_width' => '260',
            'popup_logo_height' => '810',
            'product_logo_height' => '140',
            'listing_logo_height' => '0',
        ]);
        self::assertSame('Shop by brand', $settings->linkLabel());
        self::assertTrue($settings->showsProductTitle(true));
        self::assertFalse($settings->popupShowsEmpty());
        self::assertSame([260, 80], $settings->logoDimensions('popup'));
        self::assertSame([100, 140], $settings->logoDimensions('product'));
        self::assertSame([100, 60], $settings->logoDimensions('listing'));
    }

    private function settings(array $values): Settings
    {
        $scope = $this->createStub(ScopeConfigInterface::class);
        $scope->method('getValue')->willReturnCallback(
            static fn (string $field): ?string => $values[basename($field)] ?? null
        );
        return new Settings($scope, new Config($scope));
    }
}
