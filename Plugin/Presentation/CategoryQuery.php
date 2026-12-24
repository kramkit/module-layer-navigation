<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Plugin\Presentation;

use KramKit\LayerNavigation\Model\Config;
use KramKit\LayerNavigation\Model\Facet\FacetCounts;
use KramKit\LayerNavigation\Model\Presentation\CategoryScope;
use KramKit\LayerNavigation\Model\Presentation\CategoryTree;
use KramKit\LayerNavigation\Model\Presentation\Settings;
use Magento\Catalog\Model\Category;
use Magento\Catalog\Model\Layer;
use Magento\CatalogSearch\Model\ResourceModel\Fulltext\Collection;
use Magento\Elasticsearch\SearchAdapter\Aggregation\Builder;
use Magento\Framework\Api\Search\SearchCriteriaInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Search\RequestInterface;
use Magento\OpenSearch\SearchAdapter\Mapper;
use Magento\Search\Api\SearchInterface;

final class CategoryQuery
{
    private ?CategoryScope $active = null;
    private ?string $activeRequest = null;

    public function __construct(
        private readonly Config $navigation,
        private readonly Settings $settings,
        private readonly CategoryTree $tree,
        private readonly FacetCounts $facetCounts,
        private readonly Http $request
    ) {
    }

    public function afterPrepareProductCollection(Layer $subject, Layer $result, $collection): Layer
    {
        $routes = ['catalog_category_view', 'catalogsearch_result_index'];
        if (
            $collection instanceof Collection
            && $this->navigation->isEnabled()
            && $this->settings->usesIndexedTree()
            && in_array($this->request->getFullActionName(), $routes, true)
        ) {
            $category = $subject->getCurrentCategory();
            if ($category->getDisplayMode() !== Category::DM_PAGE) {
                $this->tree->attach($collection, $category, $this->request->getParam(CategoryScope::FIELD));
            }
        }
        return $result;
    }

    public function aroundSearch(SearchInterface $subject, callable $proceed, SearchCriteriaInterface $criteria)
    {
        $previous = $this->active;
        $previousRequest = $this->activeRequest;
        $this->active = null;
        $this->activeRequest = $criteria->getRequestName();
        try {
            $groups = $criteria->getFilterGroups();
            foreach ($groups as $index => $group) {
                $filters = $group->getFilters();
                $changed = false;
                foreach ($filters as $filterIndex => $filter) {
                    $value = $filter->getValue();
                    if ($filter->getField() === CategoryScope::FIELD && $value instanceof CategoryScope) {
                        $this->active = $value;
                        unset($filters[$filterIndex]);
                        $changed = true;
                    }
                }
                if ($changed && $filters !== []) {
                    $groups[$index] = (clone $group)->setFilters(array_values($filters));
                } elseif ($changed) {
                    unset($groups[$index]);
                }
            }
            return $proceed($this->active ? (clone $criteria)->setFilterGroups(array_values($groups)) : $criteria);
        } finally {
            $this->active = $previous;
            $this->activeRequest = $previousRequest;
        }
    }

    public function afterBuildQuery(Mapper $subject, array $result, RequestInterface $request): array
    {
        if ($this->active && $request->getName() === $this->activeRequest) {
            $result['body'] = $this->active->build(
                $result['body'],
                $this->facetCounts->requestedBucket($request->getName()) === null
            );
        }
        return $result;
    }

    public function beforeBuild(Builder $subject, RequestInterface $request, array $response): void
    {
        if ($this->active && $request->getName() === $this->activeRequest) {
            $this->active->receive($response);
        }
    }
}
