<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\Presentation;

use Magento\Catalog\Api\CategoryRepositoryInterface;
use Magento\Catalog\Model\Category;
use Magento\Catalog\Model\ResourceModel\Category\CollectionFactory;
use Magento\Framework\Exception\NoSuchEntityException;

final class Hierarchy
{
    public function __construct(
        private readonly CategoryRepositoryInterface $categories,
        private readonly CollectionFactory $collections
    ) {
    }

    public function root(int $rootId, int $storeId): ?Category
    {
        try {
            $root = $this->categories->get($rootId, $storeId);
            return $root instanceof Category && $root->getIsActive() ? $root : null;
        } catch (NoSuchEntityException) {
            return null;
        }
    }

    /** @return list<array{id:int, label:string, href:string, image:string, children:array}> */
    public function children(Category $anchor, int $storeId, int $depth, array $excluded, bool $images): array
    {
        $attributes = $images ? ['name', 'is_active', 'image', 'thumbnail'] : ['name', 'is_active'];
        $collection = $this->collections->create()->setStoreId($storeId)
            ->addAttributeToSelect($attributes)
            ->addPathsFilter($anchor->getPath() . '/')
            ->addAttributeToFilter('level', ['lteq' => (int) $anchor->getLevel() + $depth])
            ->addIsActiveFilter()
            ->addAttributeToSort('position', 'ASC')
            ->addAttributeToSort('entity_id', 'ASC')
            ->addUrlRewriteToResult();
        $parents = [];
        $excludedIds = array_fill_keys($excluded, true);
        foreach ($collection as $node) {
            if (!isset($excludedIds[(int) $node->getId()])) {
                $parents[(int) $node->getParentId()][] = $node;
            }
        }
        return isset($excludedIds[(int) $anchor->getId()])
            ? [] : $this->branch($parents, (int) $anchor->getId(), $images);
    }

    public function item(Category $category, bool $images, array $children): array
    {
        return [
            'id' => (int) $category->getId(),
            'label' => (string) $category->getName(),
            'href' => (string) $category->getUrl(),
            'image' => $images ? (string) ($category->getImageUrl('thumbnail') ?: $category->getImageUrl()) : '',
            'children' => $children,
        ];
    }

    private function branch(array $parents, int $id, bool $images): array
    {
        $branch = [];
        foreach ($parents[$id] ?? [] as $category) {
            $branch[] = $this->item($category, $images, $this->branch($parents, (int) $category->getId(), $images));
        }
        return $branch;
    }
}
