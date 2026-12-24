<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\AllProducts;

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
    public const ROUTE_ALIAS = 'kramkit_all_products_route';

    public function __construct(
        private readonly Config $config,
        private readonly StoreManagerInterface $stores,
        private readonly ActionFactory $actions
    ) {
    }

    public function match(RequestInterface $request): ?ActionInterface
    {
        if (
            !$request instanceof Http
            || !in_array($request->getMethod(), ['GET', 'HEAD'], true)
            || $request->getModuleName()
            || $request->getAlias(UrlInterface::REWRITE_REQUEST_PATH_ALIAS) !== null
        ) {
            return null;
        }

        $store = $this->stores->getStore();
        $route = $this->config->route((int) $store->getId());
        if ($route === null || $request->getPathInfo() !== '/' . $route) {
            return null;
        }

        $rootId = (int) $store->getRootCategoryId();
        if ($rootId <= 1) {
            return null;
        }

        $request->setAlias(self::ROUTE_ALIAS, $route);
        $request->setAlias(UrlInterface::REWRITE_REQUEST_PATH_ALIAS, $route);
        $request->setParam('id', $rootId);
        $request->setPathInfo('/catalog/category/view');

        return $this->actions->create(Forward::class);
    }
}
