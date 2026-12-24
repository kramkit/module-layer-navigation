<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\Content;

use KramKit\LayerNavigation\Model\FriendlyUrl\Settings as Friendly;
use Magento\Catalog\Model\Layer\Resolver;
use Magento\Framework\App\Request\Http;
use Magento\Store\Model\StoreManagerInterface;

final class LinkPolicy
{
    public function __construct(
        private readonly Settings $settings,
        private readonly Friendly $friendly,
        private readonly ListingState $state,
        private readonly Resolver $layers,
        private readonly Http $request,
        private readonly StoreManagerInterface $stores
    ) {
    }

    public function nofollow(string $code, string $url): bool
    {
        $policy = $this->settings->linkMode($code);
        if (is_bool($policy) || $url === '') {
            return (bool) $policy;
        }
        $parts = parse_url(html_entity_decode($url, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        if (!is_array($parts)) {
            return true;
        }
        parse_str($parts['query'] ?? '', $query);
        $path = $parts['path'] ?? '';
        $segments = $this->friendly->codec(path: $path)?->parse($path);
        $value = $segments['filters'][$code] ?? $query[$code] ?? '';
        $layer = $this->layers->get();
        $applied = $this->state->applied($layer);
        unset($applied[$code]);
        if (is_string($value) && $value !== '') {
            $applied[$code] = explode(',', $value);
        }
        $landing = $this->request->getFullActionName() === 'catalog_category_view'
            ? Composition::landing(
                $this->settings->get('landings'),
                (int) $layer->getCurrentCategory()->getId(),
                $applied,
                (int) $this->stores->getStore()->getId()
            ) : [];
        return self::restricted($this->settings->get('seo'), $landing, $applied);
    }

    public static function restricted(array $seo, array $landing, array $applied): bool
    {
        $robots = Composition::robots($seo, $landing, $applied, 1) ?? '';
        return str_contains($robots, 'NOINDEX') || str_contains($robots, 'NOFOLLOW');
    }
}
