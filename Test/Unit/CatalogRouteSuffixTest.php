<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Test\Unit;

use KramKit\LayerNavigation\Controller\Brand\Index;
use KramKit\LayerNavigation\Model\AllProducts\Config as AllProducts;
use KramKit\LayerNavigation\Model\AllProducts\RouteBackend;
use KramKit\LayerNavigation\Model\AllProducts\Router as AllProductsRouter;
use KramKit\LayerNavigation\Model\Brand\Catalog;
use KramKit\LayerNavigation\Model\Brand\Context;
use KramKit\LayerNavigation\Model\Brand\IndexedCounts;
use KramKit\LayerNavigation\Model\Brand\Router as BrandRouter;
use KramKit\LayerNavigation\Model\Brand\Settings;
use KramKit\LayerNavigation\Model\Config;
use KramKit\LayerNavigation\Model\FriendlyUrl\BaseRoute;
use KramKit\LayerNavigation\Model\FriendlyUrl\Codec;
use Magento\Catalog\Api\CategoryRepositoryInterface;
use Magento\Catalog\Api\ProductAttributeRepositoryInterface;
use Magento\Catalog\Model\Product\Visibility;
use Magento\Catalog\Model\ResourceModel\Eav\Attribute;
use Magento\CatalogSearch\Model\Layer\Category\ItemCollectionProvider;
use Magento\Cms\Api\GetPageByIdentifierInterface;
use Magento\Eav\Model\Entity\Attribute\Source\SourceInterface;
use Magento\Framework\App\Action\Forward;
use Magento\Framework\App\ActionFactory;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\Route\ConfigInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Filter\TranslitUrl;
use Magento\Framework\UrlInterface;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Swatches\Helper\Data as Swatches;
use Magento\UrlRewrite\Model\UrlFinderInterface;
use Magento\UrlRewrite\Service\V1\Data\UrlRewrite;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionProperty;

final class CatalogRouteSuffixTest extends TestCase
{
    public function testBrandAndAllProductsShareCanonicalRoutesWithTheirFriendlyBaseValidation(): void
    {
        [$scope, $stores, $settings, $catalog] = $this->fixtures('.html', '.htm');
        $rewrites = $this->createStub(UrlFinderInterface::class);
        $all = new AllProducts($scope);
        $bases = new BaseRoute($rewrites, $stores, $all, $settings, $catalog);

        self::assertSame('labels.html', $settings->directoryPath());
        self::assertSame('https://example.test/labels.html', $catalog->directoryUrl());
        self::assertSame('amber-4', $settings->landingSlug('labels/amber-4.html'));
        self::assertNotNull($catalog->attribute());
        self::assertNotNull($catalog->routeBrand('amber-4'));
        self::assertTrue($bases->exists('labels/amber-4.html'));
        self::assertFalse($bases->exists('labels/amber-4'));
        self::assertFalse($bases->exists('labels/other-4.html'));
        self::assertFalse($bases->exists('labels.html'));
        self::assertTrue($bases->exists('all-products.htm'));
        self::assertFalse($bases->exists('all-products.html'));
        $codec = new Codec([
            'key' => 'f', 'suffix' => '.html', 'join' => '+', 'attributes' => ['fit' => 'fit'], 'exclude' => [],
        ]);
        foreach (['labels/amber-4.html', 'all-products.htm'] as $base) {
            $url = $codec->build($base, ['fit' => '9']);
            self::assertSame($base . '/f/fit~o9.html', $url['path']);
            $parsed = $codec->parse($url['path']);
            self::assertSame(['base' => $base, 'filters' => ['fit' => '9']], $parsed);
            self::assertSame($url, $codec->build($parsed['base'], $parsed['filters']));
        }

        $context = new Context();
        $directory = $this->createStub(Index::class);
        $forward = $this->createStub(Forward::class);
        $factory = $this->createStub(ActionFactory::class);
        $factory->method('create')->willReturnCallback(
            static fn (string $class) => $class === Index::class ? $directory : $forward
        );
        $brands = new BrandRouter($settings, $catalog, $context, $stores, $factory);
        self::assertSame($directory, $brands->match($this->request('/labels.html')));
        self::assertNull($brands->match($this->request('/labels')));
        self::assertNull($brands->match($this->request('/labels/amber-4.htm')));
        $landing = $this->request('/labels/amber-4.html');
        self::assertSame($forward, $brands->match($landing));
        self::assertSame('labels/amber-4.html', $landing->getAlias(UrlInterface::REWRITE_REQUEST_PATH_ALIAS));
        self::assertSame('https://example.test/labels/amber-4.html', $context->brand()['url']);
        self::assertSame('4', $landing->getParam('manufacturer'));
        self::assertNull($brands->match($landing));

        $allProducts = new AllProductsRouter($all, $stores, $factory);
        $listing = $this->request('/all-products.htm');
        self::assertSame($forward, $allProducts->match($listing));
        self::assertSame(2, $listing->getParam('id'));
        self::assertSame('all-products.htm', $listing->getAlias(AllProductsRouter::ROUTE_ALIAS));
        self::assertNull($allProducts->match($listing));
    }

    public function testNewSuffixCannotClaimAnExistingRewrite(): void
    {
        [$scope, $stores] = $this->fixtures('', '');
        $getStores = $stores->getStore();
        $manager = $this->createStub(StoreManagerInterface::class);
        $manager->method('getStores')->willReturn([$getStores]);
        $cms = $this->createStub(GetPageByIdentifierInterface::class);
        $cms->method('execute')->willThrowException(new NoSuchEntityException(__('Missing')));
        $rewrites = $this->createMock(UrlFinderInterface::class);
        $occupied = $this->createStub(UrlRewrite::class);
        $rewrites->expects($this->exactly(2))->method('findOneByData')->willReturnMap([
            [['request_path' => 'labels', 'store_id' => 1], null],
            [['request_path' => 'labels.html', 'store_id' => 1], $occupied],
        ]);
        $backend = (new ReflectionClass(RouteBackend::class))->newInstanceWithoutConstructor();
        $properties = [
            '_config' => $scope, 'stores' => $manager, 'pages' => $cms,
            'routes' => $this->createStub(ConfigInterface::class), 'rewrites' => $rewrites,
        ];
        foreach ($properties as $name => $value) {
            (new ReflectionProperty(RouteBackend::class, $name))->setValue($backend, $value);
        }
        $backend->setPath('kramkit_navigation/brands/url_suffix')->setValue('.html');
        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('labels.html');
        $backend->beforeSave();
    }

    private function fixtures(string $brandSuffix, string $allSuffix): array
    {
        $scope = $this->createStub(ScopeConfigInterface::class);
        $scope->method('isSetFlag')->willReturn(true);
        $scope->method('getValue')->willReturnCallback(static fn (string $key): ?string => match ($key) {
            'kramkit_navigation/brands/enabled' => '1',
            'kramkit_navigation/brands/route_prefix' => 'labels',
            'kramkit_navigation/brands/url_suffix' => $brandSuffix,
            'kramkit_navigation/brands/attribute' => 'manufacturer',
            'kramkit_navigation/all_products/url_suffix' => $allSuffix,
            default => null,
        });
        $store = $this->createStub(Store::class);
        $store->method('getId')->willReturn(1);
        $store->method('getRootCategoryId')->willReturn(2);
        $store->method('getBaseUrl')->willReturn('https://example.test/media/');
        $stores = $this->createStub(StoreManagerInterface::class);
        $stores->method('getStore')->willReturn($store);
        $settings = new Settings($scope, new Config($scope));
        $source = $this->createStub(SourceInterface::class);
        $source->method('getAllOptions')->willReturn([['value' => 4, 'label' => 'Amber']]);
        $attribute = $this->createStub(Attribute::class);
        $attribute->method('getSource')->willReturn($source);
        $attribute->method('getFrontendInput')->willReturn('select');
        $attribute->method('getIsFilterable')->willReturn(1);
        $attributes = $this->createStub(ProductAttributeRepositoryInterface::class);
        $attributes->method('get')->willReturn($attribute);
        $translit = $this->createStub(TranslitUrl::class);
        $translit->method('filter')->willReturn('amber');
        $url = $this->createStub(UrlInterface::class);
        $url->method('getUrl')->willReturnCallback(
            static fn ($route, $data) => 'https://example.test/' . $data['_direct']
        );
        $catalog = new Catalog(
            $settings,
            $attributes,
            $this->createStub(ItemCollectionProvider::class),
            $this->createStub(CategoryRepositoryInterface::class),
            $stores,
            $this->createStub(Visibility::class),
            $translit,
            $url,
            $this->createStub(Swatches::class),
            new IndexedCounts(),
            $this->createStub(\KramKit\LayerNavigation\Model\Brand\Repository::class)
        );
        return [$scope, $stores, $settings, $catalog];
    }

    private function request(string $path): Http
    {
        $request = (new ReflectionClass(Http::class))->newInstanceWithoutConstructor();
        (new ReflectionProperty(Http::class, 'routeConfig'))->setValue(
            $request,
            $this->createStub(ConfigInterface::class)
        );
        $request->setMethod('GET');
        $request->setPathInfo($path);
        return $request;
    }
}
