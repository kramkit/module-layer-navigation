<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Controller\Brand;

use KramKit\LayerNavigation\Block\Brand\Directory;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\App\ViewInterface;
use Magento\Framework\View\Result\Page;

class Index implements HttpGetActionInterface
{
    public function __construct(
        private readonly ViewInterface $view,
        private readonly RequestInterface $request
    ) {
    }

    public function execute(): Page
    {
        // Use the page shared with Magento's view. A second page builder can reset
        // header children when a block first resolves the view during layout generation.
        $page = $this->view->getPage();
        $page->addDefaultHandle();
        $page->getConfig()->getTitle()->set(__('Brands'));
        if ($this->request->getParam(Directory::POPUP_PARAM) === '1') {
            $page->getConfig()->setRobots('NOINDEX,FOLLOW');
        }
        return $page;
    }
}
