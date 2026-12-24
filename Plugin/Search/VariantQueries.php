<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Plugin\Search;

use KramKit\LayerNavigation\Model\Brand\IndexedCounts;
use KramKit\LayerNavigation\Model\Config;
use KramKit\LayerNavigation\Model\Content\Sitemap;
use KramKit\LayerNavigation\Model\Facet\FacetCounts;
use KramKit\LayerNavigation\Model\Group\Rules;
use KramKit\LayerNavigation\Model\Group\Settings as GroupSettings;
use KramKit\LayerNavigation\Model\Range\PriceUnion;
use KramKit\LayerNavigation\Model\Range\Statistics;
use KramKit\LayerNavigation\Model\Special\Definitions;
use KramKit\LayerNavigation\Model\Special\Facets;
use KramKit\LayerNavigation\Model\Variant\Attributes;
use KramKit\LayerNavigation\Model\Variant\Query;
use Magento\Elasticsearch\SearchAdapter\Aggregation\Builder;
use Magento\Framework\Api\Search\SearchCriteriaInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\RequestInterface as AppRequest;
use Magento\Framework\Search\RequestInterface;
use Magento\OpenSearch\SearchAdapter\Mapper;
use Magento\Search\Api\SearchInterface;
use Magento\Store\Model\StoreManagerInterface;

final class VariantQueries
{
    private ?array $active = null;

    public function __construct(
        private readonly Facets $facets,
        private readonly FacetCounts $counts,
        private readonly Attributes $attributes,
        private readonly PriceUnion $prices,
        private readonly Config $config,
        private readonly AppRequest $request,
        private readonly Query $query,
        private readonly StoreManagerInterface $stores,
        private readonly IndexedCounts $brandBuckets,
        private readonly GroupSettings $groups,
        private readonly Statistics $rangeStatistics
    ) {
    }

    public function aroundSearch(SearchInterface $subject, callable $proceed, SearchCriteriaInterface $criteria)
    {
        $previous = $this->active;
        $this->active = null;
        try {
            if (
                in_array($criteria->getRequestName(), ['catalog_view_container', 'quick_search_container'], true)
                && ($this->isStorefront() || $this->isSitemapProbe($criteria))
                && $this->config->isEnabled()
            ) {
                $this->active = $this->conditions($criteria);
            }
            return $proceed($criteria);
        } finally {
            $this->active = $previous;
        }
    }

    private function isStorefront(): bool
    {
        return $this->request instanceof Http && in_array(
            $this->request->getFullActionName(),
            ['catalog_category_view', 'catalogsearch_result_index'],
            true
        );
    }

    private function isSitemapProbe(SearchCriteriaInterface $criteria): bool
    {
        if ($criteria->getRequestName() !== 'catalog_view_container' || $criteria->getPageSize() !== 1) {
            return false;
        }
        foreach ($criteria->getFilterGroups() as $group) {
            foreach ($group->getFilters() as $filter) {
                if ($filter->getField() === Sitemap::SEARCH_MARKER) {
                    return $filter->getValue() === (string) $this->stores->getStore()->getId();
                }
            }
        }
        return false;
    }

    public function afterBuildQuery(Mapper $subject, array $result, RequestInterface $request): array
    {
        $result['body'] = $this->brandBuckets->apply($result['body'], $request->getName());
        if ($this->active !== null && $request->getName() === $this->active['name']) {
            $result['body'] = $this->query->apply(
                $result['body'],
                $this->attributes->codes(),
                $this->active['selected'],
                $this->active['all']
            );
            $result['body'] = $this->prices->apply($result['body'], $this->active['prices']);
            $result['body'] = $this->facets->apply(
                $result['body'],
                $this->counts->requestedBucket($request->getName()) === null,
                $this->active['special']
            );
            if ($this->isStorefront() && $this->counts->requestedBucket($request->getName()) === null) {
                $result['body'] = $this->rangeStatistics->add($result['body'], (array) $request->getAggregation());
            }
        }
        return $result;
    }

    public function beforeBuild(Builder $subject, RequestInterface $request, array $response): ?array
    {
        $filteredRequest = $this->brandBuckets->restrict($request);
        if ($this->active === null || $request->getName() !== $this->active['name']) {
            return $filteredRequest !== $request ? [$filteredRequest, $response] : null;
        }
        if ($this->active['special'] !== [] && $this->counts->requestedBucket($request->getName()) === null) {
            $this->facets->capture($response);
        }
        $this->rangeStatistics->capture($response);
        return [$filteredRequest, $this->query->merge($response)];
    }

    private function conditions(SearchCriteriaInterface $criteria): array
    {
        $selected = $all = $prices = $special = [];
        foreach ($criteria->getFilterGroups() as $group) {
            foreach ($group->getFilters() as $filter) {
                $field = $filter->getField();
                if (!is_string($field) || $field === Sitemap::SEARCH_MARKER) {
                    continue;
                }
                $value = $filter->getValue();
                if ($field === PriceUnion::FIELD) {
                    $prices = PriceUnion::parse($value);
                    continue;
                }
                if (str_starts_with($field, Facets::FIELD_PREFIX)) {
                    $code = substr($field, strlen(Facets::FIELD_PREFIX));
                    if (in_array($code, Definitions::KEYS, true) && is_string($value)) {
                        $special[$code] = isset(Definitions::choices($code)[$value]) ? $value : null;
                    }
                    continue;
                }
                $values = [];
                foreach ((array) $value as $option) {
                    if ((is_int($option) || is_string($option)) && ctype_digit((string) $option)) {
                        $values[] = (int) $option;
                    }
                }
                if ($values !== []) {
                    $selected[$field] = $values;
                    if (count($values) > 1 && ($this->config->profile($field)['mode'] ?? '') === 'all') {
                        $all[$field] = Rules::clauses($values, $this->groups->matches($field, $values));
                    }
                }
            }
        }
        return ['name' => $criteria->getRequestName(), 'selected' => $selected, 'all' => $all,
            'prices' => $prices, 'special' => $special];
    }
}
