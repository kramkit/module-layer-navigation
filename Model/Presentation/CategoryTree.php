<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\Presentation;

use KramKit\LayerNavigation\Model\RequestResetInterface;
use Magento\Catalog\Model\Category;
use Magento\CatalogSearch\Model\ResourceModel\Fulltext\Collection;
use Magento\Store\Model\StoreManagerInterface;

final class CategoryTree implements RequestResetInterface
{
    private array $trees = [];
    private \WeakMap $scopes;

    public function __construct(
        private readonly Settings $settings,
        private readonly Hierarchy $hierarchy,
        private readonly StoreManagerInterface $stores
    ) {
        $this->scopes = new \WeakMap();
    }

    public function items(Category $current): array
    {
        $store = $this->stores->getStore();
        $storeId = (int) $store->getId();
        $key = $storeId . ':' . $current->getId();
        if (isset($this->trees[$key])) {
            return $this->trees[$key];
        }
        $root = $this->hierarchy->root((int) $store->getRootCategoryId(), $storeId);
        $excluded = $this->settings->excludedIds();
        if (!$root || in_array((int) $root->getId(), $excluded, true)) {
            return $this->trees[$key] = [];
        }
        $anchor = $this->settings->categoryAnchor();
        $base = $anchor === 'root' || !$this->isInRoot($root, $current) ? $root : $current;
        if (array_intersect($excluded, array_map('intval', $base->getPathIds())) !== []) {
            return $this->trees[$key] = [];
        }
        $thumbnails = $this->settings->flag('category_tree/thumbnails');
        $items = $this->hierarchy->children($base, $storeId, $this->settings->depth(), $excluded, $thumbnails);
        if ($anchor !== 'children' && (int) $base->getId() !== (int) $root->getId()) {
            $items = [$this->hierarchy->item($base, $thumbnails, $items)];
        }
        return $this->trees[$key] = $items;
    }

    public function attach(Collection $collection, Category $current, mixed $value): void
    {
        if (isset($this->scopes[$collection])) {
            return;
        }
        $ids = self::ids($this->items($current));
        if ($ids === []) {
            return;
        }
        $selected = $this->settings->categoryMode() === 'multi' ? CategoryScope::selected($value, $ids) : [];
        $limit = $this->settings->categoryCountLimit();
        $counted = $this->settings->flag('category_tree/counts') ? array_slice($ids, 0, $limit) : [];
        $scope = new CategoryScope($selected, $counted, $counted !== [] && count($ids) > $limit);
        $this->scopes[$collection] = $scope;
        $collection->addFieldToFilter(CategoryScope::FIELD, $scope);
    }

    public function scope(Collection $collection): ?CategoryScope
    {
        return $this->scopes[$collection] ?? null;
    }

    public static function ids(array $nodes): array
    {
        $ids = [];
        foreach ($nodes as $node) {
            $ids[] = $node['id'];
            array_push($ids, ...self::ids($node['children']));
        }
        return $ids;
    }

    private function isInRoot(Category $root, Category $current): bool
    {
        $path = array_map('intval', $current->getPathIds());
        return $current->getIsActive() && in_array((int) $root->getId(), $path, true);
    }

    // phpcs:ignore PSR2.Methods.MethodDeclaration.Underscore -- Magento defines the request reset method.
    public function _resetState(): void
    {
        $this->trees = [];
        $this->scopes = new \WeakMap();
    }
}
