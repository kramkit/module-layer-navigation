<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Block\Analytics;

use KramKit\LayerNavigation\Model\Analytics\ListingProof;
use KramKit\LayerNavigation\Model\Analytics\Settings;
use KramKit\LayerNavigation\Model\Cache\ListingIdentity;
use KramKit\LayerNavigation\Observer\ListingFormat;
use Magento\Framework\DataObject\IdentityInterface;
use Magento\Framework\View\Element\Template;

class Marker extends Template implements IdentityInterface
{
    public function __construct(
        Template\Context $context,
        private readonly Settings $settings,
        private readonly \Magento\Catalog\Model\Layer\Resolver $layers,
        private readonly \KramKit\LayerNavigation\Model\Content\ListingState $state,
        private readonly ListingProof $proof,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    public function enabled(): bool
    {
        return $this->settings->enabled((int) $this->_storeManager->getStore()->getId());
    }

    public function sessions(): bool
    {
        return $this->settings->sessions((int) $this->_storeManager->getStore()->getId());
    }

    public function categoryId(): int
    {
        return $this->getRequest()->getFullActionName() === 'catalog_category_view'
            ? (int) $this->layers->get()->getCurrentCategory()->getId() : 0;
    }

    public function applied(): string
    {
        $values = $this->state->applied($this->layers->get());
        return json_encode($values, JSON_THROW_ON_ERROR);
    }

    public function orderProof(): string
    {
        $store = (int) $this->_storeManager->getStore()->getId();
        $request = $this->getRequest();
        if (
            !$this->settings->adaptive($store) || $request->getAlias(ListingFormat::ALIAS) !== 'listing'
            || !$request->isXmlHttpRequest() || $this->emptyResult()
        ) {
            return '';
        }
        return $this->proof->issue($store, $this->categoryId(), $this->state->applied($this->layers->get()));
    }

    public function emptyResult(): bool
    {
        return (int) $this->layers->get()->getProductCollection()->getSize() === 0;
    }

    public function endpoint(): string
    {
        return $this->getUrl('kramkit_analytics/collect/index', ['_secure' => $this->getRequest()->isSecure()]);
    }

    public function storeCode(): string
    {
        return (string) $this->_storeManager->getStore()->getCode();
    }

    public function getIdentities(): array
    {
        $store = $this->_storeManager->getStore();
        return ListingIdentity::tags((int) $store->getWebsiteId(), (int) $store->getId());
    }
}
