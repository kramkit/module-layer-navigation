<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Block\Brand;

use KramKit\LayerNavigation\Model\Brand\Catalog;
use KramKit\LayerNavigation\Model\Brand\Settings;
use KramKit\LayerNavigation\Model\Cache\ListingIdentity;
use Magento\Framework\DataObject\IdentityInterface;
use Magento\Framework\View\Element\Template;

class Popup extends Template implements IdentityInterface
{
    public function __construct(
        Template\Context $context,
        private readonly Catalog $catalog,
        private readonly Settings $settings,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    public function enabled(): bool
    {
        return $this->settings->popupEnabled() && $this->catalog->attribute() !== null;
    }

    public function directoryUrl(): string
    {
        return $this->catalog->directoryUrl();
    }

    public function showLogos(): bool
    {
        return $this->settings->flag('popup_logos');
    }

    public function showCounts(): bool
    {
        return $this->settings->flag('popup_counts');
    }

    public function showAlphabet(): bool
    {
        return $this->settings->flag('popup_alphabet');
    }

    public function showEmptyLetters(): bool
    {
        return $this->settings->flag('popup_empty_letters');
    }

    public function dimensions(): array
    {
        return $this->settings->logoDimensions('popup');
    }

    public function getIdentities(): array
    {
        $store = $this->_storeManager->getStore();
        return ListingIdentity::tags((int) $store->getWebsiteId(), (int) $store->getId());
    }
}
