<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Observer;

use KramKit\LayerNavigation\Model\Config;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Framework\View\DesignInterface;

final class AddAssets implements ObserverInterface
{
    public function __construct(
        private readonly Config $config,
        private readonly DesignInterface $design
    ) {
    }

    public function execute(Observer $observer): void
    {
        $event = $observer->getEvent();
        if ($event->getFullActionName() === 'catalog_product_view') {
            $event->getLayout()->getUpdate()->addHandle('kramkit_navigation_identity');
            return;
        }
        if (
            in_array($event->getFullActionName(), ['catalog_category_view', 'catalogsearch_result_index'], true)
        ) {
            $update = $event->getLayout()->getUpdate();
            // Keep tags on the native listing as well so enabling the extension invalidates it.
            $update->addHandle('kramkit_navigation_identity');
            if ($this->config->isEnabled()) {
                $update->addHandle('kramkit_navigation_assets');
                if ($event->getFullActionName() === 'catalog_category_view'
                    && $this->design->getDesignTheme()->getFullPath() === 'frontend/Magento/luma'
                ) {
                    $update->addHandle('kramkit_navigation_luma_category');
                }
            }
        }
    }
}
