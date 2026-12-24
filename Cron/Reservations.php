<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Cron;

use KramKit\LayerNavigation\Model\Config;
use KramKit\LayerNavigation\Model\Special\SalableQuantity;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\FlagManager;
use Magento\Framework\Indexer\IndexerRegistry;
use Magento\Store\Model\StoreManagerInterface;

final class Reservations
{
    private const FLAG = 'kk_navigation_reservation_cursor';

    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly StoreManagerInterface $stores,
        private readonly Config $config,
        private readonly SalableQuantity $quantity,
        private readonly FlagManager $flags,
        private readonly IndexerRegistry $indexers
    ) {
    }

    public function execute(): void
    {
        $stocks = [];
        foreach ($this->stores->getStores() as $store) {
            $id = (int) $store->getId();
            if (!$store->isActive() || !$this->config->isEnabled($id)) {
                continue;
            }
            $stock = $this->quantity->stock($id);
            if ($stock !== null) {
                $stocks[] = $stock;
            }
        }
        if (!$stocks) {
            return;
        }
        $db = $this->resource->getConnection();
        $cursor = (int) $this->flags->getFlagData(self::FLAG);
        $rows = $db->fetchPairs($db->select()
            ->from(['r' => $this->resource->getTableName('inventory_reservation')], ['reservation_id'])
            ->joinLeft(['p' => $this->resource->getTableName('catalog_product_entity')], 'p.sku = r.sku', ['entity_id'])
            ->where('r.reservation_id > ?', $cursor)
            ->where('r.stock_id IN (?)', array_unique($stocks))
            ->order('r.reservation_id ASC')->limit(1000));
        if (!$rows) {
            return;
        }
        $ids = array_values(array_unique(array_filter(array_map('intval', $rows))));
        if ($ids) {
            $this->indexers->get('catalogsearch_fulltext')->reindexList($ids);
        }
        $this->flags->saveFlag(self::FLAG, (int) array_key_last($rows));
    }
}
