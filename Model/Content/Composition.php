<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\Content;

final class Composition
{
    public static function options(array $records, array $applied, ?string $brandAttribute = null): array
    {
        return self::ordered(array_filter($records, static fn (array $rule): bool =>
            $rule['attribute'] !== $brandAttribute
                && in_array((string) $rule['option'], $applied[$rule['attribute']] ?? [], true)));
    }

    public static function sources(array $options, ?array $attributes): array
    {
        return $attributes === null ? $options : array_filter(
            $options,
            static fn (array $option): bool => in_array($option['attribute'], $attributes, true)
        );
    }

    public static function categories(array $rule): array
    {
        return ($rule['categories'] ?? []) ?: (isset($rule['category']) ? [$rule['category']] : []);
    }

    public static function mixedDisplay(array $landing): bool
    {
        return !empty($landing['top_block']) && ($landing['mixed_display'] ?? false);
    }

    public static function landing(array $records, int $category, array $applied, ?int $storeId = null): array
    {
        foreach (self::ordered($records) as $rule) {
            if (
                !in_array($category, self::categories($rule), true)
                || (!empty($rule['stores']) && !in_array($storeId, $rule['stores'], true))
            ) {
                continue;
            }
            $expected = $rule['conditions'] ?? [];
            if (($rule['strict'] ?? true) && count($expected) !== count($applied)) {
                continue;
            }
            foreach ($expected as $code => $values) {
                $actual = $applied[$code] ?? [];
                if (
                    array_diff($values, $actual) !== []
                    || (($rule['strict'] ?? true) && array_diff($actual, $values) !== [])
                ) {
                    continue 2;
                }
            }
            return $rule;
        }
        return [];
    }

    private static function ordered(array $records): array
    {
        uksort($records, static fn (string $left, string $right): int =>
            (($records[$right]['priority'] ?? 0) <=> ($records[$left]['priority'] ?? 0)) ?: strcmp($left, $right));
        return $records;
    }

    public static function text(
        string $field,
        string $base,
        array $options,
        array $landing,
        string $separator,
        string $placement = 'inherit'
    ): string {
        $groups = self::parts($field, $options, $landing, $placement);
        if (
            $placement !== 'off' && $groups === self::emptyParts() && $landing !== []
            && !($landing['inherit_empty'] ?? true)
        ) {
            return '';
        }
        return self::withBase($groups, $base, $separator);
    }

    public static function parts(string $field, array $options, array $landing, string $placement): array
    {
        $parts = self::emptyParts();
        if (($landing[$field] ?? '') !== '') {
            $parts[$landing['placement'] ?? 'replace'][] = $landing[$field];
            return $parts;
        }
        if ($placement !== 'off' && ($landing === [] || ($landing['inherit_empty'] ?? true))) {
            foreach ($options as $option) {
                if (($option[$field] ?? '') !== '') {
                    $position = $placement === 'inherit' ? ($option['placement'] ?? 'after') : $placement;
                    $parts[$position][] = $option[$field];
                }
            }
        }
        return $parts;
    }

    private static function emptyParts(): array
    {
        return ['before' => [], 'after' => [], 'replace' => []];
    }

    public static function withBase(array $groups, string $base, string $separator): string
    {
        $core = $groups['replace'] ?: [$base];
        return self::join([...$groups['before'], ...$core, ...$groups['after']], $separator);
    }

    public static function join(array $parts, string $separator): string
    {
        return implode($separator, array_unique(array_filter($parts, static fn (string $part): bool => $part !== '')));
    }

    public static function pageSuffix(string $value, int $page, string $label): string
    {
        $text = rtrim($value);
        if (
            $page <= 1 || trim($text) === '' || $label === ''
            || preg_match(
                '~(?:^|[\s(,:;|—–·-])' . preg_quote($label, '~') . '\)?[.!]?(?:$|\s*[|—–·-]\s*\S)~iu',
                $text
            )
        ) {
            return $value;
        }
        return $text . ' · ' . $label;
    }

    public static function description(array $options, array $landing, array $policy): array
    {
        $useTop = isset($policy['description_placement']) || isset($policy['description_joiner']);
        $keepBase = $landing['inherit_category_description'] ?? $policy['use_category_description'] ?? true;
        $content = $options;
        $visible = $options;
        $enabled = $useTop || isset($landing['description']) || (!$keepBase && $landing !== []);
        foreach ($options as $id => $option) {
            [$content[$id], $visible[$id]] = self::descriptionSource($option, $useTop);
            $enabled = $enabled || isset($option['description']);
        }
        [$landingDescription, $visibleLanding] = self::descriptionSource($landing, $useTop);
        $parts = $enabled
            ? self::parts('description', $content, $landingDescription, $policy['description_placement'] ?? 'inherit')
            : null;

        return [
            'options' => $visible,
            'landing' => $visibleLanding,
            'parts' => $parts,
            'hide_base' => !empty($parts['replace'])
                || (!$keepBase && $landing !== [] && ($landingDescription['description'] ?? '') === ''),
            'joiner' => $policy['description_joiner'] ?? "\n\n",
        ];
    }

    private static function descriptionSource(array $record, bool $useTop): array
    {
        if (!$useTop || isset($record['description']) || ($record['top'] ?? '') === '') {
            return [$record, $record];
        }
        return [$record + ['description' => $record['top']], array_diff_key($record, ['top' => true])];
    }

    public static function asset(string $field, array $options, array $landing, string $policy = 'inherit'): array
    {
        if (!empty($landing[$field])) {
            return $landing;
        }
        if ($policy === 'off' || ($landing !== [] && !($landing['inherit_empty'] ?? true))) {
            return [];
        }
        foreach ($options as $option) {
            if (!empty($option[$field])) {
                return $option;
            }
        }
        return [];
    }

    public static function robots(array $seo, array $landing, array $applied, int $page): ?string
    {
        if (($landing['robots'] ?? 'inherit') !== 'inherit') {
            return $landing['robots'];
        }
        $applied = array_filter($applied);
        $count = count($applied);
        $mode = $count > 1 ? 'multiple' : 'single';
        $global = $count > 0 ? ($seo[$mode] ?? 'inherit') : 'inherit';
        if ($page > 1 && ($seo['paged'] ?? 'inherit') !== 'inherit') {
            $global = $seo['paged'];
        }
        $directives = $global === 'inherit' ? [] : [$global];
        foreach ($applied as $code => $values) {
            $key = count($values) > 1 ? 'multiple' : 'single';
            $choice = $seo['attributes'][$code][$key] ?? 'inherit';
            if ($choice !== 'inherit') {
                $directives[] = $choice;
            }
        }
        if ($directives === []) {
            return null;
        }
        $merged = implode(',', $directives);
        return (str_contains($merged, 'NOINDEX') ? 'NOINDEX' : 'INDEX') . ','
            . (str_contains($merged, 'NOFOLLOW') ? 'NOFOLLOW' : 'FOLLOW');
    }
}
