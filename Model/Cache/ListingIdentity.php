<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\Cache;

use Magento\Framework\DataObject\IdentityInterface;

final class ListingIdentity implements IdentityInterface
{
    public const TAG = 'kk_navigation';

    public function __construct(
        private readonly int $website = 0,
        private readonly int $store = 0,
        private readonly bool $listingsOnly = false
    ) {
    }

    public function getIdentities(): array
    {
        if ($this->listingsOnly) {
            return [self::TAG . '_list' . ($this->store ? '_s_' . $this->store : '')];
        }
        if ($this->store > 0) {
            return [self::TAG . '_s_' . $this->store];
        }
        if ($this->website > 0) {
            return [self::TAG . '_w_' . $this->website];
        }
        return [self::TAG];
    }

    public static function tags(int $website, int $store): array
    {
        return [self::TAG, self::TAG . '_w_' . $website, self::TAG . '_s_' . $store];
    }
}
