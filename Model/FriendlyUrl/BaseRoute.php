<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\FriendlyUrl;

use KramKit\LayerNavigation\Model\AllProducts\Config as AllProducts;
use KramKit\LayerNavigation\Model\Brand\Catalog as BrandCatalog;
use KramKit\LayerNavigation\Model\Brand\Settings as BrandSettings;
use Magento\Store\Model\StoreManagerInterface;
use Magento\UrlRewrite\Model\UrlFinderInterface;

final class BaseRoute
{
    public function __construct(
        private readonly UrlFinderInterface $rewrites,
        private readonly StoreManagerInterface $stores,
        private readonly AllProducts $allProducts,
        private readonly BrandSettings $brandSettings,
        private readonly BrandCatalog $brands
    ) {
    }

    public function exists(string $base): bool
    {
        $store = $this->stores->getStore();
        $rewrite = $this->rewrites->findOneByData(['request_path' => $base, 'store_id' => (int) $store->getId()]);
        if ($rewrite !== null) {
            return $rewrite->getEntityType() === 'category' && (int) $rewrite->getRedirectType() === 0
                && preg_match('~^catalog/category/view/id/[1-9][0-9]*$~D', (string) $rewrite->getTargetPath()) === 1;
        }
        if ((int) $store->getRootCategoryId() <= 1) {
            return false;
        }
        if ($base === $this->allProducts->route((int) $store->getId())) {
            return true;
        }
        $slug = $this->brandSettings->landingSlug($base);
        return $slug !== null && $this->brands->routeBrand($slug) !== null;
    }
}
