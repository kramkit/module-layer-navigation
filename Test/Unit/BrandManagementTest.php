<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Test\Unit;

use KramKit\LayerNavigation\Block\Adminhtml\Brand\Management;
use KramKit\LayerNavigation\Model\Brand\Catalog;
use KramKit\LayerNavigation\Model\Brand\Context;
use KramKit\LayerNavigation\Model\Brand\Display;
use KramKit\LayerNavigation\Model\Brand\Editor;
use KramKit\LayerNavigation\Model\Brand\ManualOrder;
use KramKit\LayerNavigation\Model\Brand\Repository;
use KramKit\LayerNavigation\Model\Brand\Settings;
use KramKit\LayerNavigation\Model\Brand\Sort;
use KramKit\LayerNavigation\Model\Brand\Text;
use KramKit\LayerNavigation\Model\Config;
use KramKit\LayerNavigation\Plugin\Brand\Toolbar;
use Magento\Catalog\Block\Product\ProductList\Toolbar as ProductToolbar;
use Magento\CatalogSearch\Model\ResourceModel\Fulltext\Collection;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Request\DataPersistorInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\Module\Manager;
use PHPUnit\Framework\TestCase;

final class BrandManagementTest extends TestCase
{
    public function testEditFormRoundTripPreservesDisabledVisibilityFlags(): void
    {
        $persistor = $this->createStub(DataPersistorInterface::class);
        $block = (new \ReflectionClass(Management::class))->newInstanceWithoutConstructor();
        (new \ReflectionProperty(Management::class, 'persistor'))->setValue($block, $persistor);

        $fields = $block->displayFields(3, 4, [
            'show_directory' => false,
            'show_slider' => true,
            'allow_empty' => false,
        ]);
        $saved = Editor::parse(4, $fields);
        self::assertFalse($saved['show_directory']);
        self::assertTrue($saved['show_slider']);
        self::assertFalse($saved['allow_empty']);
    }

    public function testStructuredFormKeepsDirectoryAndSliderIndependent(): void
    {
        $brand = Editor::parse(4, [
            'title' => 'Amber',
            'image' => 'wysiwyg/brands/amber.webp',
            'small_alt' => 'Amber emblem',
            'show_directory' => '0',
            'show_slider' => '1',
            'allow_empty' => '0',
            'position' => '',
            'slider_position' => '2',
            'product_positions' => '305, 301, 305',
        ]);
        self::assertFalse(Catalog::visibleIn('directory', $brand));
        self::assertTrue(Catalog::visibleIn('slider', $brand));
        self::assertTrue(Catalog::visibleIn('listing', $brand));
        self::assertNull($brand['position']);
        self::assertSame(2, $brand['slider_position']);
        self::assertSame([305, 301], $brand['product_positions']);
    }

    public function testMassSliderUpdatesOnlyVisibilityForSelectedStoreAndOptions(): void
    {
        $adapter = $this->createMock(AdapterInterface::class);
        $adapter->expects($this->once())->method('insertOnDuplicate')->with(
            'kramkit_navigation_brand',
            [
                ['store_id' => 3, 'option_id' => 4, 'slider' => 0],
                ['store_id' => 3, 'option_id' => 8, 'slider' => 0],
            ],
            ['slider']
        );
        $resource = $this->createStub(ResourceConnection::class);
        $resource->method('getConnection')->willReturn($adapter);
        $resource->method('getTableName')->willReturnArgument(0);
        (new Repository($resource))->setSlider(3, [8, 4], false);
    }

    public function testManualOrderKeepsTheNativeFallbackPositionAscending(): void
    {
        $context = new Context();
        $context->set(['product_positions' => [305, 301]], 'manufacturer');
        $scope = $this->createStub(ScopeConfigInterface::class);
        $settings = new Settings($scope, new Config($scope));
        $plugin = new Toolbar($context, $settings, new Sort($this->createStub(Manager::class), $settings));
        $toolbar = (new \ReflectionClass(ProductToolbar::class))->newInstanceWithoutConstructor();
        $toolbar->setData('_current_grid_order', ManualOrder::OPTION);
        $toolbar->setData('_current_grid_direction', 'desc');
        $collection = $this->createMock(Collection::class);
        $collection->expects($this->once())->method('addFieldToFilter')
            ->with(ManualOrder::CRITERION, self::isInstanceOf(ManualOrder::class));
        $plugin->aroundSetCollection($toolbar, static function () use ($toolbar): ProductToolbar {
            self::assertSame('position', $toolbar->getCurrentOrder());
            self::assertSame('asc', $toolbar->getCurrentDirection());
            return $toolbar;
        }, $collection);
        self::assertSame(ManualOrder::OPTION, $toolbar->getCurrentOrder());
    }

    public function testWidgetAndTooltipAcceptOnlySafePresentationValues(): void
    {
        $display = Display::options(
            ['image_width' => 999, 'color' => '#a0b2c4', 'background' => 'url(evil)', 'logos' => false],
            true
        );
        self::assertSame(800, $display['image_width']);
        self::assertSame('#a0b2c4', $display['color']);
        self::assertNull($display['background']);
        self::assertFalse($display['logos']);
        self::assertSame([
            ['text' => 'Amber {image} '],
            ['image' => '/media/amber.webp', 'alt' => 'Amber emblem'],
        ], Text::tooltip('{title} {small_image}', [
            'label' => 'Amber {image}', 'small_image' => '/media/amber.webp', 'small_alt' => 'Amber emblem',
        ]));
    }
}
