<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Plugin\FriendlyUrl;

use KramKit\LayerNavigation\Model\AllProducts\Config as AllProducts;
use KramKit\LayerNavigation\Model\Content\ListingLinks;
use KramKit\LayerNavigation\Model\FriendlyUrl\Settings;
use KramKit\LayerNavigation\Model\FriendlyUrl\Syntax;
use Magento\Store\Api\Data\StoreInterface;
use Magento\UrlRewrite\Model\StoreSwitcher\RewriteUrl;
use Magento\UrlRewrite\Model\UrlFinderInterface;

final class StoreSwitch
{
    public function __construct(
        private readonly Settings $settings,
        private readonly UrlFinderInterface $rewrites,
        private readonly AllProducts $allProducts
    ) {
    }

    public function aroundSwitch(
        RewriteUrl $subject,
        callable $proceed,
        StoreInterface $from,
        StoreInterface $target,
        string $redirectUrl
    ): string {
        $codec = $this->settings->codec((int) $from->getId());
        $parts = parse_url($redirectUrl);
        if ($codec === null || !is_array($parts) || !isset($parts['path'], $parts['host'])) {
            return $proceed($from, $target, $redirectUrl);
        }
        $parsed = null;
        foreach ([$target, $from] as $store) {
            $base = parse_url($store->getBaseUrl());
            $prefix = rtrim($base['path'] ?? '/', '/') . '/';
            if (($base['host'] ?? '') === $parts['host'] && str_starts_with($parts['path'], $prefix)) {
                $parsed = $codec->parse(substr($parts['path'], strlen($prefix)));
                if ($parsed !== null) {
                    break;
                }
            }
        }
        if ($parsed === null) {
            return $proceed($from, $target, $redirectUrl);
        }

        $path = $this->mapped($parsed['base'], (int) $from->getId(), (int) $target->getId());
        if ($path === null) {
            return $target->getBaseUrl();
        }
        parse_str($parts['query'] ?? '', $query);
        return ListingLinks::target(rtrim($target->getBaseUrl(), '/') . '/' . $path, $parsed['filters'] + $query);
    }

    private function mapped(string $base, int $from, int $target): ?string
    {
        $source = $this->rewrites->findOneByData(['request_path' => $base, 'store_id' => $from]);
        if ($source === null && $base === $this->allProducts->route($from)) {
            return $this->allProducts->route($target);
        }
        if ($source === null || $source->getEntityType() !== 'category' || (int) $source->getRedirectType() !== 0) {
            return null;
        }
        $rewrite = $this->rewrites->findOneByData([
            'target_path' => $source->getTargetPath(), 'store_id' => $target, 'redirect_type' => 0,
        ]);
        $path = $rewrite?->getRequestPath();
        return is_string($path) && Syntax::base($path) ? $path : null;
    }
}
