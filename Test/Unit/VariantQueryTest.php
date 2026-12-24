<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Test\Unit;

use KramKit\LayerNavigation\Model\Cache\ListingIdentity;
use KramKit\LayerNavigation\Model\Variant\Mapping;
use KramKit\LayerNavigation\Model\Variant\Query;
use PHPUnit\Framework\TestCase;

final class VariantQueryTest extends TestCase
{
    public function testCountsMergeDistinctParentsAndOrdinaryProducts(): void
    {
        $other = ['buckets' => [['key' => 3, 'doc_count' => 21]]];
        $raw = ['aggregations' => [
            'color_bucket' => [
                'kk_regular' => ['options' => ['buckets' => [['key' => 4, 'doc_count' => 3]]]],
                'kk_children' => ['matching' => ['options' => ['buckets' => [
                    ['key' => 4, 'doc_count' => 5, 'parents' => ['doc_count' => 2]],
                    ['key' => 6, 'doc_count' => 2, 'parents' => ['doc_count' => 1]],
                ]]]],
            ],
            'category_bucket' => $other,
        ]];
        $result = (new Query())->merge($raw);
        self::assertSame($other, $result['aggregations']['category_bucket']);
        self::assertSame([
            ['key' => 4, 'doc_count' => 5],
            ['key' => 6, 'doc_count' => 1],
        ], $result['aggregations']['color_bucket']['buckets']);
    }

    public function testOneNestedQueryForAllVariantAxesAndSeparateMustForEachRequiredOption(): void
    {
        $native = ['query' => ['term' => ['visibility' => 4]], 'aggregations' => [
            'color_bucket' => ['terms' => ['field' => 'color', 'size' => 500]],
            'size_bucket' => ['terms' => ['field' => 'size']],
            'price_bucket' => ['extended_stats' => ['field' => 'price_1_0']],
        ]];
        $result = (new Query())->apply(
            $native,
            ['color' => 71, 'size' => 72],
            ['color' => [3, 5], 'size' => [12], 'material' => [10, 11]],
            ['material' => [10, 11]]
        );
        self::assertSame($native['query'], $result['query']['bool']['must'][0]);
        $conditions = $result['query']['bool']['filter'];
        self::assertSame(['term' => ['material' => 10]], $conditions[0]);
        self::assertSame(['term' => ['material' => 11]], $conditions[1]);
        $nested = $conditions[2]['bool']['should'][1]['nested'];
        self::assertSame(Mapping::VARIANTS, $nested['path']);
        self::assertCount(2, $nested['query']['bool']['filter']);
        self::assertSame($native['aggregations']['price_bucket'], $result['aggregations']['price_bucket']);
        $matching = $result['aggregations']['color_bucket']['aggs']['kk_children']['aggs']['matching'];
        self::assertSame($nested['query'], $matching['filter']);
        self::assertSame(500, $matching['aggs']['options']['terms']['size']);
        self::assertSame($native, (new Query())->apply($native, [], [], []));
    }

    public function testInvalidationIsScopedToWebsiteOrStore(): void
    {
        $base = ListingIdentity::tags(1, 1);
        $luma = ListingIdentity::tags(2, 2);
        $sibling = ListingIdentity::tags(2, 3);
        $global = (new ListingIdentity())->getIdentities();
        $website = (new ListingIdentity(2))->getIdentities();
        $view = (new ListingIdentity(2, 2))->getIdentities();
        self::assertSame($global, array_intersect($base, $luma));
        self::assertEmpty(array_intersect($website, $base));
        self::assertSame($website, array_intersect($website, $sibling));
        self::assertSame($view, array_intersect($view, $luma));
        self::assertEmpty(array_intersect($view, $sibling));
    }
}
