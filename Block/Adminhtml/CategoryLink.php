<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Block\Adminhtml;

use Magento\Config\Block\System\Config\Form\Field;
use Magento\Framework\Data\Form\Element\AbstractElement;

class CategoryLink extends Field
{
    // phpcs:ignore PSR2.Methods.MethodDeclaration.Underscore -- Magento form renderer.
    protected function _getElementHtml(AbstractElement $element)
    {
        $html = parent::_getElementHtml($element);
        if (!$this->getAuthorization()->isAllowed('Magento_Catalog::categories')) {
            return $html;
        }
        return $html . '<p><a href="' . $this->escapeUrl($this->getUrl('catalog/category/index'))
            . '" target="_blank" rel="noopener">' . $this->escapeHtml(__('Manage Categories')) . '</a></p>';
    }
}
