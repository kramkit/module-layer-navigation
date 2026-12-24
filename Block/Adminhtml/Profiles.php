<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Block\Adminhtml;

use KramKit\LayerNavigation\Controller\Adminhtml\Profile\Eligibility;
use KramKit\LayerNavigation\Model\Profile\AdminAttributes;
use KramKit\LayerNavigation\Model\Special\Definitions;
use Magento\Backend\Block\Template\Context;
use Magento\Config\Block\System\Config\Form\Field;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Data\Form\Element\AbstractElement;
use Magento\Framework\View\Helper\SecureHtmlRenderer;

class Profiles extends Field
{
    public function __construct(
        Context $context,
        private readonly AdminAttributes $attributes,
        private readonly ScopeConfigInterface $scope,
        SecureHtmlRenderer $renderer,
        array $data = []
    ) {
        parent::__construct($context, $data, $renderer);
    }

    // phpcs:ignore PSR2.Methods.MethodDeclaration.Underscore -- Magento form renderer.
    protected function _getElementHtml(AbstractElement $element)
    {
        $scope = (string) $element->getScope();
        $scopeId = $element->getScopeId();
        $init = ['KramKit_LayerNavigation/js/profiles' => [
            'field' => $element->getHtmlId(),
            'placement' => $this->scope->getValue('kramkit_navigation/presentation/placement', $scope, $scopeId),
            'eligibilityUrl' => $this->getUrl('kramkit_profiles/profile/eligibility'),
            'editEligibility' => $this->getAuthorization()->isAllowed(Eligibility::ATTRIBUTE_RESOURCE),
            'attributes' => $this->attributes->candidates(),
            'special' => array_map(fn (string $code): array => [
                'value' => $code,
                'label' => Definitions::title($code),
                'enabled' => $this->scope->isSetFlag('kramkit_navigation/special/' . $code, $scope, $scopeId),
            ], Definitions::KEYS),
        ]];
        $init['KramKit_LayerNavigation/js/workspace'] = [];
        return '<div data-mage-init="' . $this->escapeHtmlAttr(json_encode($init, JSON_THROW_ON_ERROR)) . '"></div>'
            . parent::_getElementHtml($element);
    }
}
