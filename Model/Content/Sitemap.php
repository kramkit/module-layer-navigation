<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\Content;

use KramKit\LayerNavigation\Model\FriendlyUrl\Filters;
use KramKit\LayerNavigation\Model\FriendlyUrl\Settings as FriendlySettings;
use KramKit\LayerNavigation\Model\FriendlyUrl\Transport;
use Magento\Catalog\Api\CategoryRepositoryInterface;
use Magento\Catalog\Model\Category;
use Magento\Catalog\Model\Product\Visibility;
use Magento\CatalogSearch\Model\Layer\Category\ItemCollectionProvider;
use Magento\CatalogSearch\Model\ResourceModel\Fulltext\Collection;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Sitemap\Model\ItemProvider\ItemProviderInterface;
use Magento\Sitemap\Model\ResourceModel\Catalog\Category as SitemapCategories;
use Magento\Sitemap\Model\SitemapItem;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\StoreManagerInterface;
use Magento\UrlRewrite\Model\UrlFinderInterface;
use Magento\UrlRewrite\Service\V1\Data\UrlRewrite;

final class Sitemap implements ItemProviderInterface
{
    public const SEARCH_MARKER = 'kramkit_sitemap.variant_check';

    public function __construct(
        private readonly ScopeConfigInterface $scope,
        private readonly Settings $settings,
        private readonly SitemapCategories $categories,
        private readonly CategoryRepositoryInterface $categoryRepository,
        private readonly ItemCollectionProvider $collections,
        private readonly Visibility $visibility,
        private readonly Filters $filters,
        private readonly FriendlySettings $friendly,
        private readonly Transport $transport,
        private readonly StoreManagerInterface $stores,
        private readonly UrlFinderInterface $rewrites
    ) {
    }

    public function getItems($storeId): array
    {
        $storeId = (int) $storeId;
        if (
            !$this->scope->isSetFlag('kramkit_navigation/general/enabled', ScopeInterface::SCOPE_STORE, $storeId)
            || !$this->scope->isSetFlag(Rules::PATH . 'enabled', ScopeInterface::SCOPE_STORE, $storeId)
        ) {
            return [];
        }
        $records = $this->settings->get('landings', $storeId);
        $targets = array_filter($records, static fn (array $rule): bool => $rule['sitemap'] ?? false);
        if ($targets === []) {
            return [];
        }
        $seo = $this->settings->get('seo', $storeId);
        $previous = (int) $this->stores->getStore()->getId();
        $this->stores->setCurrentStore($storeId);
        try {
            $categories = $this->categories->getCollection($storeId) ?: [];
            $items = [];
            foreach ($targets as $rule) {
                foreach (Composition::categories($rule) as $id) {
                    if (!isset($categories[$id])) {
                        continue;
                    }
                    $url = $this->landingUrl($records, $rule, $seo, $id, (string) $categories[$id]->getUrl(), $storeId);
                    if ($url !== null) {
                        $items[$url] = new SitemapItem($url, '0.5', 'weekly');
                    }
                }
            }
            return array_values($items);
        } finally {
            $this->stores->setCurrentStore($previous);
        }
    }

    private function landingUrl(
        array $records,
        array $rule,
        array $seo,
        int $id,
        string $path,
        int $storeId
    ): ?string {
        $conditions = $rule['conditions'] ?? [];
        if (
            $conditions === [] || Composition::landing($records, $id, $conditions, $storeId) !== $rule
            || !$this->indexable($rule, $seo, $conditions, $storeId)
        ) {
            return null;
        }
        try {
            $category = $this->categoryRepository->get($id, $storeId);
        } catch (NoSuchEntityException) {
            return null;
        }
        if (
            ($category->getDisplayMode() === Category::DM_PAGE && !Composition::mixedDisplay($rule))
            || !$category->getIsAnchor()
            || !$this->hasProducts($category, $conditions, $storeId)
        ) {
            return null;
        }
        $filters = ListingLinks::filters($conditions);
        $native = ListingLinks::target($path, $filters);
        $codec = $this->friendly->codec($storeId);
        $route = $codec === null
            ? ['path' => $path, 'query' => $filters]
            : $this->transport->route($codec, $path, $filters);
        $generated = ListingLinks::target($route['path'], $route['query']);
        if (!isset($rule['canonical_path'])) {
            return $generated;
        }
        $explicit = ListingLinks::relative($rule['canonical_path']);
        if (
            $explicit === null || ($explicit !== ListingLinks::relative($generated)
                && $explicit !== ListingLinks::relative($native)
                && !$this->matchesRewrite($explicit, $id, $storeId, $filters))
        ) {
            return null;
        }
        return $rule['canonical_path'];
    }

    private function matchesRewrite(array $explicit, int $categoryId, int $storeId, array $filters): bool
    {
        ksort($filters);
        if ($explicit['query'] !== $filters) {
            return false;
        }
        $rewrite = $this->rewrites->findOneByData([
            UrlRewrite::REQUEST_PATH => $explicit['path'],
            UrlRewrite::STORE_ID => $storeId,
        ]);
        return $rewrite !== null && !(int) $rewrite->getRedirectType()
            && trim((string) $rewrite->getTargetPath(), '/') === 'catalog/category/view/id/' . $categoryId;
    }

    private function indexable(array $rule, array $seo, array $conditions, int $storeId): bool
    {
        $canonical = ListingLinks::canonicalMode($seo, $rule, ListingLinks::CATEGORY);
        $fullFilters = ListingLinks::filters($conditions);
        $matches = isset($rule['canonical_path']) || in_array($canonical, ['current', 'first'], true)
            || ($canonical === 'first_value' && $fullFilters === ListingLinks::filters($conditions, true));
        if (!$matches) {
            return false;
        }
        $robots = Composition::robots($seo, $rule, $conditions, 1)
            ?? $this->scope->getValue(
                'design/search_engine_robots/default_robots',
                ScopeInterface::SCOPE_STORE,
                $storeId
            );
        return !str_contains((string) $robots, 'NOINDEX');
    }

    private function hasProducts(Category $category, array $conditions, int $storeId): bool
    {
        foreach ($conditions as $code => $ids) {
            if (!$this->filters->valid($code, implode(',', $ids))) {
                return false;
            }
        }

        $collection = $this->collections->getCollection($category);
        if (!$collection instanceof Collection) {
            return false;
        }
        $collection->addStoreFilter($storeId);
        $collection->setVisibility($this->visibility->getVisibleInCatalogIds());
        $collection->setPageSize(1);
        $collection->addFieldToFilter(self::SEARCH_MARKER, (string) $storeId);
        foreach ($conditions as $code => $ids) {
            $collection->addFieldToFilter($code, count($ids) === 1 ? reset($ids) : $ids);
        }
        return $collection->getSize() > 0;
    }
}
