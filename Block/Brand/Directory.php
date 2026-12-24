<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Block\Brand;

use KramKit\LayerNavigation\Model\Brand\Catalog;
use KramKit\LayerNavigation\Model\Brand\Display;
use KramKit\LayerNavigation\Model\Brand\Settings;
use KramKit\LayerNavigation\Model\Cache\ListingIdentity;
use Magento\Catalog\Model\Product;
use Magento\Eav\Model\Entity\Attribute;
use Magento\Framework\DataObject\IdentityInterface;
use Magento\Framework\View\Element\Template;
use Magento\Widget\Block\BlockInterface;

class Directory extends Template implements BlockInterface, IdentityInterface
{
    public const POPUP_PARAM = 'kk_brand_popup';

    private ?array $brands = null;

    public function __construct(
        Template\Context $context,
        private readonly Catalog $catalog,
        private readonly Settings $settings,
        array $data = []
    ) {
        parent::__construct($context, $data);
        $this->setTemplate('KramKit_LayerNavigation::brand/directory.phtml');
    }

    public function enabled(): bool
    {
        return $this->catalog->attribute() !== null;
    }

    public function brands(): array
    {
        return $this->brands ??= $this->catalog->items(
            popup: $this->popup(),
            placement: $this->slider() ? 'slider' : 'directory',
            sort: $this->display()['sort']
        );
    }

    public function popup(): bool
    {
        return $this->settings->popupEnabled() && $this->getRequest()->getFullActionName() === 'brands_brand_index'
            && $this->getRequest()->getParam(self::POPUP_PARAM) === '1'
            && $this->getNameInLayout() === 'kramkit.brand.directory';
    }

    public function display(): array
    {
        return Display::options($this->getData(), $this->slider());
    }

    public function slider(): bool
    {
        return $this->getData('mode') === 'slider';
    }

    public function tooltip(array $brand): array
    {
        return $this->settings->tooltip('directory', $brand);
    }

    public function getIdentities(): array
    {
        $store = $this->_storeManager->getStore();
        return array_merge(ListingIdentity::tags((int) $store->getWebsiteId(), (int) $store->getId()), [
            Product::CACHE_TAG,
            Attribute::CACHE_TAG,
        ]);
    }
}
