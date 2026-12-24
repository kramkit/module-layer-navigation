<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Controller\Adminhtml\Report;

use KramKit\LayerNavigation\Model\Analytics\Proposal;
use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\View\Result\PageFactory;

class Preview extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'KramKit_LayerNavigation::analytics_apply';

    public function __construct(
        Context $context,
        private readonly PageFactory $pages,
        private readonly Proposal $proposal
    ) {
        parent::__construct($context);
    }

    // phpcs:ignore PSR2.Methods.MethodDeclaration.Underscore -- Magento defines this authorization hook.
    protected function _isAllowed(): bool
    {
        return parent::_isAllowed() && $this->_authorization->isAllowed(Index::ADMIN_RESOURCE);
    }

    public function execute(): ResultInterface
    {
        $store = $this->getRequest()->getParam('store_id');
        $from = $this->getRequest()->getParam('from');
        $to = $this->getRequest()->getParam('to');
        $category = filter_var($this->getRequest()->getParam('category_id', '0'), FILTER_VALIDATE_INT);
        try {
            if (
                !is_scalar($store) || !ctype_digit((string) $store) || !is_string($from) || !is_string($to)
                || $category === false
            ) {
                throw new LocalizedException(__('Choose a storefront and a valid report date range.'));
            }
            $preview = $this->proposal->create(
                (int) $store,
                $from,
                $to,
                $this->getRequest()->getParam('options'),
                $category,
                $this->getRequest()->getParam('blocks', [])
            );
            $page = $this->pages->create();
            $page->setActiveMenu(Index::ADMIN_RESOURCE);
            $page->getConfig()->getTitle()->prepend(__('Preview Filter Order'));
            $page->getLayout()->getBlock('kramkit.analytics.preview')->setData('proposal', $preview);
            return $page;
        } catch (LocalizedException $exception) {
            $this->messageManager->addErrorMessage($exception->getMessage());
            return $this->resultRedirectFactory->create()->setPath('*/*/index', [
                'store_id' => is_scalar($store) ? (string) $store : '',
                'from' => is_string($from) ? $from : '',
                'to' => is_string($to) ? $to : '',
                'category_id' => $category === false ? 0 : $category,
            ]);
        }
    }
}
