<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Controller\Adminhtml\Brand;

use KramKit\LayerNavigation\Model\Brand\Editor;
use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\Exception\LocalizedException;

class MassSlider extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = Index::ADMIN_RESOURCE;

    public function __construct(Context $context, private readonly Editor $editor)
    {
        parent::__construct($context);
    }

    public function execute(): ResultInterface
    {
        $request = $this->getRequest();
        $store = (int) $request->getParam('store');
        $options = $request->getParam('options', []);
        $slider = $request->getParam('slider');
        try {
            if (!is_array($options) || !in_array($slider, ['0', '1'], true)) {
                throw new LocalizedException(__('Choose an action for the selected brands.'));
            }
            $this->editor->setSlider($store, $options, $slider === '1');
            $this->messageManager->addSuccessMessage(
                __('Logo carousel membership was updated for the selected brands.')
            );
        } catch (LocalizedException $exception) {
            $this->messageManager->addErrorMessage($exception->getMessage());
        }
        return $this->resultRedirectFactory->create()->setPath('*/*/index', [
            'store' => $store, 'page' => (int) $request->getParam('page'), 'q' => (string) $request->getParam('q'),
        ]);
    }
}
