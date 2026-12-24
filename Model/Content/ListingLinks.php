<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\Content;

final class ListingLinks
{
    public const CATEGORY = 'category';
    public const BRAND = 'brand';
    public const ALL_PRODUCTS = 'all_products';
    public const CONTEXTS = [self::CATEGORY, self::BRAND, self::ALL_PRODUCTS];

    public static function target(string $base, array $query): string
    {
        $base = preg_split('/[?#]/', $base, 2)[0];
        ksort($query);
        return $query === [] ? $base : $base . '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
    }

    /** @return array{path: string, query: array<string, string>}|null */
    public static function relative(string $value): ?array
    {
        if ($value === '' || strlen($value) > 2048 || str_contains($value, '//')) {
            return null;
        }
        [$path, $rawQuery] = array_pad(explode('?', ltrim($value, '/'), 2), 2, '');
        foreach (explode('/', rtrim($path, '/')) as $segment) {
            if (
                !preg_match('/^(?:[a-zA-Z0-9_.~+,-]|%[0-9a-fA-F]{2}|[^\x00-\x7f])+$/uD', $segment)
                || !preg_match('/^[\p{L}\p{M}\p{N}_~+,-]+(?:\.[\p{L}\p{M}\p{N}_~+,-]+)*$/uD', rawurldecode($segment))
            ) {
                return null;
            }
        }
        $query = [];
        foreach ($rawQuery === '' ? [] : explode('&', $rawQuery) as $pair) {
            [$key, $parameter] = array_pad(explode('=', $pair, 2), 2, '');
            $parameter = rawurldecode($parameter);
            if (
                !preg_match('/^[a-zA-Z][a-zA-Z0-9_]*$/D', $key)
                || !preg_match('/^[a-zA-Z0-9_.,-]+$/D', $parameter)
                || isset($query[$key])
            ) {
                return null;
            }
            $query[$key] = $parameter;
        }
        $path = implode('/', array_map(
            static fn (string $segment): string => strtr(
                rawurlencode(rawurldecode($segment)),
                ['%2B' => '+', '%2C' => ',']
            ),
            explode('/', $path)
        ));
        ksort($query);
        return ['path' => $path, 'query' => $query];
    }

    public static function filters(array $applied, bool $firstValue = false): array
    {
        $query = [];
        foreach ($applied as $code => $values) {
            if (!preg_match('/^[a-zA-Z][a-zA-Z0-9_]*$/D', $code)) {
                continue;
            }
            natcasesort($values);
            $query[$code] = implode(',', $firstValue ? array_slice($values, 0, 1) : $values);
        }
        return $query;
    }

    public static function canonicalMode(array $seo, array $landing, string $context): string
    {
        $landingMode = $landing['canonical'] ?? 'inherit';
        if ($landingMode !== 'inherit') {
            return $landingMode;
        }
        $contextMode = $seo['canonical_by_context'][$context] ?? 'inherit';
        return $contextMode !== 'inherit' ? $contextMode : ($seo['canonical'] ?? 'inherit');
    }

    public static function allowsCanonical(array $seo, string $robots): bool
    {
        return ($seo['canonical_on_noindex'] ?? true)
            || !preg_match('/(?:^|,)\s*NOINDEX\s*(?:,|$)/i', $robots);
    }

    public static function canonical(
        string $mode,
        string $current,
        string $pure,
        array $filters,
        array $context,
        string $pageKey,
        int $page,
        array $firstFilters = [],
        ?string $brand = null
    ): ?string {
        return match ($mode) {
            'current' => self::target($current, $filters + $context + ($page > 1 ? [$pageKey => $page] : [])),
            'first' => self::target($current, $filters + $context),
            'first_value' => self::target($current, $firstFilters + $context),
            'pure' => self::target($pure, $context),
            'brand' => $brand === null ? self::target($pure, $context) : self::target($brand, []),
            'path' => self::target($current, []),
            default => null,
        };
    }
}
