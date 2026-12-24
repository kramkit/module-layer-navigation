<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Block\Scroll;

use KramKit\LayerNavigation\Model\Scroll\Settings;
use Magento\Catalog\Block\Product\ProductList\Toolbar;
use Magento\Catalog\Model\Layer\Resolver;
use Magento\Framework\View\Element\Template;
use Magento\Theme\Block\Html\Pager;

class Controls extends Template
{
    public function __construct(
        Template\Context $context,
        private readonly Settings $settings,
        private readonly Resolver $layer,
        private readonly Pager $pager,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    public function configuration(): array
    {
        $settings = $this->settings->configuration();
        if ($settings['desktop'] === 'off' && $settings['mobile'] === 'off') {
            return [];
        }
        $toolbar = $this->getLayout()->getBlock('product_list_toolbar');
        if (!$toolbar instanceof Toolbar || (int) $toolbar->getLimit() < 1) {
            return [];
        }
        $count = (int) $this->layer->get()->getProductCollection()->getSize();
        $last = (int) ceil($count / (int) $toolbar->getLimit());
        if ($last < 1) {
            return [];
        }
        $loader = $settings['loader_path'];
        $media = $this->_storeManager->getStore()->getBaseUrl(\Magento\Framework\UrlInterface::URL_TYPE_MEDIA);
        return $settings + [
            'loader' => $loader !== '' ? $media . $loader : '',
            'pageSize' => (int) $toolbar->getLimit(),
            'total' => $count,
            'current' => min($last, max(1, (int) $toolbar->getCurrentPage())),
            'last' => $last,
            'key' => $this->pager->getPageVarName(),
        ];
    }
}
