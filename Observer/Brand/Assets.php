<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Observer\Brand;

use KramKit\LayerNavigation\Model\Brand\Settings;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;

final class Assets implements ObserverInterface
{
    public function __construct(private readonly Settings $settings)
    {
    }

    public function execute(Observer $observer): void
    {
        if ($this->settings->enabled()) {
            $observer->getEvent()->getLayout()->getUpdate()->addHandle('kramkit_brand_assets');
        }
    }
}
