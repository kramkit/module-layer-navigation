<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Observer\Brand;

use KramKit\LayerNavigation\Model\Brand\Catalog;
use KramKit\LayerNavigation\Model\Brand\Context;
use Magento\Catalog\Helper\Data;
use Magento\Catalog\Model\Category;
use Magento\Catalog\Model\ResourceModel\Category as CategoryResource;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Store\Model\StoreManagerInterface;

final class CategoryView implements ObserverInterface
{
    public function __construct(
        private readonly Context $brandContext,
        private readonly Catalog $catalog,
        private readonly StoreManagerInterface $stores
    ) {
    }

    public function execute(Observer $observer): void
    {
        $brand = $this->brandContext->brand();
        $category = $observer->getEvent()->getCategory();
        if (!$brand || !$category instanceof Category || !$this->isRoot($category)) {
            return;
        }
        $category->setIsAnchor(true);
        $category->setDisplayMode(Category::DM_PRODUCT);
        $category->setName($brand['label']);
        $category->setMetaTitle($brand['meta_title']);
        $category->setMetaDescription($brand['meta_description']);
        $category->setMetaKeywords($brand['meta_keywords']);
        $category->setUrl($brand['url']);
    }

    public function afterGetBreadcrumbPath(Data $subject, array $path): array
    {
        $brand = $this->brandContext->brand();
        if (!$brand) {
            return $path;
        }
        return [
            'brands' => ['label' => __('Brands'), 'link' => $this->catalog->directoryUrl()],
            'brand' => ['label' => $brand['label'], 'link' => ''],
        ];
    }

    public function afterIsInRootCategoryList(CategoryResource $subject, bool $allowed, Category $category): bool
    {
        return $allowed || ($this->brandContext->brand() !== null && $this->isRoot($category));
    }

    private function isRoot(Category $category): bool
    {
        $root = (int) $this->stores->getStore()->getRootCategoryId();
        return $root > 1 && $root === (int) $category->getId();
    }
}
