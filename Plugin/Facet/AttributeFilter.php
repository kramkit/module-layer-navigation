<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Plugin\Facet;

use KramKit\LayerNavigation\Model\Config;
use KramKit\LayerNavigation\Model\Facet\Selection;
use KramKit\LayerNavigation\Model\Group\Settings as GroupSettings;
use Magento\Catalog\Model\Layer\Filter\Item;
use Magento\Catalog\Model\Layer\Filter\ItemFactory;
use Magento\CatalogSearch\Model\Layer\Filter\Attribute;
use Magento\CatalogSearch\Model\ResourceModel\Fulltext\Collection;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Filter\StripTags;

final class AttributeFilter
{
    private const MAX_PARAM_BYTES = 4096;

    public function __construct(
        private readonly Config $config,
        private readonly ItemFactory $itemFactory,
        private readonly StripTags $tagFilter,
        private readonly GroupSettings $groups
    ) {
    }

    public function aroundApply(Attribute $subject, callable $proceed, RequestInterface $request): Attribute
    {
        if (
            !$request instanceof Http
            || !in_array($request->getFullActionName(), ['catalog_category_view', 'catalogsearch_result_index'], true)
            || !$this->config->isEnabled()
            || !$this->config->isMultiselect($subject->getRequestVar())
        ) {
            return $proceed($request);
        }

        $attribute = $subject->getAttributeModel();
        if (!in_array($attribute->getFrontendInput(), ['select', 'multiselect'], true)) {
            return $proceed($request);
        }

        $layer = $subject->getLayer();
        $collection = $layer->getProductCollection();
        if (!$collection instanceof Collection) {
            return $proceed($request);
        }

        $options = $this->positiveOptions($attribute->getFrontend()->getSelectOptions());
        if ($options === null) {
            return $proceed($request);
        }

        $labels = $this->selectedLabels($options, $request->getParam($subject->getRequestVar()));
        $selection = new Selection($collection, $labels);
        $subject->setData(Selection::ITEM_SELECTION, $selection);

        if ($labels !== []) {
            $collection->addFieldToFilter($attribute->getAttributeCode(), $selection);
            foreach ($this->groups->matches($attribute->getAttributeCode(), $selection->values()) as $group) {
                $layer->getState()->addFilter($this->createItem(
                    $subject,
                    $selection,
                    implode(',', $group['members']),
                    $this->tagFilter->filter($group['label'])
                ));
                $labels = array_diff_key($labels, array_fill_keys($group['members'], true));
            }
            foreach ($labels as $value => $label) {
                $layer->getState()->addFilter($this->createItem($subject, $selection, (string) $value, $label));
            }
        }

        return $subject;
    }

    public function afterGetItems(Attribute $subject, array $items): array
    {
        $selection = $subject->getData(Selection::ITEM_SELECTION);
        if (!$selection instanceof Selection) {
            return $items;
        }

        $missing = $selection->labels();
        foreach ($items as $item) {
            $value = $this->optionId($item->getValue());
            if ($value !== null) {
                $item->setData(Selection::ITEM_SELECTION, $selection);
                $item->setData(Selection::ITEM_SELECTED, $selection->contains($value));
                unset($missing[$value]);
            }
        }

        // With "Filterable (with results)", Magento skips options whose count dropped to zero.
        // Leave those selections available so they can still be turned off in the facet.
        foreach ($missing as $value => $label) {
            $items[] = $this->createItem($subject, $selection, (string) $value, $label);
        }

        return $items;
    }

    private function positiveOptions(array $options): ?array
    {
        $labels = [];
        foreach ($options as $option) {
            $value = $option['value'] ?? null;
            if ($value === null || $value === '') {
                continue;
            }
            $id = $this->optionId($value);
            if ($id === null || strlen($id) > 10) {
                return null;
            }
            $labels[$id] = (string) $option['label'];
        }

        return $labels;
    }

    private function selectedLabels(array $options, mixed $value): array
    {
        if (!is_string($value) && !is_int($value)) {
            return [];
        }
        $value = (string) $value;
        if (strlen($value) > self::MAX_PARAM_BYTES || substr_count($value, ',') >= Selection::MAX_VALUES) {
            return [];
        }

        $selected = [];
        foreach (explode(',', $value) as $part) {
            $id = $this->optionId($part);
            if ($id !== null) {
                $selected[$id] = true;
            }
        }

        return array_map($this->tagFilter->filter(...), array_intersect_key($options, $selected));
    }

    private function optionId(mixed $value): ?string
    {
        if (!is_string($value) && !is_int($value)) {
            return null;
        }
        $digits = trim((string) $value);
        if (!ctype_digit($digits)) {
            return null;
        }
        $digits = ltrim($digits, '0');

        return $digits !== '' ? $digits : null;
    }

    private function createItem(Attribute $filter, Selection $selection, string $value, string $label): Item
    {
        return $this->itemFactory->create(['data' => [
            'filter' => $filter,
            'label' => $label,
            'value' => $value,
            'count' => 0,
            Selection::ITEM_SELECTION => $selection,
            Selection::ITEM_SELECTED => true,
        ]]);
    }
}
