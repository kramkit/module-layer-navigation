<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Test\Unit;

use InvalidArgumentException;
use KramKit\LayerNavigation\Model\FriendlyUrl\LegacyPaths;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class LegacyPathsTest extends TestCase
{
    public function testRelativePaths(): void
    {
        $rules = LegacyPaths::decode(
            "shoes/black.html => shoes.html/f/color~black.html\r\n\ncafé/blue => hats/f/blue"
        );
        self::assertSame('shoes.html/f/color~black.html', $rules['shoes/black.html']);
        self::assertSame('hats/f/blue', $rules['café/blue']);
    }

    public static function badMaps(): iterable
    {
        foreach (
            ['a => a', "a => b\nb => a", 'a => //outside.example', 'a => https://example.org',
            'a => b%2fetc', 'a => x?foo=bar', 'a => b/../c', "a => x\na => y"] as $bad
        ) {
            yield [$bad];
        }
    }

    #[DataProvider('badMaps')]
    public function testRejectsAmbiguousOrExternalTargets(string $bad): void
    {
        $this->expectException(InvalidArgumentException::class);
        LegacyPaths::decode($bad);
    }
}
