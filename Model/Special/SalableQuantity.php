<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\Special;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\InventoryConfigurationApi\Api\GetStockItemConfigurationInterface;
use Magento\InventorySalesApi\Api\Data\SalesChannelInterface;
use Magento\InventorySalesApi\Api\GetProductSalableQtyInterface;
use Magento\InventorySalesApi\Api\StockResolverInterface;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\StoreManagerInterface;

final class SalableQuantity
{
    public const PATH = 'kramkit_navigation/special/salable_quantity';
    public const FIELD = 'kramkit_exhausted';

    public function __construct(
        private readonly ScopeConfigInterface $config,
        private readonly StoreManagerInterface $stores,
        private readonly StockResolverInterface $stocks,
        private readonly GetStockItemConfigurationInterface $configuration,
        private readonly GetProductSalableQtyInterface $quantity
    ) {
    }

    public function stock(int $storeId): ?int
    {
        if (!$this->config->isSetFlag(self::PATH, ScopeInterface::SCOPE_STORE, $storeId)) {
            return null;
        }
        $website = $this->stores->getStore($storeId)->getWebsite();
        return (int) $this->stocks->execute(SalesChannelInterface::TYPE_WEBSITE, $website->getCode())->getStockId();
    }

    public function exhausted(?int $stock, string $type, string $sku): bool
    {
        // Parent availability belongs to Magento. Only managed simple products have this stricter rule.
        return $stock !== null && $type === 'simple'
            && $this->configuration->execute($sku, $stock)->isManageStock()
            && $this->quantity->execute($sku, $stock) <= 0;
    }
}
