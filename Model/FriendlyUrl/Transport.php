<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\FriendlyUrl;

use Magento\Framework\App\Request\Http;
use Magento\Framework\UrlInterface;

final class Transport
{
    public function __construct(
        private readonly Settings $settings,
        private readonly Filters $filters,
        private readonly Conflicts $conflicts,
        private readonly Http $request,
        private readonly UrlInterface $url
    ) {
    }

    public function convert(string $native, ?string $changed = null, bool $clear = false): string
    {
        if ($this->request->getFullActionName() !== 'catalog_category_view') {
            return $native;
        }
        $codec = $this->settings->codec();
        $base = $this->request->getAlias(UrlInterface::REWRITE_REQUEST_PATH_ALIAS);
        if ($codec === null || !is_string($base) || !$codec->accepts($base)) {
            return $native;
        }
        $original = $this->request->getAlias(Router::ORIGINAL);
        $originalFilters = !$clear && is_string($original) ? ($codec->parse($original)['filters'] ?? []) : [];
        if ($changed !== null) {
            unset($originalFilters[$changed]);
        }
        $parts = parse_url(html_entity_decode($native, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        if (
            !is_array($parts) || !isset($parts['path']) || isset($parts['fragment'])
            || (!str_ends_with(rawurldecode($parts['path']), '/' . rawurldecode($base))
                && (!is_string($original) || !str_ends_with(rawurldecode($parts['path']), rawurldecode($original))))
        ) {
            return $native;
        }
        parse_str($parts['query'] ?? '', $query);
        return $this->url($codec, $base, $query + $originalFilters) ?? $native;
    }

    public function url(Codec $codec, string $base, array $query, bool $requireConversion = false): ?string
    {
        $normal = $this->route($codec, $base, $query);
        if ($normal['path'] === $base && $requireConversion) {
            return null;
        }
        return $this->url->getUrl('', ['_direct' => $normal['path'], '_query' => $normal['query']]);
    }

    public function route(Codec $codec, string $base, array $query): array
    {
        $normal = $codec->build($base, $query);
        $unsupported = [];
        foreach (array_diff_key($query, $normal['query']) as $code => $values) {
            if (!$this->filters->valid($code, (string) $values)) {
                $unsupported[$code] = $values;
            }
        }
        if ($unsupported !== []) {
            $normal = $codec->build($base, array_diff_key($query, $unsupported));
            $normal['query'] += $unsupported;
        }
        if ($this->conflicts->exists($codec, $base, $normal['path'])) {
            return ['path' => $base, 'query' => $query];
        }
        return $normal;
    }
}
