<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Block\Adminhtml;

use Magento\Backend\Block\Template\Context;
use Magento\Catalog\Model\ResourceModel\Product\Attribute\CollectionFactory;
use Magento\Config\Block\System\Config\Form\Field;
use Magento\Framework\Data\Form\Element\AbstractElement;
use Magento\Framework\View\Helper\SecureHtmlRenderer;

class DecimalRanges extends Field
{
    public function __construct(
        Context $context,
        private readonly CollectionFactory $attributes,
        SecureHtmlRenderer $renderer,
        array $data = []
    ) {
        parent::__construct($context, $data, $renderer);
    }

    // phpcs:ignore PSR2.Methods.MethodDeclaration.Underscore -- Magento form renderer.
    protected function _getElementHtml(AbstractElement $element)
    {
        $attributes = [];
        $collection = $this->attributes->create()
            ->addFieldToFilter('backend_type', 'decimal')
            ->addFieldToFilter('attribute_code', ['neq' => 'price'])
            ->setOrder('attribute_code', 'ASC');
        foreach ($collection as $attribute) {
            if ($attribute->getIsFilterable() || $attribute->getIsFilterableInSearch()) {
                $code = $attribute->getAttributeCode();
                $attributes[$code] = $attribute->getFrontendLabel() . ' (' . $code . ')';
            }
        }
        $init = ['KramKit_LayerNavigation/js/decimal-ranges' => [
            'field' => $element->getHtmlId(),
            'attributes' => $attributes,
        ]];
        return '<div data-mage-init="' . $this->escapeHtmlAttr(json_encode($init, JSON_THROW_ON_ERROR)) . '"></div>'
            . '<div hidden>' . parent::_getElementHtml($element) . '</div>';
    }
}
