<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\AllProducts;

use Magento\Cms\Api\GetPageByIdentifierInterface;
use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Config\Value;
use Magento\Framework\App\Route\ConfigInterface;
use Magento\Framework\Data\Collection\AbstractDb;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Model\Context;
use Magento\Framework\Model\ResourceModel\AbstractResource;
use Magento\Framework\Registry;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\StoreManagerInterface;
use Magento\UrlRewrite\Model\UrlFinderInterface;

class RouteBackend extends Value
{
    public function __construct(
        Context $context,
        Registry $registry,
        ScopeConfigInterface $config,
        TypeListInterface $cacheTypeList,
        private readonly StoreManagerInterface $stores,
        private readonly GetPageByIdentifierInterface $pages,
        private readonly ConfigInterface $routes,
        private readonly UrlFinderInterface $rewrites,
        ?AbstractResource $resource = null,
        ?AbstractDb $resourceCollection = null,
        array $data = []
    ) {
        parent::__construct($context, $registry, $config, $cacheTypeList, $resource, $resourceCollection, $data);
    }

    public function beforeSave(): static
    {
        $path = (string) $this->getPath();
        $key = basename($path);
        $brand = str_contains($path, '/brands/');
        $segmentField = $brand ? 'route_prefix' : 'route_key';
        $default = $brand ? 'brands' : Config::DEFAULT_ROUTE;
        $value = trim((string) $this->getValue());
        if ($key === 'url_suffix' && !RouteSuffix::valid($value)) {
            throw new LocalizedException(__('Use no URL suffix, .html, or .htm.'));
        }
        if ($key === $segmentField) {
            $value = $value !== '' ? $value : $default;
            $this->validateSegment($value);
        }
        foreach ($this->stores->getStores() as $store) {
            $id = (int) $store->getId();
            if (
                ($this->getScope() === 'stores' && $id !== (int) $this->getScopeId())
                || ($this->getScope() === 'websites' && (int) $store->getWebsiteId() !== (int) $this->getScopeId())
            ) {
                continue;
            }
            if ($key === 'directory_page') {
                if ($value !== '' && !$this->activePage($value, $id)) {
                    throw new LocalizedException(__('Choose an active CMS page for each affected store view.'));
                }
                continue;
            }
            $route = ($key === $segmentField ? $value : $this->setting($brand, $segmentField, $id)) ?: $default;
            $suffix = $key === 'url_suffix'
                ? $value
                : RouteSuffix::normalize($this->setting($brand, 'url_suffix', $id));
            $otherRoute = $brand
                ? ($this->setting(false, 'route_key', $id) ?: Config::DEFAULT_ROUTE)
                : ($this->setting(true, 'route_prefix', $id) ?: 'brands');
            $this->validateSegment($route);
            if ($route === $otherRoute) {
                throw new LocalizedException(__('The URL segment "%1" is already in use.', $route));
            }
            foreach (array_unique([$route, $route . $suffix]) as $candidate) {
                if (
                    $this->activePage($candidate, $id)
                    || $this->rewrites->findOneByData(['request_path' => $candidate, 'store_id' => $id])
                ) {
                    throw new LocalizedException(__('The URL "%1" is already in use.', $candidate));
                }
            }
        }
        $this->setValue($value);
        return parent::beforeSave();
    }

    private function validateSegment(string $segment): void
    {
        if (!Config::isRouteKey($segment) || $this->routes->getModulesByFrontName($segment, 'frontend')) {
            throw new LocalizedException(
                __('Choose an unused URL segment with lowercase letters, digits and hyphens.')
            );
        }
    }

    private function setting(bool $brand, string $field, int $storeId): string
    {
        $group = $brand ? 'brands' : 'allproducts';
        $config = $brand ? 'brands' : 'all_products';
        $key = 'kramkit_navigation/' . $config . '/' . $field;
        $value = $this->getGroups()[$group]['fields'][$field]['value']
            ?? $this->_config->getValue($key, ScopeInterface::SCOPE_STORE, $storeId);
        return trim((string) $value);
    }

    private function activePage(string $path, int $storeId): bool
    {
        try {
            return (bool) $this->pages->execute($path, $storeId)->isActive();
        } catch (NoSuchEntityException) {
            return false;
        }
    }
}
