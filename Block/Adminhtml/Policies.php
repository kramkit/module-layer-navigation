<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Block\Adminhtml;

use Magento\Config\Block\System\Config\Form\Field;
use Magento\Framework\Data\Form\Element\AbstractElement;

class Policies extends Field
{
    // phpcs:ignore PSR2.Methods.MethodDeclaration.Underscore -- Magento form renderer.
    protected function _getElementHtml(AbstractElement $element)
    {
        $id = $element->getHtmlId();
        $request = $this->getRequest();
        $init = ['KramKit_LayerNavigation/js/policies' => [
            'field' => $id,
            'mode' => str_ends_with($id, '_seo') ? 'seo' : (str_ends_with($id, '_composition') ? 'composition' : 'url'),
            'catalog' => $this->getUrl('kramkit_content/content/catalog', ['_query' => [
                'scope_store' => (string) $request->getParam('store', ''),
                'scope_website' => (string) $request->getParam('website', ''),
                'policies' => '1',
            ]]),
        ]];
        return '<div data-mage-init="' . $this->escapeHtmlAttr(json_encode($init, JSON_THROW_ON_ERROR)) . '"></div>'
            . '<div hidden>' . parent::_getElementHtml($element) . '</div>';
    }
}
