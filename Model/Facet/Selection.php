<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\Facet;

use Magento\CatalogSearch\Model\ResourceModel\Fulltext\Collection;

final class Selection
{
    public const ITEM_SELECTION = 'kramkit_facet_selection';
    public const ITEM_SELECTED = 'kramkit_is_selected';
    public const MAX_VALUES = 256;

    /**
     * @param array<int|string, string> $labels Option labels indexed by ID
     */
    public function __construct(
        public readonly Collection $collection,
        private readonly array $labels
    ) {
    }

    /**
     * @return string[]
     */
    public function values(): array
    {
        return array_map('strval', array_keys($this->labels));
    }

    public function contains(string $value): bool
    {
        return isset($this->labels[$value]);
    }

    /**
     * @return array<int|string, string>
     */
    public function labels(): array
    {
        return $this->labels;
    }

    public function canAdd(): bool
    {
        return count($this->labels) < self::MAX_VALUES;
    }

    public function queryValue(string $value, bool $remove): ?string
    {
        $choice = explode(',', $value);
        $active = $this->values();
        $missing = array_diff($choice, $active);
        if ($remove || $missing === []) {
            $values = array_values(array_diff($active, $choice));
        } else {
            $values = count($active) + count($missing) <= self::MAX_VALUES ? [...$active, ...$missing] : $active;
        }
        sort($values, SORT_NUMERIC);

        return $values === [] ? null : implode(',', $values);
    }
}
