<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Observer;

use KramKit\LayerNavigation\Model\Config;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;

final class ListingFormat implements ObserverInterface
{
    public const ALIAS = 'kk_listing_format';

    public function __construct(private readonly Config $config, private readonly Http $request)
    {
    }

    public function execute(Observer $observer): void
    {
        $format = $this->request->getQuery('kk_format');
        if (
            $this->request->getMethod() !== 'GET'
            || !in_array($format, ['json', 'listing'], true)
            || !$this->config->isEnabled()
        ) {
            return;
        }
        // A representation selector must not appear in a normal anchor or the customer's history.
        $this->request->setAlias(self::ALIAS, $format);
        $this->request->getQuery()->offsetUnset('kk_format');
        $this->request->setParam('kk_format', null);
    }
}
