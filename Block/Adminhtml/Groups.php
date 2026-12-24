<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Block\Adminhtml;

use KramKit\LayerNavigation\Model\Group\Catalog;
use Magento\Backend\Block\Template\Context;
use Magento\Config\Block\System\Config\Form\Field;
use Magento\Framework\Data\Form\Element\AbstractElement;
use Magento\Framework\View\Helper\SecureHtmlRenderer;
use Magento\Store\Model\StoreManagerInterface;

class Groups extends Field
{
    public function __construct(
        Context $context,
        private readonly Catalog $catalog,
        private readonly StoreManagerInterface $stores,
        SecureHtmlRenderer $renderer,
        array $data = []
    ) {
        parent::__construct($context, $data, $renderer);
    }

    // phpcs:ignore PSR2.Methods.MethodDeclaration.Underscore -- Magento form renderer.
    protected function _getElementHtml(AbstractElement $element)
    {
        $stores = [];
        foreach ($this->stores->getStores() as $store) {
            $stores[$store->getCode()] = $store->getName() . ' (' . $store->getCode() . ')';
        }
        $init = ['KramKit_LayerNavigation/js/groups' => [
            'field' => $element->getHtmlId(),
            'attributes' => $this->catalog->attributes(),
            'stores' => $stores,
        ]];
        return '<div data-mage-init="' . $this->escapeHtmlAttr(json_encode($init, JSON_THROW_ON_ERROR)) . '"></div>'
            . '<div hidden>' . parent::_getElementHtml($element) . '</div>';
    }
}
