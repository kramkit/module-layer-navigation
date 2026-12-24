<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\Cache;

use Magento\Framework\Event\ManagerInterface;
use RuntimeException;

final class ListingPurge
{
    /** @var array{pattern: string, failed: bool}|null */
    private ?array $dispatch = null;

    public function __construct(private readonly ManagerInterface $events)
    {
    }

    public function forStore(int $storeId): void
    {
        $identity = new ListingIdentity(store: $storeId, listingsOnly: true);
        [$tag] = $identity->getIdentities();
        $previous = $this->dispatch;
        // Match the exact tag pattern emitted by Magento's Varnish invalidation observer.
        $this->dispatch = ['pattern' => sprintf('((^|,)%s(,|$))', $tag), 'failed' => false];
        try {
            $this->events->dispatch('clean_cache_by_tags', ['object' => $identity]);
            if ($this->dispatch['failed']) {
                throw new RuntimeException('Unable to purge the store listing cache.');
            }
        } finally {
            $this->dispatch = $previous;
        }
    }

    public function afterSendPurgeRequest(object $subject, mixed $result, array|string $tags): mixed
    {
        if (
            $result === false && $this->dispatch !== null
            && in_array($this->dispatch['pattern'], (array) $tags, true)
        ) {
            $this->dispatch['failed'] = true;
        }
        return $result;
    }
}
