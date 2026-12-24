<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\Group;

use KramKit\LayerNavigation\Model\Config;
use KramKit\LayerNavigation\Model\Facet\ListingUrl;
use KramKit\LayerNavigation\Model\Facet\Selection;
use KramKit\LayerNavigation\Model\FriendlyUrl\Transport;
use Magento\CatalogSearch\Model\Layer\Filter\Attribute;

final class Rows
{
    public function __construct(
        private readonly Settings $settings,
        private readonly Counts $counts,
        private readonly ListingUrl $urls,
        private readonly Transport $friendly,
        private readonly Config $navigation
    ) {
    }

    public function build(Attribute $filter, array $rows, mixed $selection, bool $swatches): array
    {
        if (!$selection instanceof Selection) {
            return $rows;
        }
        $code = $filter->getRequestVar();
        $rules = $this->settings->forAttribute($code);
        if ($rules === []) {
            return $rows;
        }

        $available = array_fill_keys(
            array_column($filter->getAttributeModel()->getFrontend()->getSelectOptions(), 'value'),
            true
        );
        $displayed = array_fill_keys(array_column($rows, 'value'), true);
        $selected = $selection->values();
        $all = $this->navigation->selectionMode($code) === 'all';
        $groupRows = [];
        $hidden = [];
        foreach ($rules as $id => $rule) {
            $members = array_fill_keys($rule['members'], true);
            if (array_diff_key($members, $available) !== [] || array_intersect_key($displayed, $members) === []) {
                continue;
            }
            $ids = $all ? array_values(array_unique([...$selected, ...$rule['members']])) : $rule['members'];
            $count = $this->counts->get($code, $ids);
            if ($count === null) {
                continue;
            }
            $toggle = self::toggle($selected, $rule['members']);
            if ($count === 0 && !$toggle['selected'] && (int) $filter->getAttributeModel()->getIsFilterable() === 1) {
                $hidden += $members;
                continue;
            }
            $url = '';
            if (count($toggle['values']) <= Selection::MAX_VALUES && ($count > 0 || $toggle['selected'])) {
                $value = $toggle['values'] === [] ? null : implode(',', $toggle['values']);
                $url = $this->friendly->convert($this->urls->get([$code => $value]), $code);
            }
            $color = $rule['color'];
            $swatch = $rule['swatch_text'];
            $groupRows[] = [
                'value' => $id, 'label' => $rule['label'], 'count' => $count, 'url' => $url, 'group' => true,
                'members' => implode(',', $rule['members']),
                'selected' => $toggle['selected'], 'featured' => $rule['featured'], 'position' => $rule['position'],
                'swatch' => !$swatches ? null : match (true) {
                    $color !== '' => ['type' => 'color', 'value' => $color],
                    $swatch !== '' => ['type' => 'text', 'value' => $swatch],
                    default => null,
                },
            ];
            $hidden += $members;
        }
        if ($groupRows === [] && $hidden === []) {
            return $rows;
        }
        foreach ($rows as $position => $row) {
            if (!isset($hidden[$row['value']])) {
                $groupRows[] = $row + ['position' => $position];
            }
        }
        usort($groupRows, static fn (array $left, array $right): int => $left['position'] <=> $right['position']);
        return $groupRows;
    }

    public static function toggle(array $active, array $members): array
    {
        $selected = array_diff($members, $active) === [];
        $values = $selected ? array_diff($active, $members) : array_unique([...$active, ...$members]);
        sort($values, SORT_NUMERIC);
        return ['selected' => $selected, 'values' => $values];
    }
}
