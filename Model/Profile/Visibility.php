<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\Profile;

final class Visibility
{
    /** @param array<string, list<int>> $applied Applied IDs indexed by attribute code */
    public static function matches(array $profile, ?int $category, array $applied): bool
    {
        $include = $profile['include_categories'] ?? [];
        if (
            ($profile['visibility'] ?? 'show') === 'hide'
            || ($include !== [] && !in_array($category, $include, true))
            || in_array($category, $profile['exclude_categories'] ?? [], true)
        ) {
            return false;
        }

        foreach ($profile['dependencies'] ?? [] as $group) {
            if (!self::matchesGroup($group, $applied)) {
                return false;
            }
        }
        return true;
    }

    private static function matchesGroup(array $group, array $applied): bool
    {
        foreach ($group as $code => $allowed) {
            $selected = $applied[$code] ?? [];
            if ($selected !== [] && ($allowed === [] || array_intersect($allowed, $selected) !== [])) {
                return true;
            }
        }
        return false;
    }
}
