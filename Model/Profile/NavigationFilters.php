<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\Profile;

use KramKit\LayerNavigation\Model\Analytics\AdaptiveOrder;
use KramKit\LayerNavigation\Model\Config;
use KramKit\LayerNavigation\Model\Presentation\Settings;
use KramKit\LayerNavigation\Model\Special\Filter as SpecialFilter;
use Magento\CatalogSearch\Model\Layer\Filter\Attribute;
use Magento\LayeredNavigation\Block\Navigation;

final class NavigationFilters
{
    public function __construct(
        private readonly Config $config,
        private readonly Settings $settings,
        private readonly AdaptiveOrder $adaptive
    ) {
    }

    public function afterGetFilters(Navigation $subject, array $filters): array
    {
        $route = $subject->getRequest()->getFullActionName();
        if (
            !$this->config->isEnabled()
            || !in_array($route, ['catalog_category_view', 'catalogsearch_result_index'], true)
        ) {
            return $filters;
        }
        $profiles = $this->config->profiles();
        $panel = $subject->getData('kk_filter_panel') === 'top' ? 'top' : 'sidebar';
        $placement = $this->settings->placement();
        $fallback = $panel === 'top' && $subject->getData('kk_no_sidebar');

        $layer = $subject->getLayer();
        $category = $route === 'catalog_category_view' ? (int) $layer->getCurrentCategory()->getId() : null;
        $applied = [];
        foreach ($layer->getState()->getFilters() as $item) {
            $value = $item->getValue();
            $filter = $item->getFilter();
            if (
                $filter instanceof Attribute && (is_int($value) || is_string($value))
                && ctype_digit((string) $value)
            ) {
                $applied[$filter->getRequestVar()][] = (int) $value;
            }
        }

        $eligible = [];
        $attributes = [];
        $unpositioned = [];
        $reorder = false;
        $reorderSpecial = false;
        foreach ($filters as $index => $filter) {
            if ($filter instanceof SpecialFilter) {
                $specialPlacement = $filter->placement($placement);
                if (!$fallback && $specialPlacement !== 'both' && $specialPlacement !== $panel) {
                    unset($filters[$index]);
                    continue;
                }
                $position = $filter->position($panel);
                if ($position !== null) {
                    $attributes[$index] = ['position' => $position, 'filter' => $filter];
                    $reorderSpecial = true;
                } else {
                    $unpositioned[$index] = ['position' => PHP_INT_MAX, 'filter' => $filter];
                }
                continue;
            }
            $isOptionFilter = $filter instanceof Attribute
                && in_array($filter->getAttributeModel()->getFrontendInput(), Definition::OPTION_INPUTS, true);
            $code = $filter->getRequestVar();
            $profile = $isOptionFilter ? ($profiles[$code] ?? []) : [];
            $filterPlacement = $profile['placement'] ?? 'inherit';
            if ($filterPlacement === 'inherit') {
                $filterPlacement = $placement;
            }
            if (!$fallback && $filterPlacement !== 'both' && $filterPlacement !== $panel) {
                unset($filters[$index]);
                continue;
            }
            if (!$isOptionFilter) {
                continue;
            }
            if (
                !Visibility::matches($profile, $category, $applied)
                || $this->hideSingle($filter, $profile['visibility'] ?? 'show', isset($applied[$code]))
            ) {
                unset($filters[$index]);
                continue;
            }
            $position = $profile[$panel === 'top' ? 'top_position' : 'side_position'] ?? $profile['position'] ?? null;
            $attributes[$index] = [
                'position' => $position ?? (int) $filter->getAttributeModel()->getPosition(),
                'filter' => $filter,
            ];
            if ($position === null) {
                $eligible[spl_object_id($filter)] = $code;
            } else {
                $reorder = true;
            }
        }
        if ($reorder || $reorderSpecial) {
            $attributes += $unpositioned;
            ksort($attributes);
            $slots = array_keys($attributes);
            usort($attributes, static fn (array $a, array $b): int => $a['position'] <=> $b['position']);
            foreach ($slots as $index => $slot) {
                $filters[$slot] = $attributes[$index]['filter'];
            }
        }
        if (count($eligible) < 2) {
            return $filters;
        }
        return $this->rankEligible($filters, $eligible, $this->adaptive->scores($category));
    }

    /** Only exchange ranked attributes within their existing slots, preserving ties and explicit positions. */
    private function rankEligible(array $filters, array $eligible, array $scores): array
    {
        if (count($scores) < 2) {
            return $filters;
        }
        $ranked = [];
        foreach ($filters as $slot => $filter) {
            $code = $eligible[spl_object_id($filter)] ?? null;
            if ($code !== null && isset($scores[$code])) {
                $ranked[$slot] = ['score' => $scores[$code], 'filter' => $filter];
            }
        }
        $slots = array_keys($ranked);
        usort($ranked, static fn (array $a, array $b): int => $b['score'] <=> $a['score']);
        foreach ($slots as $index => $slot) {
            $filters[$slot] = $ranked[$index]['filter'];
        }
        return $filters;
    }

    private function hideSingle(Attribute $filter, string $rule, bool $active): bool
    {
        if (!in_array($rule, ['hide_single', 'hide_redundant'], true)) {
            return false;
        }
        $onlyCount = 0;
        foreach ($filter->getItems() as $item) {
            $count = (int) $item->getCount();
            if ($count > 0) {
                if ($onlyCount > 0) {
                    return false;
                }
                $onlyCount = $count;
            }
        }
        return $onlyCount > 0 && ($rule === 'hide_single'
            || (!$active && $onlyCount === (int) $filter->getLayer()->getProductCollection()->getSize()));
    }
}
