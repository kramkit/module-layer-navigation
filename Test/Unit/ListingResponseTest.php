<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Test\Unit;

use KramKit\LayerNavigation\Model\Config;
use KramKit\LayerNavigation\Model\Content\ListingState;
use KramKit\LayerNavigation\Model\Content\Settings as ContentSettings;
use KramKit\LayerNavigation\Model\Facet\ListingUrl;
use KramKit\LayerNavigation\Model\Listing\CompactDocument;
use KramKit\LayerNavigation\Model\Options;
use KramKit\LayerNavigation\Model\Presentation\CategoryTree;
use KramKit\LayerNavigation\Model\Presentation\Hierarchy;
use KramKit\LayerNavigation\Model\Presentation\Settings as PresentationSettings;
use KramKit\LayerNavigation\Observer\ListingFormat;
use KramKit\LayerNavigation\Plugin\ListingResponse;
use Magento\Catalog\Api\CategoryRepositoryInterface;
use Magento\Catalog\Helper\Data as Catalog;
use Magento\Catalog\Model\Category;
use Magento\Catalog\Model\Layer;
use Magento\Catalog\Model\Layer\Filter\Item;
use Magento\Catalog\Model\Layer\Resolver;
use Magento\Catalog\Model\Layer\State;
use Magento\Catalog\Model\ResourceModel\Category\CollectionFactory;
use Magento\Catalog\Model\ResourceModel\Eav\Attribute as AttributeModel;
use Magento\Catalog\Model\ResourceModel\Product\Collection;
use Magento\CatalogSearch\Model\Layer\Filter\Attribute;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\Response\Http as Response;
use Magento\Framework\Locale\ResolverInterface;
use Magento\Framework\UrlInterface;
use Magento\Framework\View\LayoutInterface;
use Magento\Framework\View\Result\Page;
use Magento\LayeredNavigation\Block\Navigation;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Swatches\Helper\Data as Swatches;
use Magento\Swatches\Helper\Media;
use Magento\Theme\Block\Html\Pager;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class ListingResponseTest extends TestCase
{
    #[DataProvider('renderChanges')]
    public function testJsonResponseReusesOnlyMatchingHtmlFacetState(string $change, int $builds): void
    {
        $options = $this->options($builds);
        [$filter, $item] = $this->facet();
        $page = $this->createStub(Page::class);
        $layout = $this->createStub(LayoutInterface::class);
        $layout->method('getBlock')->willReturn($this->navigation($filter));
        $page->method('getLayout')->willReturn($layout);
        $response = $this->createMock(Response::class);
        $response->method('getHttpResponseCode')->willReturn(200);
        $html = '<main>Rendered category</main>';
        $response->method('getContent')->willReturn($html);
        $response->expects(self::once())->method('setNoCacheHeaders');
        $expectedCount = $change === 'item' ? 42 : 5;
        $response->expects(self::once())->method('setBody')->with(self::callback(
            static function (string $body) use ($html, $expectedCount): bool {
                $data = json_decode($body, true, flags: JSON_THROW_ON_ERROR);
                self::assertSame(['version', 'url', 'total', 'active', 'facets', 'document'], array_keys($data));
                self::assertSame(1, $data['version']);
                self::assertSame('/category.html?color=6', $data['url']);
                self::assertSame(100000, $data['total']);
                self::assertSame([], $data['active']);
                self::assertSame($html, $data['document']);
                self::assertSame($expectedCount, $data['facets'][0]['items'][0]['count']);
                self::assertSame('/category.html?color=6', $data['facets'][0]['items'][0]['url']);
                return true;
            }
        ));
        $storeId = 1;
        $params = ['color' => '6'];
        $plugin = $this->plugin(
            static function () use (&$storeId): int {
                return $storeId;
            },
            static function () use (&$params): array {
                return $params;
            },
            $options
        );
        $result = $plugin->aroundRenderResult(
            $page,
            static function (Response $renderedResponse) use (
                $options,
                $filter,
                $item,
                $change,
                $page,
                $response,
                &$storeId,
                &$params
            ): Page {
                self::assertSame($response, $renderedResponse);
                self::assertSame(5, $options->build($filter)['items'][0]['count']);
                if ($change === 'store') {
                    $storeId = 2;
                } elseif ($change === 'query') {
                    $params['color'] = '8';
                } elseif ($change === 'item') {
                    $item->setData('count', 42);
                }
                return $page;
            },
            $response
        );
        self::assertSame($page, $result);
    }

    public static function renderChanges(): array
    {
        return [
            'same filter and render state' => ['', 1],
            'mutated filter item' => ['item', 2],
            'changed website store' => ['store', 2],
            'changed query state' => ['query', 2],
        ];
    }

    public function testNestedRenderAndExceptionCannotLeakFacetData(): void
    {
        $options = $this->options(5);
        [$outer] = $this->facet();
        [$other] = $this->facet();
        $context = static fn (): array => [1];
        try {
            $options->duringPageRender($context, static function () use ($options, $outer, $other, $context): void {
                $expected = $options->build($outer); // First build for the outer page.
                $options->duringPageRender(null, static function () use ($options, $outer): void {
                    $options->forListingResponse($outer); // No capture on a nested HTML-only page.
                });
                $options->duringPageRender($context, static function () use ($options, $outer): void {
                    $options->forListingResponse($outer); // The nested JSON page starts with an empty capture.
                });
                $options->forListingResponse($other); // Identical data on a different filter requires a new build.
                self::assertSame($expected, $options->forListingResponse($outer)); // The outer capture was restored.
                throw new RuntimeException('render failed');
            });
            self::fail('Expected the render exception to propagate.');
        } catch (RuntimeException $error) {
            self::assertSame('render failed', $error->getMessage());
        }
        $options->duringPageRender($context, static function () use ($options, $outer): void {
            $options->forListingResponse($outer); // The next render cannot use the failed page's capture.
        });
    }

    public static function representations(): array
    {
        return [
            'category' => ['listing', 'catalog_category_view', true, 200, 'compact'],
            'search' => ['listing', 'catalogsearch_result_index', true, 200, 'compact'],
            'direct visit' => ['listing', 'catalog_category_view', false, 200, 'full'],
            'other route' => ['listing', 'cms_page_view', true, 200, null],
            'error page' => ['listing', 'catalog_category_view', true, 404, null],
            'ordinary request' => [null, 'catalog_category_view', true, 200, null],
        ];
    }

    #[DataProvider('representations')]
    public function testListingTransport(
        ?string $format,
        string $route,
        bool $xhr,
        int $status,
        ?string $expected
    ): void {
        if ($expected === 'compact' && !class_exists(\Dom\HTMLDocument::class)) {
            $expected = 'full';
        }
        $options = $this->options(0);
        $plugin = $this->plugin(static fn () => 1, static fn () => [], $options, $format, $route, $xhr);
        $page = $this->createStub(Page::class);
        $response = $this->createMock(Response::class);
        $response->method('getHttpResponseCode')->willReturn($status);
        $html = '<!doctype html><html><head><title>Results</title></head><body><header>'
            . str_repeat('Global navigation ', 20) . '</header><div data-kk-navigation></div>'
            . '<div class="column main"><div class="products wrapper">Trail</div></div></body></html>';
        $response->method('getContent')->willReturn($html);
        $response->expects(self::exactly($expected === null ? 0 : 1))->method('setNoCacheHeaders');
        $headers = [];
        $response->method('setHeader')->willReturnCallback(
            static function ($key, $value) use (&$headers, $response) {
                $headers[$key] = $value;
                return $response;
            }
        );
        $response->expects(self::exactly($expected === 'compact' ? 1 : 0))->method('setBody')
            ->with(self::callback(static fn ($body) => str_contains($body, 'Trail')
                && !str_contains($body, 'Global navigation')));
        self::assertSame($page, $plugin->aroundRenderResult($page, static fn () => $page, $response));
        self::assertSame($expected, $headers['X-KramKit-Listing'] ?? null);
        self::assertSame($expected === null ? null : 'noindex, nofollow', $headers['X-Robots-Tag'] ?? null);
    }

    private function options(int $builds): Options
    {
        $scope = $this->createStub(ScopeConfigInterface::class);
        $scope->method('isSetFlag')->willReturn(false);
        $catalog = $this->createMock(Catalog::class);
        $catalog->expects(self::exactly($builds))->method('shouldDisplayProductCountOnLayer')->willReturn(true);
        return new Options(
            new Config($scope),
            $catalog,
            $this->createStub(Swatches::class),
            $this->createStub(Media::class),
            $this->createStub(ResolverInterface::class),
            new ContentSettings($scope)
        );
    }

    private function facet(): array
    {
        $attribute = $this->createStub(AttributeModel::class);
        $attribute->method('getFrontendInput')->willReturn('select');
        $filter = $this->createStub(Attribute::class);
        $filter->method('getAttributeModel')->willReturn($attribute);
        $filter->method('getRequestVar')->willReturn('color');
        $filter->method('getName')->willReturn('Color');
        $pager = $this->createStub(Pager::class);
        $pager->method('getPageVarName')->willReturn('p');
        $url = $this->createStub(UrlInterface::class);
        $url->method('getUrl')->willReturn('/category.html?color=6');
        $item = new Item($url, $pager, ['value' => '6', 'label' => 'Blue', 'count' => 5, 'filter' => $filter]);
        $filter->method('getItems')->willReturn([$item]);
        return [$filter, $item];
    }

    private function navigation(Attribute $filter): Navigation
    {
        $navigation = $this->createStub(Navigation::class);
        $navigation->method('getFilters')->willReturn([$filter]);
        return $navigation;
    }

    private function plugin(
        callable $currentStoreId,
        callable $currentParams,
        Options $options,
        ?string $format = 'json',
        string $route = 'catalog_category_view',
        bool $xhr = false
    ): ListingResponse {
        $request = $this->createStub(Http::class);
        $request->method('getAlias')->willReturnCallback(static fn (string $alias): ?string =>
            $alias === ListingFormat::ALIAS ? $format : null);
        $request->method('getFullActionName')->willReturn($route);
        $request->method('isXmlHttpRequest')->willReturn($xhr);
        $request->method('getRequestUri')->willReturn('/category.html?color=6&kk_format=json');
        $request->method('getParams')->willReturnCallback($currentParams);
        $store = $this->createStub(Store::class);
        $store->method('getId')->willReturnCallback($currentStoreId);
        $stores = $this->createStub(StoreManagerInterface::class);
        $stores->method('getStore')->willReturn($store);
        $collection = $this->createStub(Collection::class);
        $collection->method('getSize')->willReturn(100000);
        $category = $this->createStub(Category::class);
        $category->method('getId')->willReturn(12);
        $state = $this->createStub(State::class);
        $state->method('getFilters')->willReturn([]);
        $layer = $this->createStub(Layer::class);
        $layer->method('getState')->willReturn($state);
        $layer->method('getCurrentCategory')->willReturn($category);
        $layer->method('getProductCollection')->willReturn($collection);
        $layers = $this->createStub(Resolver::class);
        $layers->method('get')->willReturn($layer);
        $hierarchy = new Hierarchy(
            $this->createStub(CategoryRepositoryInterface::class),
            $this->createStub(CollectionFactory::class)
        );
        $settings = new PresentationSettings($this->createStub(ScopeConfigInterface::class));
        $listingState = new ListingState(
            new CategoryTree($settings, $hierarchy, $stores),
            new ListingUrl($this->createStub(UrlInterface::class), $this->createStub(Pager::class))
        );
        return new ListingResponse($request, $layers, $options, $listingState, $stores, new CompactDocument());
    }
}
