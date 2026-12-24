<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Plugin\Brand;

use KramKit\LayerNavigation\Model\Brand\Catalog;
use KramKit\LayerNavigation\Model\Brand\Context;
use KramKit\LayerNavigation\Model\Brand\Settings;
use Magento\Catalog\Controller\Category\View;
use Magento\Framework\Controller\Result\ForwardFactory;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\View\Result\Page;

final class VerifyLanding
{
    public function __construct(
        private readonly Catalog $catalog,
        private readonly Context $brandContext,
        private readonly ForwardFactory $forwards,
        private readonly Settings $settings
    ) {
    }

    public function afterExecute(View $subject, ResultInterface $result): ResultInterface
    {
        $selected = $this->brandContext->brand();
        if (!$selected || !$result instanceof Page) {
            return $result;
        }
        $brand = $this->catalog->brand($selected['id']);
        if (!$brand) {
            $this->brandContext->_resetState();
            return $this->forwards->create()->setModule('cms')->setController('noroute')->forward('index');
        }
        $this->brandContext->set($brand, $this->brandContext->attribute());
        $result->getConfig()->addBodyClass('kramkit-brand-page');
        if ($brand['count'] === 0 && (!$this->settings->flag('sitemap') || $this->settings->excludeEmptySitemap())) {
            $result->getConfig()->setRobots('NOINDEX,FOLLOW');
        }
        return $result;
    }
}
