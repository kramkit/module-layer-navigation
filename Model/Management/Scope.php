<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\Management;

final class Scope
{
    /** @param array<int, int> $roots Store ID to catalog root ID. */
    public function __construct(
        public readonly string $type,
        public readonly string $code,
        public readonly int $id,
        public readonly int $websiteId,
        public readonly array $roots
    ) {
    }
}
