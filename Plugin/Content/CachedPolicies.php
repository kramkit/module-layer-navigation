<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Plugin\Content;

use KramKit\LayerNavigation\Model\Config;
use Magento\Framework\App\PageCache\Kernel;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\Response\Http as Response;

final class CachedPolicies
{
    public const LISTINGS = ['catalog_category_view', 'catalogsearch_result_index', 'brands_brand_index'];

    public function __construct(
        private readonly Http $request,
        private readonly CachePolicyData $cachePolicyData,
        private readonly Config $config
    ) {
    }

    public function aroundProcess(Kernel $subject, callable $proceed, Response $response): void
    {
        $this->cachePolicyData->process($proceed, $response, $this->isListingDocument($response));
    }

    public function aroundLoad(Kernel $subject, callable $proceed): Response|false
    {
        return $this->config->isEnabled() ? $this->cachePolicyData->load($proceed) : $proceed();
    }

    private function isListingDocument(Response $response): bool
    {
        if (
            $response->getStatusCode() !== 200 || !$this->config->isEnabled() || !in_array(
                $this->request->getFullActionName(),
                self::LISTINGS,
                true
            )
        ) {
            return false;
        }

        $contentType = $response->getHeader('Content-Type');
        return !$contentType || strtolower(trim(explode(';', $contentType->getFieldValue(), 2)[0])) === 'text/html';
    }
}
