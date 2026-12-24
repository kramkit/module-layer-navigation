<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Observer;

use KramKit\LayerNavigation\Model\Cache\ListingIdentity;
use Magento\Framework\Event\ManagerInterface;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Store\Model\StoreManagerInterface;

final class InvalidateListings implements ObserverInterface
{
    public function __construct(
        private readonly ManagerInterface $events,
        private readonly StoreManagerInterface $stores
    ) {
    }

    public function execute(Observer $observer): void
    {
        $store = $observer->getEvent()->getStore();
        $website = $observer->getEvent()->getWebsite();
        $identity = new ListingIdentity(
            $website ? (int) $this->stores->getWebsite($website)->getId() : 0,
            $store ? (int) $this->stores->getStore($store)->getId() : 0
        );
        $this->events->dispatch('clean_cache_by_tags', ['object' => $identity]);
    }
}
