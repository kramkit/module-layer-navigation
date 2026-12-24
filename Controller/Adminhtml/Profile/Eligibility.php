<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Controller\Adminhtml\Profile;

use KramKit\LayerNavigation\Model\Profile\AdminAttributes;
use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\Data\Form\FormKey\Validator;
use Magento\Framework\Exception\LocalizedException;

class Eligibility extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'KramKit_LayerNavigation::config';
    public const ATTRIBUTE_RESOURCE = 'Magento_Catalog::attributes_attributes';

    public function __construct(
        Context $context,
        private readonly AdminAttributes $attributes,
        private readonly JsonFactory $json,
        private readonly Validator $formKey
    ) {
        parent::__construct($context);
    }

    public function execute(): ResultInterface
    {
        $result = $this->json->create();
        $request = $this->getRequest();
        if (!$this->formKey->validate($request)) {
            return $result->setHttpResponseCode(403)->setData(['error' => __('Invalid form key.')]);
        }
        try {
            $code = $request->getParam('attribute');
            if (!is_string($code) || $code === '') {
                throw new LocalizedException(__('Select a product attribute.'));
            }
            if ($request->getParam('operation') === 'options') {
                return $result->setData(['options' => $this->attributes->options($code)]);
            }
            if (!$this->_authorization->isAllowed(self::ATTRIBUTE_RESOURCE)) {
                return $result->setHttpResponseCode(403)
                    ->setData(['error' => __('Product attribute access is required.')]);
            }
            if ($request->getParam('operation') !== 'save') {
                throw new LocalizedException(__('Invalid filter eligibility action.'));
            }
            $eligibility = $this->attributes->saveEligibility(
                $code,
                $this->values($request->getParam('previous_category'), $request->getParam('previous_search')),
                $this->values($request->getParam('category'), $request->getParam('search'))
            );
            return $result->setData(['eligible' => $eligibility]);
        } catch (LocalizedException $exception) {
            return $result->setHttpResponseCode(400)->setData(['error' => $exception->getMessage()]);
        }
    }

    private function values(mixed $category, mixed $search): array
    {
        if (!in_array($category, ['0', '1', '2'], true) || !in_array($search, ['0', '1'], true)) {
            throw new LocalizedException(__('Choose valid Magento filter eligibility values.'));
        }
        return ['category' => (int) $category, 'search' => (int) $search];
    }
}
