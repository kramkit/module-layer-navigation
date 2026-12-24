<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\Brand;

use KramKit\LayerNavigation\Controller\Brand\Index;
use Magento\Framework\App\Action\Forward;
use Magento\Framework\App\ActionFactory;
use Magento\Framework\App\ActionInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\App\RouterInterface;
use Magento\Framework\UrlInterface;
use Magento\Store\Model\StoreManagerInterface;

class Router implements RouterInterface
{
    public function __construct(
        private readonly Settings $settings,
        private readonly Catalog $catalog,
        private readonly Context $brandContext,
        private readonly StoreManagerInterface $stores,
        private readonly ActionFactory $actions
    ) {
    }

    public function match(RequestInterface $request): ?ActionInterface
    {
        if (
            !$request instanceof Http || !in_array($request->getMethod(), ['GET', 'HEAD'], true)
            || $request->getModuleName() || $request->getAlias(UrlInterface::REWRITE_REQUEST_PATH_ALIAS) !== null
        ) {
            return null;
        }
        $path = rtrim($request->getPathInfo(), '/');
        if (!str_starts_with($path, '/')) {
            return null;
        }
        $path = substr($path, 1);
        if ($path === $this->settings->directoryPath() && $this->catalog->attribute() !== null) {
            $request->setModuleName('brands')
                ->setRouteName('brands')
                ->setControllerName('brand')
                ->setActionName('index')
                ->setControllerModule('KramKit_LayerNavigation');
            return $this->actions->create(Index::class);
        }
        $slug = $this->settings->landingSlug($path);
        if ($slug === null) {
            return null;
        }
        $rootId = (int) $this->stores->getStore()->getRootCategoryId();
        $brand = $this->catalog->routeBrand($slug);
        if ($rootId <= 1 || !$brand) {
            return null;
        }
        $code = $this->settings->attributeCode();
        $this->brandContext->set($brand, $code);
        $request->setAlias(UrlInterface::REWRITE_REQUEST_PATH_ALIAS, $this->settings->landingPath($slug));
        $request->setParam('id', $rootId);
        $request->setParam($code, (string) $brand['id']);
        $request->setPathInfo('/catalog/category/view');
        return $this->actions->create(Forward::class);
    }
}
