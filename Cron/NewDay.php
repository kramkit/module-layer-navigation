<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Cron;

use KramKit\LayerNavigation\Model\Cache\ListingIdentity;
use KramKit\LayerNavigation\Model\Config;
use Magento\Framework\Event\ManagerInterface;
use Magento\Framework\FlagManager;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use Magento\Store\Model\StoreManagerInterface;

final class NewDay
{
    public function __construct(
        private readonly StoreManagerInterface $stores,
        private readonly Config $config,
        private readonly FlagManager $flags,
        private readonly TimezoneInterface $date,
        private readonly ManagerInterface $events
    ) {
    }

    public function execute(): void
    {
        foreach ($this->stores->getStores() as $store) {
            $id = (int) $store->getId();
            if (
                !$store->isActive()
                || !$this->config->isEnabled($id)
                || !$this->config->specialEnabled('kk_new', $id)
            ) {
                continue;
            }
            $key = 'kk_navigation_day_' . $id;
            $today = $this->date->scopeDate($id)->format('Y-m-d');
            if ($this->flags->getFlagData($key) !== $today) {
                $identity = new ListingIdentity(store: $id, listingsOnly: true);
                $this->events->dispatch('clean_cache_by_tags', ['object' => $identity]);
                $this->flags->saveFlag($key, $today);
            }
        }
    }
}
