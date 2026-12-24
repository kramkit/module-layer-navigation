<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Plugin\Group;

use KramKit\LayerNavigation\Model\Config;
use KramKit\LayerNavigation\Model\Facet\FacetCounts;
use KramKit\LayerNavigation\Model\Group\Counts;
use KramKit\LayerNavigation\Model\Group\Settings;
use Magento\Framework\Api\Search\SearchCriteriaInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Search\Request\Config as SearchRequestConfig;
use Magento\Framework\Search\RequestInterface;
use Magento\OpenSearch\SearchAdapter\Mapper;
use Magento\Search\Api\SearchInterface;

final class SearchCounts
{
    public function __construct(
        private readonly Config $config,
        private readonly Settings $settings,
        private readonly Counts $counts,
        private readonly FacetCounts $facets,
        private readonly Http $request
    ) {
    }

    public function beforeSearch(SearchInterface $subject, SearchCriteriaInterface $criteria): void
    {
        if (
            !$this->counts->isCounting() && $this->facets->requestedBucket($criteria->getRequestName()) === null
            && in_array($criteria->getRequestName(), ['catalog_view_container', 'quick_search_container'], true)
            && in_array(
                $this->request->getFullActionName(),
                ['catalog_category_view', 'catalogsearch_result_index'],
                true
            )
            && $this->config->isEnabled() && $this->settings->all() !== []
        ) {
            $this->counts->remember($criteria);
        }
    }

    public function afterBuildQuery(Mapper $subject, array $result, RequestInterface $request): array
    {
        if ($this->counts->isCounting($request->getName())) {
            $result['track_total_hits'] = true;
            unset($result['body']['aggregations'], $result['body']['aggs']);
        }
        return $result;
    }

    public function afterGet(SearchRequestConfig $subject, mixed $result, ?string $path = null): mixed
    {
        if ($path !== null && $this->counts->isCounting($path) && is_array($result)) {
            $result['aggregations'] = [];
        }
        return $result;
    }
}
