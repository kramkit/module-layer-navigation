<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Block\Adminhtml;

use Magento\Config\Block\System\Config\Form\Field;
use Magento\Framework\Data\Form\Element\AbstractElement;

class Records extends Field
{
    // phpcs:ignore PSR2.Methods.MethodDeclaration.Underscore -- Magento form renderer.
    protected function _getElementHtml(AbstractElement $element)
    {
        $landing = str_ends_with($element->getHtmlId(), '_landings');
        $request = $this->getRequest();
        $init = ['KramKit_LayerNavigation/js/records' => [
            'field' => $element->getHtmlId(),
            'landing' => $landing,
            'catalog' => $this->getUrl('kramkit_content/content/catalog', ['_query' => [
                'scope_store' => (string) $request->getParam('store', ''),
                'scope_website' => (string) $request->getParam('website', ''),
                'landing' => $landing ? '1' : '0',
            ]]),
            'upload' => $this->getUrl('kramkit_content/content/upload'),
        ]];
        return '<div data-mage-init="' . $this->escapeHtmlAttr(json_encode($init, JSON_THROW_ON_ERROR)) . '"></div>'
            . '<div hidden>' . parent::_getElementHtml($element) . '</div>';
    }
}
