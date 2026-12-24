<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\Variant;

/** Match every requested axis against the same available child, preserving the catalog's order. */
final class CardSelection
{
    public static function choose(array $config, array $selected): array
    {
        $wanted = [];
        $available = [];
        foreach ((array) ($config['attributes'] ?? []) as $id => $axis) {
            $code = $axis['code'] ?? null;
            if (!is_string($code) || !isset($selected[$code]) || !is_array($selected[$code])) {
                continue;
            }
            $wanted[$id] = array_map('strval', $selected[$code]);
            foreach ((array) ($axis['options'] ?? []) as $option) {
                $value = $option['id'] ?? null;
                if (!is_int($value) && !is_string($value)) {
                    continue;
                }
                $ids = !empty($config['canDisplayShowOutOfStockStatus'])
                    ? $config['salable'][$id][$value] ?? []
                    : $option['products'] ?? [];
                if (is_array($ids)) {
                    $available[$id][$value] = array_fill_keys(
                        array_filter($ids, static fn (mixed $child): bool => is_int($child) || is_string($child)),
                        true
                    );
                }
            }
        }
        if (!$wanted) {
            return [];
        }
        foreach ((array) ($config['index'] ?? []) as $child => $values) {
            $choice = [];
            foreach ($wanted as $id => $candidates) {
                $value = (string) ($values[$id] ?? '');
                if (!in_array($value, $candidates, true) || !isset($available[$id][$value][$child])) {
                    continue 2;
                }
                $choice[$id] = $value;
            }
            return $choice;
        }
        return [];
    }
}
