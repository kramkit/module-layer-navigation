<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Block\Presentation;

use KramKit\LayerNavigation\Model\Presentation\Hierarchy;
use KramKit\LayerNavigation\Model\Presentation\Settings;
use KramKit\LayerNavigation\Model\Presentation\CategoryScope;
use KramKit\LayerNavigation\Model\Presentation\CategoryTree;
use KramKit\LayerNavigation\Model\Facet\ListingUrl;
use Magento\Catalog\Model\Category;
use Magento\Catalog\Model\Layer\Resolver;
use Magento\Catalog\Model\Product;
use Magento\CatalogSearch\Model\ResourceModel\Fulltext\Collection;
use Magento\Framework\DataObject\IdentityInterface;
use Magento\Framework\View\Element\Template;

class Categories extends Template implements IdentityInterface
{
    private ?array $sections = null;

    public function __construct(
        Template\Context $context,
        private readonly Resolver $layerResolver,
        private readonly Settings $settings,
        private readonly Hierarchy $hierarchy,
        private readonly CategoryTree $categoryTree,
        private readonly ListingUrl $listingUrl,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    // phpcs:ignore PSR2.Methods.MethodDeclaration.Underscore -- Magento layout hook.
    protected function _prepareLayout()
    {
        if ($this->settings->flag('category_tree/before_filters')) {
            $this->getLayout()->reorderChild(
                'content',
                $this->getNameInLayout(),
                'kramkit.presentation.filters',
                false
            );
        }
        return parent::_prepareLayout();
    }

    public function sections(): array
    {
        if ($this->sections !== null) {
            return $this->sections;
        }
        $view = $this->settings->categoryView();
        $enabled = $this->settings->flag('category_tree/enabled');
        $this->sections = [
            'tree' => [], 'links' => [], 'view' => $view, 'current' => null, 'path' => [], 'scope' => null,
        ];
        if (!$enabled && $view === 'off') {
            return $this->sections;
        }
        $store = $this->_storeManager->getStore();
        $storeId = (int) $store->getId();
        $root = $this->hierarchy->root((int) $store->getRootCategoryId(), $storeId);
        if (!$root) {
            return $this->sections;
        }
        $current = $this->layerResolver->get()->getCurrentCategory();
        $path = array_map('intval', $current->getPathIds());
        if (!in_array((int) $root->getId(), $path, true)) {
            $current = $root;
            $path = array_map('intval', $root->getPathIds());
        }
        $this->sections['current'] = (int) $current->getId();
        $this->sections['path'] = $path;
        if ($enabled) {
            $this->sections['tree'] = $this->categoryTree->items($current);
            if ($this->settings->usesIndexedTree()) {
                $collection = $this->layerResolver->get()->getProductCollection();
                if ($collection instanceof Collection) {
                    $this->sections['scope'] = $this->categoryTree->scope($collection);
                }
            }
        }
        if ($view !== 'off') {
            $this->sections['links'] = $this->hierarchy->children($current, $storeId, 1, [], $view === 'images');
        }
        return $this->sections;
    }

    public function settings(): Settings
    {
        return $this->settings;
    }

    public function selectionUrl(array $ids): string
    {
        sort($ids, SORT_NUMERIC);
        return $this->listingUrl->refinement([CategoryScope::FIELD => $ids !== [] ? implode(',', $ids) : null]);
    }

    public function getIdentities(): array
    {
        $sections = $this->sections();
        if ($sections['path'] === []) {
            return [];
        }
        $tags = [Category::CACHE_TAG];
        foreach ($sections['path'] as $id) {
            $tags[] = Product::CACHE_PRODUCT_CATEGORY_TAG . '_' . $id;
        }
        $this->collectIdentities($tags, array_merge($sections['tree'], $sections['links']));
        return array_values(array_unique($tags));
    }

    private function collectIdentities(array &$tags, array $items): void
    {
        foreach ($items as $item) {
            $tags[] = Category::CACHE_TAG . '_' . $item['id'];
            $tags[] = Product::CACHE_PRODUCT_CATEGORY_TAG . '_' . $item['id'];
            $this->collectIdentities($tags, $item['children']);
        }
    }
}
