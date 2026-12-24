<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\AllProducts;

use Magento\Catalog\Helper\Data;
use Magento\Catalog\Model\Category;
use Magento\Catalog\Model\ResourceModel\Category as CategoryResource;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Framework\UrlInterface;
use Magento\Store\Model\StoreManagerInterface;

final class CategoryView implements ObserverInterface
{
    public function __construct(
        private readonly Http $request,
        private readonly UrlInterface $url,
        private readonly StoreManagerInterface $stores
    ) {
    }

    public function execute(Observer $observer): void
    {
        $route = $this->request->getAlias(Router::ROUTE_ALIAS);
        $category = $observer->getEvent()->getCategory();
        if ($route === null || !$category instanceof Category || !$this->isCurrentStoreRoot($category)) {
            return;
        }

        // The native controller uses these request-local values for its layout and category layer.
        $category->setIsAnchor(true);
        $category->setDisplayMode(Category::DM_PRODUCT);
        $category->setName((string) __('All Products'));
        $category->setMetaTitle((string) __('All Products'));
        $category->setUrl($this->url->getUrl('', ['_direct' => $route]));
    }

    public function afterGetBreadcrumbPath(Data $subject, array $path): array
    {
        if ($this->request->getAlias(Router::ROUTE_ALIAS) === null) {
            return $path;
        }

        return ['all_products' => ['label' => __('All Products'), 'link' => '']];
    }

    public function afterIsInRootCategoryList(CategoryResource $subject, bool $allowed, Category $category): bool
    {
        // Magento's usual ancestry check excludes the root itself.
        return $allowed || ($this->request->getAlias(Router::ROUTE_ALIAS) !== null
            && $this->isCurrentStoreRoot($category));
    }

    private function isCurrentStoreRoot(Category $category): bool
    {
        $rootId = (int) $this->stores->getStore()->getRootCategoryId();

        return $rootId > 1 && (int) $category->getId() === $rootId;
    }
}
