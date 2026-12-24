<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Controller\Adminhtml\Content;

use KramKit\LayerNavigation\Model\Brand\Settings as BrandSettings;
use KramKit\LayerNavigation\Model\Content\AdminCatalog;
use KramKit\LayerNavigation\Model\Content\AdminCmsBlocks;
use KramKit\LayerNavigation\Model\Content\AdminScope;
use Magento\Backend\App\Action;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\UrlInterface;
use Magento\Store\Model\StoreManagerInterface;

class Catalog extends Action implements HttpGetActionInterface
{
    public const ADMIN_RESOURCE = 'KramKit_LayerNavigation::config';

    public function __construct(
        Action\Context $context,
        private readonly JsonFactory $results,
        private readonly AdminScope $scope,
        private readonly AdminCatalog $catalog,
        private readonly AdminCmsBlocks $blocks,
        private readonly BrandSettings $brands,
        private readonly StoreManagerInterface $stores
    ) {
        parent::__construct($context);
    }

    public function execute(): Json
    {
        $result = $this->results->create();
        try {
            $scope = $this->scope->resolve($this->getRequest());
        } catch (NoSuchEntityException $exception) {
            return $result->setHttpResponseCode(400)->setData(['error' => $exception->getMessage()]);
        }

        $store = $scope['store'];
        $attribute = $this->getRequest()->getParam('attribute');
        if (is_string($attribute)) {
            return $result->setData(['choices' => $this->catalog->choices($attribute, $store)]);
        }

        $landing = $this->getRequest()->getParam('landing') === '1';
        $policies = $this->getRequest()->getParam('policies') === '1';
        $attributes = $this->catalog->attributes($store);
        $views = [];
        $brandAttributes = [];
        foreach ($scope['views'] as $view) {
            $id = (int) $view->getId();
            $views[] = ['value' => $id, 'label' => $view->getName() . ' (' . $view->getCode() . ')'];
            $brandAttributes[] = $this->brands->attributeCode($id);
        }
        $media = $store === 0 ? reset($scope['views']) : $this->stores->getStore($store);
        return $result->setData([
            'attributes' => $attributes,
            'filters' => ($landing || $policies) ? $this->catalog->filters($attributes) : [],
            'categories' => $landing ? $this->catalog->categories($store, $scope['roots']) : [],
            'stores' => $views,
            'blocks' => $this->blocks->choices($store, array_column($views, 'value')),
            'brandAttributes' => array_values(array_unique($brandAttributes)),
            'media' => $media ? $media->getBaseUrl(UrlInterface::URL_TYPE_MEDIA, true) : '',
        ]);
    }
}
