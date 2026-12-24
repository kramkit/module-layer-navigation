<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Controller\Adminhtml\Brand;

use KramKit\LayerNavigation\Model\Brand\Editor;
use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\Request\DataPersistorInterface;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\Exception\LocalizedException;

class Save extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = Index::ADMIN_RESOURCE;

    public function __construct(
        Context $context,
        private readonly Editor $editor,
        private readonly DataPersistorInterface $persistor
    ) {
        parent::__construct($context);
    }

    public function execute(): ResultInterface
    {
        $request = $this->getRequest();
        $store = (int) $request->getParam('store');
        $id = (int) $request->getParam('option');
        $fields = $request->getParam('brand', []);
        $target = $this->resultRedirectFactory->create();
        try {
            if (!is_array($fields)) {
                throw new LocalizedException(__('Invalid brand details.'));
            }
            $this->editor->save($store, $id, $fields);
            $this->persistor->clear('kramkit_brand_edit');
            $this->messageManager->addSuccessMessage(__('The brand profile was saved.'));
        } catch (LocalizedException $exception) {
            $this->persistor->set('kramkit_brand_edit', ['store' => $store, 'option' => $id, 'fields' => $fields]);
            $this->messageManager->addErrorMessage($exception->getMessage());
            return $target->setPath('*/*/index', ['store' => $store, 'option' => $id]);
        }
        return $target->setPath('*/*/index', ['store' => $store]);
    }
}
