<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\Group;

use InvalidArgumentException;
use JsonException;
use stdClass;

final class Rules
{
    public const PATH = 'kramkit_navigation/grouping/';

    /** Complete groups are alternatives within one ALL condition. Any remaining IDs are required independently. */
    public static function clauses(array $ids, array $matched): array
    {
        $clauses = [];
        foreach ($matched as $group) {
            $clauses[] = array_map('intval', $group['members']);
            $ids = array_diff($ids, $group['members']);
        }
        return [...$clauses, ...$ids];
    }

    public static function decode(string $json): array
    {
        try {
            $value = json_decode($json === '' ? '{}' : $json, false, 6, JSON_THROW_ON_ERROR);
        } catch (JsonException $error) {
            throw new InvalidArgumentException($error->getMessage(), 0, $error);
        }
        if (!$value instanceof stdClass || count(get_object_vars($value)) > 12) {
            throw new InvalidArgumentException('groups');
        }
        $records = [];
        $assigned = [];
        $aliases = [];
        foreach (get_object_vars($value) as $id => $record) {
            if (!is_string($id) || !preg_match('/^[a-z][a-z0-9_-]{0,47}$/D', $id) || !$record instanceof stdClass) {
                throw new InvalidArgumentException('groups');
            }
            $row = self::row($id, get_object_vars($record));
            $code = $row['attribute'];
            if ($row['enabled']) {
                foreach ($row['members'] as $member) {
                    if (isset($assigned[$code][$member])) {
                        throw new InvalidArgumentException("$id.members");
                    }
                    $assigned[$code][$member] = true;
                }
                if (isset($aliases[$code][$row['alias']])) {
                    throw new InvalidArgumentException("$id.alias");
                }
                $aliases[$code][$row['alias']] = true;
            }
            $records[$code][$id] = $row;
        }
        return $records;
    }

    private static function row(string $id, array $row): array
    {
        $allowed = ['attribute', 'members', 'label', 'alias', 'position', 'color', 'swatch_text', 'featured',
            'enabled', 'labels'];
        if (array_diff(array_keys($row), $allowed) !== []) {
            throw new InvalidArgumentException($id);
        }
        $code = $row['attribute'] ?? '';
        $label = $row['label'] ?? '';
        $members = $row['members'] ?? [];
        $alias = $row['alias'] ?? $id;
        $position = $row['position'] ?? 0;
        $color = $row['color'] ?? '';
        $swatch = $row['swatch_text'] ?? '';
        $featured = $row['featured'] ?? false;
        $enabled = $row['enabled'] ?? true;
        $labels = $row['labels'] ?? new stdClass();

        if (
            !is_string($code) || !preg_match('/^[a-z][a-z0-9_]{0,59}$/D', $code)
            || !is_string($label) || trim($label) === '' || mb_strlen($label) > 120
            || !is_string($alias) || !preg_match('/^[\p{L}\p{N}_-]{1,48}$/uD', $alias)
            || !is_int($position) || $position < 0
            || !is_string($color) || ($color !== '' && !preg_match('/^#[a-f0-9]{6}$/iD', $color))
            || !is_string($swatch) || mb_strlen($swatch) > 24 || ($swatch !== '' && $color !== '')
            || !is_bool($featured) || !is_bool($enabled) || !$labels instanceof stdClass
            || !is_array($members) || count($members) < 2 || count($members) > 32
        ) {
            throw new InvalidArgumentException($id);
        }
        foreach ($members as $member) {
            if (!is_int($member) || $member <= 0 || $member > 9999999999) {
                throw new InvalidArgumentException("$id.members");
            }
        }
        if (count(array_unique($members)) !== count($members)) {
            throw new InvalidArgumentException("$id.members");
        }
        $storeLabels = [];
        foreach (get_object_vars($labels) as $store => $translation) {
            if (
                !is_string($store) || !preg_match('/^[a-zA-Z][a-zA-Z0-9_]{0,31}$/D', $store)
                || !is_string($translation) || trim($translation) === '' || mb_strlen($translation) > 120
            ) {
                throw new InvalidArgumentException("$id.labels");
            }
            $storeLabels[$store] = trim($translation);
        }
        sort($members, SORT_NUMERIC);
        return [
            'attribute' => $code, 'members' => array_map('strval', $members),
            'label' => trim($label), 'alias' => $alias, 'position' => $position,
            'color' => $color, 'swatch_text' => trim($swatch), 'featured' => $featured,
            'enabled' => $enabled, 'labels' => $storeLabels,
        ];
    }
}
