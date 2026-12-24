<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Block\Presentation;

use KramKit\LayerNavigation\Model\Presentation\CategoryTree;
use KramKit\LayerNavigation\Model\Presentation\Settings;
use Magento\Catalog\Model\Layer\Resolver;
use Magento\CatalogSearch\Model\ResourceModel\Fulltext\Collection;
use Magento\Framework\View\Element\Template;

class CategoryCounts extends Template
{
    public function __construct(
        Template\Context $context,
        private readonly Resolver $layerResolver,
        private readonly Settings $settings,
        private readonly CategoryTree $tree,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    public function counts(): array
    {
        if (!$this->settings->usesIndexedTree() || !$this->settings->flag('category_tree/counts')) {
            return [];
        }
        $collection = $this->layerResolver->get()->getProductCollection();
        return $collection instanceof Collection ? $this->tree->scope($collection)?->counts ?? [] : [];
    }
}
