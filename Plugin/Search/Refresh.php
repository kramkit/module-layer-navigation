<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Plugin\Search;

use KramKit\LayerNavigation\Model\Cache\ListingIdentity;
use Magento\CatalogSearch\Model\Indexer\Fulltext;
use Magento\Framework\Event\ManagerInterface;

final class Refresh
{
    public function __construct(private readonly ManagerInterface $events)
    {
    }

    public function afterExecute(Fulltext $subject, mixed $result, array $entityIds): mixed
    {
        if ($entityIds) {
            // Results can gain a product missing from the previous response's cache tags.
            $this->purge();
        }
        return $result;
    }

    public function afterExecuteFull(Fulltext $subject, mixed $result): mixed
    {
        $this->purge();
        return $result;
    }

    private function purge(): void
    {
        $this->events->dispatch('clean_cache_by_tags', ['object' => new ListingIdentity(listingsOnly: true)]);
    }
}
