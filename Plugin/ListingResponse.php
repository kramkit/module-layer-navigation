<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Plugin;

use KramKit\LayerNavigation\Model\Content\ListingState;
use KramKit\LayerNavigation\Model\FriendlyUrl\Router as FriendlyRouter;
use KramKit\LayerNavigation\Model\Listing\CompactDocument;
use KramKit\LayerNavigation\Model\Options;
use KramKit\LayerNavigation\Observer\ListingFormat;
use Magento\Catalog\Model\Layer\Resolver;
use Magento\CatalogSearch\Model\Layer\Filter\Attribute;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\Response\Http as Response;
use Magento\Framework\App\ResponseInterface;
use Magento\Framework\UrlInterface;
use Magento\Framework\View\Result\Page;
use Magento\LayeredNavigation\Block\Navigation;
use Magento\Store\Model\StoreManagerInterface;

final class ListingResponse
{
    public function __construct(
        private readonly Http $request,
        private readonly Resolver $layers,
        private readonly Options $options,
        private readonly ListingState $listingState,
        private readonly StoreManagerInterface $stores,
        private readonly CompactDocument $compactDocument
    ) {
    }

    public function aroundRenderResult(Page $page, callable $proceed, ResponseInterface $response): Page
    {
        $format = $this->request->getAlias(ListingFormat::ALIAS);
        $listing = $response instanceof Response && in_array(
            $this->request->getFullActionName(),
            ['catalog_category_view', 'catalogsearch_result_index'],
            true
        );
        $context = $listing && $format === 'json' ? $this->renderContext(...) : null;
        return $this->options->duringPageRender($context, function () use (
            $page,
            $proceed,
            $response,
            $listing,
            $format
        ): Page {
            $result = $proceed($response);
            if ($listing && $response->getHttpResponseCode() === 200) {
                if ($format === 'json') {
                    $this->writeJson($page, $response);
                } elseif ($format === 'listing') {
                    $this->writeListing($response);
                }
            }
            return $result;
        });
    }

    private function writeListing(Response $response): void
    {
        // Keep the private representation out of full-page caches, even for an unsupported layout.
        $response->setNoCacheHeaders();
        $response->setHeader('X-Robots-Tag', 'noindex, nofollow', true);
        $compact = $this->request->isXmlHttpRequest()
            ? $this->compactDocument->extract($response->getContent())
            : null;
        if ($compact !== null) {
            $response->setBody($compact);
        }
        $response->setHeader('X-KramKit-Listing', $compact !== null ? 'compact' : 'full', true);
    }

    private function renderContext(): array
    {
        $layer = $this->layers->get();
        return [
            $this->stores->getStore()->getId(),
            $this->request->getFullActionName(),
            $this->request->getRequestUri(),
            $this->request->getParams(),
            $this->request->getAlias(UrlInterface::REWRITE_REQUEST_PATH_ALIAS),
            $this->request->getAlias(FriendlyRouter::ORIGINAL),
            $layer->getCurrentCategory()->getId(),
            $this->listingState->applied($layer),
        ];
    }

    private function writeJson(Page $page, Response $response): void
    {
        $layout = $page->getLayout();
        $facets = [];
        foreach (['catalog.leftnav', 'catalogsearch.leftnav', 'kramkit.presentation.native'] as $name) {
            $navigation = $layout->getBlock($name);
            if (!$navigation instanceof Navigation) {
                continue;
            }
            foreach ($navigation->getFilters() as $filter) {
                if (
                    $filter instanceof Attribute && in_array(
                        $filter->getAttributeModel()->getFrontendInput(),
                        ['select', 'multiselect', 'boolean'],
                        true
                    )
                ) {
                    $facet = $this->options->forListingResponse($filter);
                    if ($facet !== []) {
                        $facets[] = $facet;
                    }
                }
            }
            break;
        }
        $layer = $this->layers->get();
        $uri = $this->request->getRequestUri();
        $path = parse_url($uri, PHP_URL_PATH);
        parse_str((string) parse_url($uri, PHP_URL_QUERY), $query);
        unset($query['kk_format']);
        $data = [
            'version' => 1,
            'url' => '/' . ltrim((string) $path, '/') . ($query ? '?' . http_build_query($query) : ''),
            'total' => (int) $layer->getProductCollection()->getSize(),
            'active' => $this->listingState->active($layer),
            'facets' => $facets,
            'document' => $response->getContent(),
        ];
        $response->setNoCacheHeaders();
        $response->setHeader('Content-Type', 'application/json; charset=UTF-8', true);
        $response->setHeader('X-Content-Type-Options', 'nosniff', true);
        $response->setBody(json_encode($data, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE | JSON_HEX_TAG));
    }
}
