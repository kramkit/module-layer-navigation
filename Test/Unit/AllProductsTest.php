<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Test\Unit;

use KramKit\LayerNavigation\Model\AllProducts\CategoryView;
use KramKit\LayerNavigation\Model\AllProducts\Config;
use KramKit\LayerNavigation\Model\AllProducts\Router;
use Magento\Catalog\Helper\Data;
use Magento\Catalog\Model\Category;
use Magento\Catalog\Model\ResourceModel\Category as CategoryResource;
use Magento\Framework\App\Action\Forward;
use Magento\Framework\App\ActionFactory;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Event;
use Magento\Framework\Event\Observer;
use Magento\Framework\UrlInterface;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

final class AllProductsTest extends TestCase
{
    public function testDefaultRouteAndTwoStoreRoots(): void
    {
        $action = $this->createStub(Forward::class);
        $factory = $this->createMock(ActionFactory::class);
        $factory->expects($this->exactly(2))->method('create')->with(Forward::class)->willReturn($action);

        foreach ([[1, 2, '', 'all-products'], [3, 18, 'category-index', 'category-index']] as $fixture) {
            [$storeId, $rootId, $storedRoute, $expectedRoute] = $fixture;
            $request = $this->request('/' . $expectedRoute);
            $request->setParam('id', 777);
            $request->setParam('kk_tone', '4,5');
            $router = new Router($this->config($storedRoute), $this->stores($storeId, $rootId), $factory);
            self::assertSame($action, $router->match($request));
            self::assertSame($rootId, $request->getParam('id'));
            self::assertSame('4,5', $request->getParam('kk_tone'));
            self::assertSame('/catalog/category/view', $request->getPathInfo());
            self::assertSame($expectedRoute, $request->getAlias(UrlInterface::REWRITE_REQUEST_PATH_ALIAS));
            self::assertNull($router->match($request));
        }
    }

    public function testRouterLeavesOtherRoutesAndDisabledScopeAlone(): void
    {
        $factory = $this->createMock(ActionFactory::class);
        $factory->expects($this->never())->method('create');
        $stores = $this->stores(1, 2);
        $router = new Router($this->config('all-products'), $stores, $factory);
        self::assertNull($router->match($this->request('/all-products/other')));
        self::assertNull($router->match($this->request('/all-products', 'POST')));

        $existingRoute = $this->request('/all-products');
        $existingRoute->setAlias(UrlInterface::REWRITE_REQUEST_PATH_ALIAS, 'existing');
        self::assertNull($router->match($existingRoute));
        self::assertSame('existing', $existingRoute->getAlias(UrlInterface::REWRITE_REQUEST_PATH_ALIAS));

        $cmsRoute = $this->request('/all-products');
        $cmsRoute->setModuleName('cms');
        self::assertNull($router->match($cmsRoute));

        foreach ([$this->config('', false), $this->config('', true, false), $this->config('../rest')] as $config) {
            $request = $this->request('/all-products');
            self::assertNull((new Router($config, $stores, $factory))->match($request));
            self::assertNull($request->getAlias(Router::ROUTE_ALIAS));
        }
    }

    public function testPresentationAndAccessAreLimitedToForwardedStoreRoot(): void
    {
        $request = $this->request('/all-products');
        $url = $this->createMock(UrlInterface::class);
        $url->expects($this->once())->method('getUrl')->with('', ['_direct' => 'all-products'])
            ->willReturn('https://shop.example/all-products');
        $view = new CategoryView($request, $url, $this->stores(3, 18));
        $resource = $this->createStub(CategoryResource::class);
        $helper = $this->createStub(Data::class);
        $root = (new ReflectionClass(Category::class))->newInstanceWithoutConstructor();
        $root->setId(18);
        $otherCategory = (new ReflectionClass(Category::class))->newInstanceWithoutConstructor();
        $otherCategory->setId(2);
        $normalCrumbs = ['category2' => ['label' => 'Category', 'link' => '']];
        self::assertFalse($view->afterIsInRootCategoryList($resource, false, $root));
        self::assertSame($normalCrumbs, $view->afterGetBreadcrumbPath($helper, $normalCrumbs));

        $request->setAlias(Router::ROUTE_ALIAS, 'all-products');
        $request->setParam('id', 2);
        self::assertTrue($view->afterIsInRootCategoryList($resource, false, $root));
        self::assertFalse($view->afterIsInRootCategoryList($resource, false, $otherCategory));
        self::assertTrue($view->afterIsInRootCategoryList($resource, true, $otherCategory));
        $view->execute(new Observer(['event' => new Event(['category' => $otherCategory])]));
        self::assertNull($otherCategory->getName());
        $view->execute(new Observer(['event' => new Event(['category' => $root])]));
        self::assertSame('All Products', $root->getName());
        self::assertSame('All Products', $root->getMetaTitle());
        self::assertSame(Category::DM_PRODUCT, $root->getDisplayMode());
        self::assertTrue($root->getIsAnchor());
        self::assertSame('https://shop.example/all-products', $root->getData('url'));
        $crumbs = $view->afterGetBreadcrumbPath($helper, $normalCrumbs);
        self::assertSame('All Products', (string) $crumbs['all_products']['label']);
        self::assertSame('', $crumbs['all_products']['link']);
    }

    private function config(string $route, bool $enabled = true, bool $general = true): Config
    {
        $scope = $this->createStub(ScopeConfigInterface::class);
        $scope->method('isSetFlag')->willReturnCallback(
            static fn (string $path, string $scopeType): bool =>
                $scopeType === ScopeInterface::SCOPE_STORE && match ($path) {
                    'kramkit_navigation/all_products/enabled' => $enabled,
                    'kramkit_navigation/general/enabled' => $general,
                    default => false,
                }
        );
        $scope->method('getValue')->willReturn($route);

        return new Config($scope);
    }

    private function request(string $path, string $method = 'GET'): Http
    {
        $request = (new ReflectionClass(Http::class))->newInstanceWithoutConstructor();
        $request->setMethod($method);
        $request->setPathInfo($path);

        return $request;
    }

    private function stores(int $id, int $rootId): StoreManagerInterface
    {
        $store = $this->createStub(Store::class);
        $store->method('getId')->willReturn($id);
        $store->method('getRootCategoryId')->willReturn($rootId);
        $stores = $this->createStub(StoreManagerInterface::class);
        $stores->method('getStore')->willReturn($store);

        return $stores;
    }
}
