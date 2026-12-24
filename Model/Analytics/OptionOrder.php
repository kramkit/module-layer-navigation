<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\Analytics;

final class OptionOrder
{
    public static function apply(array $rows, array $ordered): array
    {
        if (count($ordered) < 2) {
            return $rows;
        }
        $ranks = array_flip($ordered);
        $selected = [];
        foreach ($rows as $index => $row) {
            $value = (string) $row['value'];
            if (isset($ranks[$value])) {
                $selected[$index] = $row;
            }
        }
        $sorted = array_values($selected);
        usort($sorted, static fn (array $a, array $b): int => $ranks[$a['value']] <=> $ranks[$b['value']]);
        foreach (array_keys($selected) as $position => $index) {
            $rows[$index] = $sorted[$position];
        }
        return $rows;
    }

    /** Merge one confirmed proposal while preserving the relative order of unselected IDs. */
    public static function merge(array $existing, array $proposal): array
    {
        $order = array_values(array_unique(array_merge($existing, $proposal)));
        $chosen = array_fill_keys($proposal, true);
        $next = 0;
        foreach ($order as &$option) {
            if (isset($chosen[$option])) {
                $option = $proposal[$next++];
            }
        }
        unset($option);
        return $order;
    }
}
