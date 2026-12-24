<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model;

use Closure;
use KramKit\LayerNavigation\Model\Analytics\OptionOrder;
use KramKit\LayerNavigation\Model\Content\Settings as ContentSettings;
use KramKit\LayerNavigation\Model\Facet\Selection;
use KramKit\LayerNavigation\Model\Group\Rows as GroupRows;
use Magento\Catalog\Helper\Data as Catalog;
use Magento\Catalog\Model\Layer\Filter\Item;
use Magento\CatalogSearch\Model\Layer\Filter\Attribute;
use Magento\Framework\Locale\ResolverInterface;
use Magento\Swatches\Helper\Data as Swatches;
use Magento\Swatches\Helper\Media;
use Magento\Swatches\Model\Swatch;
use WeakMap;

final class Options
{
    /** @var array{context: Closure, facets: WeakMap<Attribute, array>}|null */
    private ?array $renderCapture = null;

    public function __construct(
        private readonly Config $config,
        private readonly Catalog $catalog,
        private readonly Swatches $swatches,
        private readonly Media $media,
        private readonly ResolverInterface $locale,
        private readonly ContentSettings $content,
        private readonly ?GroupRows $groups = null,
        private readonly ?Content\LinkPolicy $links = null
    ) {
    }

    public function build(Attribute $filter): array
    {
        $items = $filter->getItems();
        $capture = $this->renderCapture;
        if ($capture === null || $items === []) {
            return $this->buildFacet($filter, $items);
        }

        $facet = $this->buildFacet($filter, $items);
        $capture['facets'][$filter] = [
            'state' => $this->state($filter, $items, $capture['context']),
            'facet' => $facet,
        ];
        return $facet;
    }

    /**
     * Share HTML facet data with the JSON wrapper for this page render only.
     * A nested page starts its own capture or temporarily disables it.
     */
    public function duringPageRender(?Closure $context, callable $render): mixed
    {
        $previous = $this->renderCapture;
        $this->renderCapture = $context === null ? null : ['context' => $context, 'facets' => new WeakMap()];
        try {
            return $render();
        } finally {
            $this->renderCapture = $previous;
        }
    }

    public function forListingResponse(Attribute $filter): array
    {
        $items = $filter->getItems();
        $capture = $this->renderCapture;
        $rendered = $capture['facets'][$filter] ?? null;
        if ($rendered !== null && $rendered['state'] === $this->state($filter, $items, $capture['context'])) {
            return $rendered['facet'];
        }
        return $this->buildFacet($filter, $items);
    }

    private function state(Attribute $filter, array $items, Closure $context): array
    {
        $attribute = $filter->getAttributeModel();
        return [
            $context(),
            $this->locale->getLocale(),
            $filter->getRequestVar(),
            $filter->getData(),
            $attribute->getData(),
            array_map(static fn (Item $item): array => $item->getData(), $items),
        ];
    }

    private function buildFacet(Attribute $filter, array $items): array
    {
        if (!$items) {
            return [];
        }
        $code = $filter->getRequestVar();
        $profile = $this->config->profile($code);
        $featured = array_fill_keys(array_merge($profile['featured'] ?? [], $this->content->featured($code)), true);
        $input = $filter->getAttributeModel()->getFrontendInput();
        $boolean = $input === 'boolean';
        $display = $profile['display'] ?? 'inherit';
        if ($boolean || ($display === 'text_swatches' && $input !== 'select')) {
            $display = 'labels';
        }
        $ids = [];
        foreach ($items as $item) {
            $id = $item->getValue();
            if (
                (!is_string($id) && !is_int($id))
                || !ctype_digit((string) $id) || ((int) $id < 1 && !$boolean)
            ) {
                return [];
            }
            $ids[] = (int) $id;
        }
        $swatches = [];
        $showSwatches = $display === 'inherit' ? $this->config->swatches($profile) : $display !== 'labels';
        if ($showSwatches && $this->swatches->isSwatchAttribute($filter->getAttributeModel())) {
            $swatches = $this->swatches->getSwatchesByOptionsId($ids);
        }
        $selection = $filter->getData(Selection::ITEM_SELECTION);
        $canAdd = !$selection instanceof Selection || $selection->canAdd();
        $rows = [];
        foreach ($items as $item) {
            $id = (string) $item->getValue();
            $selected = (bool) $item->getData(Selection::ITEM_SELECTED);
            $count = (int) $item->getCount();
            $rows[] = [
                'value' => $id,
                'label' => (string) $item->getLabel(),
                'count' => $count,
                'selected' => $selected,
                'featured' => isset($featured[$id]),
                'url' => ($selected || ($canAdd && $count > 0)) ? $item->getUrl() : '',
                'swatch' => $this->swatch($swatches[$id] ?? []),
            ];
        }

        $rows = $this->groups?->build($filter, $rows, $selection, $showSwatches) ?? $rows;
        if ($this->links && $this->content->linkMode($code) === 'auto') {
            foreach ($rows as $index => $row) {
                $rows[$index]['nofollow'] = $this->links->nofollow($code, $row['url']);
            }
        }
        $sort = $this->config->sort($profile);
        if ($sort === 'count') {
            usort($rows, static fn (array $a, array $b): int => $b['count'] <=> $a['count']);
        } elseif ($sort === 'name') {
            $collator = new \Collator($this->locale->getLocale());
            $collator->setAttribute(\Collator::NUMERIC_COLLATION, \Collator::ON);
            usort($rows, static fn (array $a, array $b): int => (int) $collator->compare($a['label'], $b['label']));
        }
        $rows = OptionOrder::apply($rows, $profile['option_order'] ?? []);
        if (in_array(true, array_column($rows, 'featured'), true)) {
            usort($rows, static fn (array $a, array $b): int => $b['featured'] <=> $a['featured']);
        }
        if ($display !== 'inherit') {
            foreach ($rows as &$row) {
                $swatch = $row['swatch'] ?? null;
                $type = $swatch['type'] ?? null;
                $row['swatch'] = match ($display) {
                    'images', 'images_labels' => in_array($type, ['image', 'color'], true) ? $swatch : null,
                    'text_swatches' => $type === 'text' ? $swatch : ['type' => 'text', 'value' => $row['label']],
                    default => null,
                };
            }
            unset($row);
        }
        $limit = $profile['limit'] ?? $this->config->visibleLimit();

        return [
            'label' => (string) $filter->getName(),
            'code' => $code,
            'multiple' => $selection instanceof Selection,
            'canWiden' => $selection instanceof Selection && $selection->values() !== []
                && $canAdd && $this->config->selectionMode($code) === 'any',
            'searchThreshold' => $profile['search_threshold'] ?? $this->config->searchThreshold(),
            'limit' => $limit,
            'featuredOnly' => !isset($profile['limit']) && $limit === 0
                && in_array(true, array_column($rows, 'featured'), true),
            'display' => $display,
            'expansion' => $profile['expansion'] ?? 'auto',
            'showCounts' => $this->config->showCounts($this->catalog->shouldDisplayProductCountOnLayer(), $profile),
            'helpText' => $this->config->showHelp() ? ($profile['help_text'] ?? '') : '',
            'listHeight' => $profile['list_height'] ?? 0,
            'listSize' => $this->config->listSize($profile),
            'nofollow' => $this->content->nofollow($code),
            'items' => $rows,
        ];
    }

    private function swatch(array $row): ?array
    {
        $value = (string) ($row['value'] ?? '');
        if ($value === '') {
            return null;
        }
        $type = (int) ($row['type'] ?? Swatch::SWATCH_TYPE_EMPTY);
        if ($type === Swatch::SWATCH_TYPE_VISUAL_IMAGE) {
            $url = $this->media->getSwatchAttributeImage('swatch_thumb', $value);
            return $url ? ['type' => 'image', 'value' => $url] : null;
        }
        return match ($type) {
            Swatch::SWATCH_TYPE_VISUAL_COLOR => ['type' => 'color', 'value' => $value],
            Swatch::SWATCH_TYPE_TEXTUAL => ['type' => 'text', 'value' => $value],
            default => null,
        };
    }
}
