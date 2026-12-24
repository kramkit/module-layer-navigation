<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Test\Unit\Facet;

use KramKit\LayerNavigation\Model\Facet\ListingUrl;
use KramKit\LayerNavigation\Model\Facet\Selection;
use KramKit\LayerNavigation\Plugin\Facet\ClearUrl;
use KramKit\LayerNavigation\Plugin\Facet\ItemUrl;
use Magento\Catalog\Model\Layer\Filter\Item;
use Magento\CatalogSearch\Model\Layer\Filter\Attribute;
use Magento\CatalogSearch\Model\ResourceModel\Fulltext\Collection;
use Magento\Framework\UrlInterface;
use Magento\LayeredNavigation\Block\Navigation\State;
use Magento\Theme\Block\Html\Pager;
use PHPUnit\Framework\TestCase;

final class FacetUrlTest extends TestCase
{
    public function testFullSelectionAllowsRemovalButNoAdditionalOption(): void
    {
        $selection = new Selection(
            $this->createStub(Collection::class),
            array_fill(1, Selection::MAX_VALUES, 'Value')
        );
        self::assertFalse($selection->canAdd());
        self::assertSame(implode(',', $selection->values()), $selection->queryValue('500', false));
        self::assertSame(implode(',', range(2, Selection::MAX_VALUES)), $selection->queryValue('1', false));
    }

    public function testToggleAndRemoveKeepOtherSelectionsAndResetPage(): void
    {
        $url = $this->listingUrl([
            [['color' => '12,18,24', 'p' => null], false, 'added'],
            [['color' => '18', 'p' => null], false, 'toggled'],
            [['color' => '18', 'p' => null], true, 'removed'],
            [['color' => null, 'p' => null], true, 'last-removed'],
        ]);
        $plugin = new ItemUrl($url);
        $collection = $this->createStub(Collection::class);
        $selection = new Selection($collection, [18 => 'Green', 12 => 'Blue']);
        $lastSelection = new Selection($collection, [12 => 'Blue']);

        self::assertSame('added', $plugin->aroundGetUrl($this->item('color', '24', $selection), fn () => 'native'));
        self::assertSame('toggled', $plugin->aroundGetUrl($this->item('color', '12', $selection), fn () => 'native'));
        self::assertSame('removed', $plugin->aroundGetRemoveUrl(
            $this->item('color', '12', $selection),
            fn () => 'native'
        ));
        self::assertSame('last-removed', $plugin->aroundGetRemoveUrl(
            $this->item('color', '12', $lastSelection),
            fn () => 'native'
        ));
        self::assertSame('native', $plugin->aroundGetUrl($this->item('color', '12'), fn () => 'native'));
    }

    public function testClearAllResetsSelectionsAndPagination(): void
    {
        $url = $this->listingUrl([
            [['color' => null, 'brand' => null, 'p' => null], true, 'cleared'],
        ]);
        $selection = new Selection($this->createStub(Collection::class), [12 => 'Blue', 18 => 'Green']);
        $state = $this->createStub(State::class);
        $state->method('getActiveFilters')->willReturn([
            $this->item('color', '12', $selection),
            $this->item('color', '18', $selection),
            $this->item('brand', '2'),
        ]);

        self::assertSame('cleared', (new ClearUrl($url))->aroundGetClearUrl($state, fn () => 'native'));
    }

    private function item(string $code, string $value, ?Selection $selection = null): Item
    {
        $filter = $this->createStub(Attribute::class);
        $filter->method('getRequestVar')->willReturn($code);
        return new Item($this->createStub(UrlInterface::class), $this->createStub(Pager::class), [
            'filter' => $filter,
            'value' => $value,
            Selection::ITEM_SELECTION => $selection,
        ]);
    }

    private function listingUrl(array $expectations): ListingUrl
    {
        $url = $this->createMock(UrlInterface::class);
        $pager = $this->createStub(Pager::class);
        $pager->method('getPageVarName')->willReturn('p');
        $call = 0;
        $url->expects($this->exactly(count($expectations)))->method('getUrl')->willReturnCallback(
            static function (string $route, array $params) use ($expectations, &$call): string {
                [$query, $escaped, $result] = $expectations[$call++];
                self::assertSame('*/*/*', $route);
                self::assertSame([
                    '_current' => true,
                    '_use_rewrite' => true,
                    '_query' => $query,
                    '_escape' => $escaped,
                ], $params);
                return $result;
            }
        );

        return new ListingUrl($url, $pager);
    }
}
