<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Controller\Adminhtml\Report;

use KramKit\LayerNavigation\Model\Analytics\Proposal;
use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\Exception\LocalizedException;

class Apply extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'KramKit_LayerNavigation::analytics_apply';

    public function __construct(Context $context, private readonly Proposal $proposal)
    {
        parent::__construct($context);
    }

    // phpcs:ignore PSR2.Methods.MethodDeclaration.Underscore -- Magento defines this authorization hook.
    protected function _isAllowed(): bool
    {
        return parent::_isAllowed() && $this->_authorization->isAllowed(Index::ADMIN_RESOURCE);
    }

    public function execute(): ResultInterface
    {
        try {
            $report = $this->proposal->apply($this->getRequest()->getParam('token'));
            $this->messageManager->addSuccessMessage(__('The previewed filter order was saved.'));
            return $this->resultRedirectFactory->create()->setPath('*/*/index', $report);
        } catch (LocalizedException $exception) {
            $this->messageManager->addErrorMessage($exception->getMessage());
        }
        return $this->resultRedirectFactory->create()->setPath('*/*/index');
    }
}
