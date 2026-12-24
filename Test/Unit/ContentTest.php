<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Test\Unit;

use InvalidArgumentException;
use KramKit\LayerNavigation\Model\Content\Composition;
use KramKit\LayerNavigation\Model\Content\ListingHead;
use KramKit\LayerNavigation\Model\Content\ListingLinks;
use KramKit\LayerNavigation\Model\Content\Rules;
use KramKit\LayerNavigation\Observer\Content\Page;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\View\Asset\GroupedCollection;
use Magento\Framework\View\Asset\Remote;
use Magento\Framework\View\Page\Config as PageConfig;
use Magento\Framework\View\Page\Title;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;
use ReflectionProperty;

final class ContentTest extends TestCase
{
    public function testStrictMatchingAndDeterministicTieBreak(): void
    {
        $rules = Rules::decode('landings', '{
            "loose":{"category":12,"conditions":{"color":[9]},"strict":false,"priority":5,"title":"Loose"},
            "strict-a":{"category":12,"conditions":{"color":[9]},"priority":10,"title":"First"},
            "strict-b":{"category":12,"conditions":{"color":[9]},"priority":10,"title":"Second"}
        }');
        self::assertSame('First', Composition::landing($rules, 12, ['color' => ['9']])['title']);
        self::assertSame('Loose', Composition::landing($rules, 12, ['color' => ['9', '12']])['title']);
        self::assertSame('Loose', Composition::landing($rules, 12, ['color' => ['9'], 'size' => ['4']])['title']);
        self::assertSame([], Composition::landing($rules, 13, ['color' => ['9']]));
    }

    public function testConditionsMatchAcrossConfiguredCategoriesAndStoreViews(): void
    {
        $rules = Rules::decode('landings', '{
            "focused":{"categories":[12,18,12],"stores":[4,6],"conditions":{"color":[9],"kk_stock":["in"]},
                "top_block":"hero","mixed_display":true,"inherit_category_description":false},
            "fallback":{"category":12,"conditions":{"color":[9]},"strict":false}
        }');
        $applied = ['color' => ['9'], 'kk_stock' => ['in']];
        self::assertSame([12, 18], Composition::categories($rules['focused']));
        self::assertSame($rules['focused'], Composition::landing($rules, 18, $applied, 6));
        self::assertSame($rules['fallback'], Composition::landing($rules, 12, $applied, 5));
        self::assertSame([], Composition::landing($rules, 18, $applied + ['price' => ['5-20']], 4));
        self::assertTrue(Composition::mixedDisplay($rules['focused']));
        self::assertFalse(Composition::mixedDisplay(['mixed_display' => true]));
        self::assertTrue(Composition::description([], $rules['focused'], [])['hide_base']);
    }

    public function testCanonicalPathsKeepSafeFilterParametersAndNormalizeStoreRelativePaths(): void
    {
        $rules = Rules::decode(
            'landings',
            '{"test":{"categories":[5],"canonical_path":"/boots.html?size=12%2C13&color=7"}}'
        );
        self::assertSame('boots.html?color=7&size=12%2C13', $rules['test']['canonical_path']);
        self::assertNull(ListingLinks::relative('boots.html?color=1&color=2'));
        self::assertNull(ListingLinks::relative('boots.html?x=1#fragment'));
        self::assertNull(ListingLinks::relative('shoes/%2e%2e/boots.html'));
        self::assertNull(ListingLinks::relative('shoes/a%2fb'));
    }

    public function testCompositionAndInheritance(): void
    {
        $rules = Rules::decode('options', '{
            "b":{"attribute":"color","option":9,"title":"Red","placement":"before","image":"wysiwyg/red.webp"},
            "a":{"attribute":"brand","option":5,"title":"Trail","placement":"after","image":"wysiwyg/trail.jpg"},
            "c":{"attribute":"size","option":11,"title":"Large"}
        }');
        $matched = Composition::options($rules, ['color' => ['9'], 'brand' => ['5']]);
        self::assertSame('Red | Gear | Trail', Composition::text('title', 'Gear', $matched, [], ' | '));
        self::assertSame(
            'Gear | Trail',
            Composition::text('title', 'Gear', $matched, ['title' => 'Trail', 'placement' => 'after'], ' | ')
        );
        self::assertSame('Landing', Composition::text('title', 'Gear', $matched, ['title' => 'Landing'], ' | '));
        self::assertSame('wysiwyg/trail.jpg', Composition::asset('image', $matched, ['category' => 12])['image']);
        self::assertSame([], Composition::asset('image', $matched, ['category' => 12, 'inherit_empty' => false]));
    }

    public function testRobotsPriorityAndPagination(): void
    {
        $rules = Rules::decode('seo', '{
            "single":"INDEX,FOLLOW","multiple":"NOINDEX,FOLLOW","paged":"NOINDEX,FOLLOW",
            "attributes":{"color":{"single":"INDEX,NOFOLLOW","multiple":"NOINDEX,NOFOLLOW"}}
        }');
        self::assertNull(Composition::robots($rules, [], [], 1));
        self::assertSame('NOINDEX,FOLLOW', Composition::robots($rules, [], [], 2));
        self::assertSame('INDEX,NOFOLLOW', Composition::robots($rules, [], ['color' => ['9']], 1));
        self::assertSame('NOINDEX,NOFOLLOW', Composition::robots($rules, [], ['color' => ['9', '11']], 1));
        self::assertSame('INDEX,FOLLOW', Composition::robots($rules, [], ['size' => ['10', '11']], 1));
        self::assertSame('NOINDEX,FOLLOW', Composition::robots($rules, [], ['size' => ['10'], 'shape' => ['2']], 1));
        self::assertSame('NOINDEX,NOFOLLOW', Composition::robots($rules, [], ['color' => ['9']], 2));
        self::assertSame(
            'INDEX,FOLLOW',
            Composition::robots($rules, ['robots' => 'INDEX,FOLLOW'], ['color' => ['9']], 2)
        );
    }

    public function testCanonicalOmitsUnrelatedRequestState(): void
    {
        $current = 'https://example.test/catalog/red.html?tracking=old#x';
        $pure = 'https://example.test/catalog.html';
        $filters = ListingLinks::filters(['color' => ['12', '9'], 'broken?field' => ['6']]);
        self::assertSame(
            'https://example.test/catalog/red.html?color=9%2C12&p=2',
            ListingLinks::canonical('current', $current, $pure, $filters, [], 'p', 2)
        );
        self::assertSame(
            'https://example.test/catalog/red.html?color=9%2C12',
            ListingLinks::canonical('first', $current, $pure, $filters, [], 'p', 2)
        );
        self::assertSame($pure, ListingLinks::canonical('pure', $current, $pure, $filters, [], 'p', 2));
        self::assertSame(
            'https://example.test/catalog/red.html',
            ListingLinks::canonical('path', $current, $pure, $filters, [], 'p', 2)
        );
    }

    public function testCanonicalOnNoindexIsOptionalAndKeepsExistingDefault(): void
    {
        $seo = Rules::decode('seo', '{"canonical_on_noindex":false}');
        self::assertTrue(ListingLinks::allowsCanonical([], 'NOINDEX,FOLLOW'));
        self::assertTrue(ListingLinks::allowsCanonical(['canonical_on_noindex' => true], 'NOINDEX,NOFOLLOW'));
        self::assertTrue(ListingLinks::allowsCanonical($seo, 'INDEX,NOFOLLOW'));
        self::assertFalse(ListingLinks::allowsCanonical($seo, 'NOINDEX,FOLLOW'));
        self::assertFalse(ListingLinks::allowsCanonical($seo, 'nofollow, noindex'));
    }

    public function testCanonicalRemovalPreservesPaginationAndAlternateLinks(): void
    {
        $url = 'https://example.test/catalog.html';
        $existing = [
            $url => new Remote($url, 'canonical'),
            'kramkit_canonical' => new Remote($url . '?color=9', 'canonical'),
            'kramkit_prev' => new Remote($url, 'prev'),
            'kramkit_next' => new Remote($url . '?p=3', 'next'),
            'alternate' => new Remote('https://example.test/en/catalog.html', 'alternate'),
        ];
        $assets = $this->createMock(GroupedCollection::class);
        $assets->method('getAll')->willReturn($existing);
        $removed = [];
        $assets->expects(self::exactly(2))->method('remove')->willReturnCallback(
            static function (string $key) use (&$removed): void {
                $removed[] = $key;
            }
        );
        $page = $this->createStub(PageConfig::class);
        $page->method('getAssetCollection')->willReturn($assets);

        Page::removeCanonical($page);

        self::assertSame([$url, 'kramkit_canonical'], $removed);
    }

    public function testVisibleContentAndMetadataUseIndependentSourcesAndPlacements(): void
    {
        $rules = Rules::decode('options', '{
            "red":{"attribute":"color","option":9,"title":"Red","meta_title":"Red gear","priority":5},
            "wide":{"attribute":"size","option":2,"title":"Wide","meta_title":"Wide fit",
                "meta_keywords":"wide, hiking"},
            "brand":{"attribute":"manufacturer","option":5,"title":"Trail","meta_title":"Trail"}
        }');
        $applied = ['color' => ['9'], 'size' => ['2'], 'manufacturer' => ['5']];
        $options = Composition::options($rules, $applied, 'manufacturer');
        $body = Composition::sources($options, ['color']);
        $meta = Composition::sources($options, ['size']);
        self::assertSame(['red', 'wide'], array_keys(Composition::sources($options, null)));
        self::assertSame([], Composition::sources($options, []));
        self::assertSame('Red ∙ Gear', Composition::text('title', 'Gear', $body, [], ' ∙ ', 'before'));
        self::assertSame('Gear · Red', Composition::text('title', 'Gear', $body, [], ' · ', 'after'));
        self::assertSame('Red', Composition::text('title', 'Gear', $body, [], ' · ', 'replace'));
        self::assertSame('Gear', Composition::text('title', 'Gear', $body, [], ' · ', 'off'));
        self::assertSame('Wide fit | Gear', Composition::text('meta_title', 'Gear', $meta, [], ' | ', 'before'));
        self::assertSame('gear, wide, hiking', Composition::text('meta_keywords', 'gear', $meta, [], ', ', 'after'));
        self::assertSame('gear', Composition::text('meta_keywords', 'gear', $meta, [], ', ', 'off'));
        $landing = ['meta_title' => 'Landing'];
        self::assertSame('Landing', Composition::text('meta_title', 'Gear', $meta, $landing, ' ', 'off'));
    }

    public function testDescriptionPlacementPreservesLegacyAndBlankFallback(): void
    {
        $legacy = ['warm' => ['top' => 'Warm trail gear', 'bottom' => 'Size guide']];
        $this->assertSame([
            'options' => $legacy, 'landing' => [], 'parts' => null, 'hide_base' => false, 'joiner' => "\n\n",
        ], Composition::description($legacy, [], []));

        $replacement = Composition::description($legacy, [], ['description_placement' => 'replace']);
        self::assertSame(['Warm trail gear'], $replacement['parts']['replace']);
        self::assertTrue($replacement['hide_base']);
        self::assertSame(['warm' => ['bottom' => 'Size guide']], $replacement['options']);

        $landing = ['category' => 4, 'description' => '', 'placement' => 'replace'];
        $blank = Composition::description([], $landing, ['description_placement' => 'replace']);
        self::assertSame([], $blank['parts']['replace']);
        self::assertFalse($blank['hide_base']);
        self::assertTrue(Composition::description([], $landing, ['use_category_description' => false])['hide_base']);

        $landing['description'] = 'A landing-only description';
        self::assertSame(
            ['A landing-only description'],
            Composition::description($legacy, $landing, ['description_placement' => 'off'])['parts']['replace']
        );
        self::assertSame(
            ['Warm trail gear'],
            Composition::description($legacy, [], ['description_placement' => 'before'])['parts']['before']
        );
    }

    public function testAssetPoliciesAndUnicodeJoiners(): void
    {
        $policy = Rules::decode('composition', '{
            "source_attributes":["color","color"],"title_joiner":" ₽ ",
            "image_policy":"replace","top_block_policy":"off",
            "metadata":{"source_attributes":[],"description_joiner":" — ","keywords_placement":"off"}
        }');
        self::assertSame(['color'], $policy['source_attributes']);
        self::assertSame([], $policy['metadata']['source_attributes']);
        self::assertSame(' ₽ ', $policy['title_joiner']);
        self::assertSame(' — ', $policy['metadata']['description_joiner']);

        $options = [
            ['image' => '', 'top_block' => 'top-red', 'bottom_block' => 'bottom-red'],
            ['image' => 'wysiwyg/red.webp', 'top_block' => 'top-blue'],
        ];
        self::assertSame('wysiwyg/red.webp', Composition::asset('image', $options, [], 'replace')['image']);
        self::assertSame('top-red', Composition::asset('top_block', $options, [], 'replace')['top_block']);
        self::assertSame('bottom-red', Composition::asset('bottom_block', $options, [])['bottom_block']);
        self::assertSame([], Composition::asset('top_block', $options, [], 'off'));
        self::assertSame(
            'landing',
            Composition::asset('top_block', $options, ['top_block' => 'landing'], 'off')['top_block']
        );
        self::assertSame([], Composition::asset('image', $options, ['inherit_empty' => false]));
    }

    public function testPaginationSuffixAppliesOnlyToNonemptyMetadataAfterPageOne(): void
    {
        $flags = Rules::decode('seo', '{"title_page_number":true,"description_page_number":false}');
        self::assertTrue($flags['title_page_number']);
        self::assertFalse($flags['description_page_number']);
        self::assertSame('Gear', Composition::pageSuffix('Gear', 1, 'Page 1'));
        self::assertSame('', Composition::pageSuffix('', 2, 'Page 2'));
        $compact = 'Shop (Page 2)|Hyvä';
        self::assertSame($compact, Composition::pageSuffix($compact, 2, 'Page 2'));
        $decorated = 'Shop KramKit Trail (Page 2) — Hyvä';
        self::assertSame($decorated, Composition::pageSuffix($decorated, 2, 'Page 2'));
        self::assertSame('Page 20 | Shop · Page 2', Composition::pageSuffix('Page 20 | Shop', 2, 'Page 2'));
        $title = Composition::pageSuffix('Gear', 2, 'Page 2');
        self::assertSame('Gear · Page 2', $title);
        self::assertSame($title, Composition::pageSuffix($title, 2, 'Page 2'));
        self::assertSame('Gear (Page 2)', Composition::pageSuffix(
            'Gear (Page 2)',
            2,
            'Page 2'
        ));
    }

    public function testTitleAndDescriptionPaginationFlagsAreIndependent(): void
    {
        $scope = $this->createStub(ScopeConfigInterface::class);
        $scope->method('getValue')->willReturnCallback(
            static fn (string $path): string => $path === 'design/head/title_prefix' ? 'Store ' : ''
        );
        $title = (new Title($scope))->set('Gear');
        $description = 'Find gear &amp; supplies.';
        $page = $this->createMock(PageConfig::class);
        $page->method('getTitle')->willReturn($title);
        $page->method('getDescription')->willReturnCallback(static function () use (&$description): string {
            return $description;
        });
        $page->expects(self::once())->method('setDescription')->willReturnCallback(
            static function (string $value) use (&$description): void {
                $description = htmlspecialchars($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            }
        );
        $observer = (new ReflectionClass(Page::class))->newInstanceWithoutConstructor();
        (new ReflectionProperty(Page::class, 'page'))->setValue($observer, $page);
        (new ReflectionProperty(Page::class, 'listingHead'))->setValue($observer, new ListingHead());
        $append = new ReflectionMethod(Page::class, 'paginationMetadata');
        $append->invoke($observer, ['title_page_number' => true, 'description_page_number' => true], 1);
        self::assertSame('Gear', $title->getShortHeading());
        self::assertSame('Find gear &amp; supplies.', $description);

        $append->invoke($observer, ['title_page_number' => true], 2);
        self::assertSame('Gear · Page 2', $title->getShortHeading());
        self::assertSame(1, substr_count($title->get(), 'Store'));
        self::assertSame('Find gear &amp; supplies.', $description);

        $append->invoke($observer, ['description_page_number' => true], 2);
        $append->invoke($observer, ['description_page_number' => true, 'title_page_number' => true], 2);
        self::assertSame('Gear · Page 2', $title->getShortHeading());
        self::assertSame('Find gear &amp; supplies. · Page 2', $description);
    }

    public function testCanonicalPolicySelectsItsContextAndRespectsLandingOverride(): void
    {
        $seo = Rules::decode('seo', '{
            "canonical":"current",
            "canonical_by_context":{"category":"first_value","brand":"pure","all_products":"path"}
        }');
        self::assertSame('first_value', ListingLinks::canonicalMode($seo, [], ListingLinks::CATEGORY));
        self::assertSame('pure', ListingLinks::canonicalMode($seo, [], ListingLinks::BRAND));
        self::assertSame('path', ListingLinks::canonicalMode($seo, [], ListingLinks::ALL_PRODUCTS));
        self::assertSame('current', ListingLinks::canonicalMode($seo, [], 'search'));
        self::assertSame('brand', ListingLinks::canonicalMode($seo, ['canonical' => 'brand'], ListingLinks::CATEGORY));
        self::assertSame('pure', ListingLinks::canonicalMode($seo, ['canonical' => 'inherit'], ListingLinks::BRAND));
        $seo['canonical_by_context']['brand'] = 'inherit';
        self::assertSame('current', ListingLinks::canonicalMode($seo, [], ListingLinks::BRAND));
    }

    public function testCanonicalFirstValueReducesEachAppliedFilterAndKeepsSearchContext(): void
    {
        $url = 'https://example.test/catalogsearch/result/';
        $applied = ['color' => ['12', '9'], 'kk_categories' => ['17', '7'], 'price' => ['20-25|40-45']];
        $all = ListingLinks::filters($applied);
        $first = ListingLinks::filters($applied, true);
        self::assertSame(
            'https://example.test/catalogsearch/result/?color=9&kk_categories=7&price=20-25%7C40-45&q=boots',
            ListingLinks::canonical('first_value', $url, $url, $all, ['q' => 'boots'], 'p', 2, $first)
        );
        self::assertSame(
            'https://example.test/brands/amber-4',
            ListingLinks::canonical('brand', $url, $url, $all, [], 'p', 2, [], 'https://example.test/brands/amber-4')
        );
        self::assertSame($url, ListingLinks::canonical('brand', $url, $url, $all, [], 'p', 2));
    }

    #[DataProvider('invalidRules')]
    public function testRejectsInvalidRules(string $field, string $json): void
    {
        $this->expectException(InvalidArgumentException::class);
        Rules::decode($field, $json);
    }

    public static function invalidRules(): array
    {
        return [
            ['options', '{"red":{"attribute":"color","option":"nine"}}'],
            ['options', '{"red":{"attribute":"color","option":9,"image":"https://elsewhere.test/x.png"}}'],
            ['options', '{"red":{"attribute":"color","option":9,"image":"wysiwyg/../x.png"}}'],
            ['options', '{"red":{"attribute":"color","option":9},"duplicate":{"attribute":"color","option":9}}'],
            ['options', '{"red":{"attribute":"color","option":9,"alias":"red"}'
                . ',"duplicate":{"attribute":"color","option":10,"alias":"red"}}'],
            ['options', '{"red":{"attribute":"color","option":9,"alias":"o99"}}'],
            ['landings', '{"red":{"category":12,"canonical_path":"//other.test/p"}}'],
            ['landings', '{"red":{"category":12,"canonical_path":"hello/../world"}}'],
            ['landings', '{"red":{"category":12,"conditions":{"bad code":[9]}}}'],
            ['seo', '{"paged":"NOFOLLOW,NOINDEX"}'],
            ['seo', '{"canonical_by_context":{"other":"pure"}}'],
            ['seo', '{"canonical_by_context":{"brand":"invalid"}}'],
            ['seo', '{"canonical_on_noindex":"no"}'],
            ['seo', '{"prefer_listing_rules":"yes"}'],
            ['seo', '{"description_page_number":"yes"}'],
            ['composition', '{"source_attributes":"color"}'],
            ['composition', '{"metadata":{"source_attributes":["color","invalid code"]}}'],
            ['composition', '{"image_policy":"delete"}'],
            ['composition', '{"metadata":{"keywords_placement":"append"}}'],
            ['composition', '{"metadata":{"description_joiner":"\u202e"}}'],
        ];
    }
}
