<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Cron;

use KramKit\LayerNavigation\Model\Analytics\AdaptiveOrder;
use KramKit\LayerNavigation\Model\Analytics\Settings;
use KramKit\LayerNavigation\Model\Analytics\Usage;
use Magento\Store\Model\StoreManagerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

class AnalyticsRetention
{
    public function __construct(
        private readonly Usage $usage,
        private readonly Settings $settings,
        private readonly StoreManagerInterface $stores,
        private readonly AdaptiveOrder $adaptiveOrder,
        private readonly LoggerInterface $logger
    ) {
    }

    public function execute(): void
    {
        $this->usage->purgeReceipts();
        foreach ($this->stores->getStores() as $store) {
            $id = (int) $store->getId();
            $this->usage->purgeTotals($id, $this->settings->retention($id));
            try {
                $this->adaptiveOrder->refresh($id);
            } catch (Throwable $exception) {
                $this->logger->error('Unable to refresh adaptive filter order.', [
                    'store_id' => $id, 'exception' => $exception,
                ]);
            }
        }
    }
}
