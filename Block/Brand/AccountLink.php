<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Block\Brand;

use KramKit\LayerNavigation\Model\Brand\Catalog;
use KramKit\LayerNavigation\Model\Brand\Settings;
use Magento\Customer\Block\Account\SortLink;
use Magento\Framework\App\DefaultPathInterface;
use Magento\Framework\View\Element\Template;

class AccountLink extends SortLink
{
    public function __construct(
        Template\Context $context,
        DefaultPathInterface $defaultPath,
        private readonly Catalog $catalog,
        private readonly Settings $settings,
        array $data = []
    ) {
        parent::__construct($context, $defaultPath, $data);
    }

    public function getHref()
    {
        return $this->catalog->directoryUrl();
    }

    // phpcs:ignore PSR2.Methods.MethodDeclaration.Underscore -- Magento defines the block rendering method.
    protected function _toHtml()
    {
        if (!$this->settings->flag('show_account') || !$this->catalog->attribute()) {
            return '';
        }
        $this->setLabel($this->settings->linkLabel());
        return parent::_toHtml();
    }
}
