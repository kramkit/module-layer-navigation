<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Test\Unit;

use KramKit\LayerNavigation\Model\Content\ListingHead;
use KramKit\LayerNavigation\Plugin\Content\ListingRelations;
use Magento\Framework\View\Asset\Collection;
use Magento\Framework\View\Asset\Remote;
use Magento\Framework\View\Page\Config;
use Magento\Framework\View\Page\Title;
use Magento\Framework\View\Result\Page;
use PHPUnit\Framework\TestCase;

final class ListingRelationsTest extends TestCase
{
    public function testExplicitRelationsWinWithoutRecreatingAnOmittedLink(): void
    {
        $listing = new ListingHead();
        $listing->begin([]);
        $listing->remember('canonical', '/amber.html');
        $listing->remember('prev', '/amber.html?p=2');
        $listing->remember('next', '/amber.html?p=4');
        $assets = new Collection();
        $assets->add('kramkit_seo_canonical_', new Remote('/category.html', 'canonical'));
        $assets->add('kramkit_seo_prev_', new Remote('/category.html?p=2', 'prev'));
        $assets->add('language', new Remote('/fr/', 'alternate'));

        $page = $this->pageResult($assets, 'INDEX,FOLLOW');
        $plugin = new ListingRelations($listing);
        $plugin->beforeRenderResult($page);
        $plugin->beforeRenderResult($page);
        self::assertSame(['language', 'kramkit_canonical', 'kramkit_prev'], array_keys($assets->getAll()));
        self::assertSame('/amber.html', $assets->getAll()['kramkit_canonical']->getUrl());
        self::assertSame('/amber.html?p=2', $assets->getAll()['kramkit_prev']->getUrl());
    }

    public function testLaterNoindexSuppressesOnlyCanonicalAndDoesNotLeakToNextRequest(): void
    {
        $listing = new ListingHead();
        $listing->begin(['canonical_on_noindex' => false]);
        $assets = new Collection();
        $assets->add('kramkit_seo_canonical_', new Remote('/category.html', 'canonical'));
        $assets->add('kramkit_next', new Remote('/category.html?p=2', 'next'));
        $plugin = new ListingRelations($listing);
        $plugin->beforeRenderResult($this->pageResult($assets, 'noindex,follow'));
        self::assertSame(['kramkit_next'], array_keys($assets->getAll()));
        $listing->remember('canonical', '/custom.html');
        $listing->_resetState();
        $assets->add('kramkit_seo_canonical_', new Remote('/next.html', 'canonical'));
        $plugin->beforeRenderResult($this->pageResult($assets, 'NOINDEX,FOLLOW'));
        self::assertSame('/next.html', $assets->getAll()['kramkit_seo_canonical_']->getUrl());
    }

    public function testListingRobotsPriorityRequiresOptInAndAnExplicitDirective(): void
    {
        $listing = new ListingHead();
        $listing->begin([]);
        $listing->rememberRobots('INDEX,FOLLOW');
        self::assertNull($listing->robots());
        $listing->begin(['prefer_listing_rules' => true]);
        self::assertNull($listing->robots());
        $listing->begin(['prefer_listing_rules' => true]);
        $listing->rememberRobots('INDEX,FOLLOW');
        $head = $this->createMock(Config::class);
        $plugin = new ListingRelations($listing);
        self::assertSame(['INDEX,FOLLOW'], $plugin->beforeSetRobots($head, 'NOINDEX,FOLLOW'));
        $head->expects(self::once())->method('setRobots')->with('INDEX,FOLLOW');
        $head->method('getAssetCollection')->willReturn(new Collection());
        $page = $this->createStub(Page::class);
        $page->method('getConfig')->willReturn($head);
        (new ListingRelations($listing))->beforeRenderResult($page);
        $listing->_resetState();
        self::assertNull($listing->robots());
        self::assertNull($plugin->beforeSetRobots($head, 'NOINDEX,FOLLOW'));
    }

    public function testOnlyExplicitFieldsAndTheCurrentPageTitleCanOverrideSeoMetadata(): void
    {
        $listing = new ListingHead();
        $plugin = new ListingRelations($listing);
        $title = $this->createStub(Title::class);
        $title->method('get')->willReturn('Amber · Page 2 | Store');
        $title->method('getShortHeading')->willReturn('Amber · Page 2');
        $listing->begin([]);
        $listing->rememberText('title', 'Amber');
        self::assertNull($listing->text('title'));
        $listing->begin(['prefer_listing_rules' => true]);
        $listing->rememberText('title', 'Amber');
        $listing->rememberTitle($title);
        $listing->rememberText('description', 'An amber collection');
        $head = $this->createMock(Config::class);
        $head->method('getTitle')->willReturn($title);
        $head->expects(self::once())->method('setMetaTitle')->with('Amber · Page 2 | Store');
        $head->expects(self::once())->method('setMetadata')->with('description', 'An amber collection');
        $page = $this->createStub(Page::class);
        $page->method('getConfig')->willReturn($head);
        $plugin->beforeRenderResult($page);
        self::assertSame('Amber · Page 2', $listing->text('title'));
        self::assertSame('Amber · Page 2 | Store', $plugin->afterGet($title, 'Generic category'));
        self::assertSame('Other', $plugin->afterGet($this->createStub(Title::class), 'Other'));
        $listing->_resetState();
        self::assertSame('Generic category', $plugin->afterGet($title, 'Generic category'));
        self::assertNull($listing->text('description'));
    }

    public function testSuffixOnlyRulesUseLateSeoTextWithoutTakingOwnershipOfTheBase(): void
    {
        $listing = new ListingHead();
        $settings = ['title_page_number' => true, 'description_page_number' => true];
        $listing->begin($settings);
        $listing->rememberPagination(2, 'Page 2');
        self::assertFalse($listing->needsSuffix('title'));
        $listing->begin($settings + ['prefer_listing_rules' => true]);
        $listing->rememberPagination(2, 'Page 2');
        $title = $this->createMock(Title::class);
        $title->method('getShortHeading')->willReturn('Trail Shoes');
        $title->method('get')->willReturn('Trail Shoes');
        $title->expects(self::once())->method('set')->with('Trail Shoes · Page 2');
        $head = $this->createMock(Config::class);
        $head->method('getTitle')->willReturn($title);
        $head->method('getDescription')->willReturnOnConsecutiveCalls(
            'Trail &amp; Shoes',
            'Trail &amp; Shoes · Page 2'
        );
        $head->expects(self::exactly(2))->method('setMetadata')->with('description', 'Trail & Shoes · Page 2');
        $page = $this->createStub(Page::class);
        $page->method('getConfig')->willReturn($head);
        $plugin = new ListingRelations($listing);
        $plugin->beforeRenderResult($page);
        $plugin->beforeRenderResult($page);
        self::assertSame('Trail Shoes · Page 2', $plugin->afterGet($title, 'Trail Shoes'));
        self::assertNull($listing->text('title'));
        $listing->_resetState();
        self::assertFalse($listing->needsSuffix('description'));
        self::assertSame('Trail Shoes', $plugin->afterGet($title, 'Trail Shoes'));
    }

    public function testMagentoStoreSuffixStaysLastAndAnExistingPageSuffixIsNeverDoubled(): void
    {
        $listing = new ListingHead();
        $listing->begin(['prefer_listing_rules' => true, 'title_page_number' => true]);
        $listing->rememberPagination(2, 'Page 2');
        $title = $this->createStub(Title::class);
        $title->method('getShortHeading')->willReturn('Trail Shoes');
        $title->method('get')->willReturnOnConsecutiveCalls('Trail Shoes | Store', 'Trail Shoes · Page 2 | Store');
        $listing->decorateTitle($title);
        self::assertSame('Trail Shoes · Page 2 | Store', $listing->renderedTitle($title));
        $existing = $this->createMock(Title::class);
        $existing->method('getShortHeading')->willReturn('Trail Shoes · Page 2');
        $existing->method('get')->willReturn('Trail Shoes · Page 2 | Store');
        $existing->expects(self::never())->method('set');
        $listing->decorateTitle($existing);
        self::assertSame('Trail Shoes · Page 2 | Store', $listing->renderedTitle($existing));
    }

    private function pageResult(Collection $assets, string $robots): Page
    {
        $head = $this->createStub(Config::class);
        $head->method('getRobots')->willReturn($robots);
        $head->method('getAssetCollection')->willReturn($assets);
        $head->method('addRemotePageAsset')->willReturnCallback(
            static function ($url, $rel, $properties, $name) use ($assets): void {
                $assets->add($name, new Remote($url, $rel));
            }
        );
        $page = $this->createStub(Page::class);
        $page->method('getConfig')->willReturn($head);
        return $page;
    }
}
