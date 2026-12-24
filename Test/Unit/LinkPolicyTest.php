<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Test\Unit;

use KramKit\LayerNavigation\Model\Content\LinkPolicy;
use KramKit\LayerNavigation\Model\Content\Rules;
use KramKit\LayerNavigation\Model\FriendlyUrl\Codec;
use KramKit\LayerNavigation\Model\FriendlyUrl\Syntax;
use KramKit\LayerNavigation\Model\Scroll\Customization;
use PHPUnit\Framework\TestCase;

final class LinkPolicyTest extends TestCase
{
    public function testLinkRobotsDistinguishAttributesFromValues(): void
    {
        $seo = Rules::decode('seo', '{"nofollow":"auto","multiple":"NOINDEX,FOLLOW"}');
        $pair = ['color' => ['1'], 'size' => ['42']];
        self::assertFalse(LinkPolicy::restricted($seo, [], ['color' => ['1', '2']]));
        self::assertTrue(LinkPolicy::restricted($seo, [], $pair));
        self::assertFalse(LinkPolicy::restricted($seo, ['robots' => 'INDEX,FOLLOW'], $pair));
        self::assertTrue(LinkPolicy::restricted($seo, ['robots' => 'INDEX,NOFOLLOW'], $pair));
        $seo['attributes']['color']['multiple'] = 'NOINDEX,FOLLOW';
        self::assertTrue(LinkPolicy::restricted($seo, [], ['color' => ['1', '2']]));
    }

    public function testSectionBoundary(): void
    {
        $codec = new Codec(Syntax::config('{"exclude":["sale","gear/outlet"]}'));
        self::assertFalse($codec->accepts('sale'));
        self::assertFalse($codec->accepts('gear/outlet/boots.html'));
        self::assertFalse($codec->accepts('sale/women/boots.html'));
        self::assertTrue($codec->accepts('saleable/boots.html'));
    }

    public function testScrollRestrictions(): void
    {
        self::assertTrue(Customization::valid('loader_path', 'wysiwyg/loading.gif'));
        self::assertFalse(Customization::valid('loader_path', '../media/a.png'));
        self::assertFalse(Customization::valid('loader_path', 'https://example.org/a.png'));
        self::assertTrue(Customization::valid('background', '#123def'));
        self::assertFalse(Customization::valid('background', '#123;'));
        self::assertTrue(Customization::valid('list_selector', '#products .grid > ol'));
        self::assertFalse(Customization::valid('list_selector', 'main, body'));
        self::assertFalse(Customization::valid('page_limit', '51'));
        self::assertTrue(Customization::valid('automatic_limit', '12'));
    }
}
