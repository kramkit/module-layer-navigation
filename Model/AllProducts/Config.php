<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\AllProducts;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;

final class Config
{
    public const DEFAULT_ROUTE = 'all-products';
    private const PATH = 'kramkit_navigation/all_products/';
    private const RESERVED_ROUTES = ['admin', 'errors', 'graphql', 'media', 'pub', 'rest', 'setup', 'soap', 'static'];

    public function __construct(private readonly ScopeConfigInterface $scope)
    {
    }

    public function route(int $storeId): ?string
    {
        if (
            !$this->scope->isSetFlag(self::PATH . 'enabled', ScopeInterface::SCOPE_STORE, $storeId)
            || !$this->scope->isSetFlag('kramkit_navigation/general/enabled', ScopeInterface::SCOPE_STORE, $storeId)
        ) {
            return null;
        }

        $route = trim((string) $this->scope->getValue(self::PATH . 'route_key', ScopeInterface::SCOPE_STORE, $storeId));
        $route = $route === '' ? self::DEFAULT_ROUTE : $route;

        if (!self::isRouteKey($route)) {
            return null;
        }
        $suffix = (string) $this->scope->getValue(self::PATH . 'url_suffix', ScopeInterface::SCOPE_STORE, $storeId);
        return $route . RouteSuffix::normalize($suffix);
    }

    public static function isRouteKey(string $route): bool
    {
        return strlen($route) <= 80
            && preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $route) === 1
            && !in_array($route, self::RESERVED_ROUTES, true);
    }
}
