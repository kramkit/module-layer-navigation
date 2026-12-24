<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Plugin;

use KramKit\LayerNavigation\Model\Config;
use KramKit\LayerNavigation\Model\Variant\CardSelection;
use Magento\Catalog\Model\Layer\Resolver;
use Magento\CatalogSearch\Model\Layer\Filter\Attribute;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;
use Magento\Swatches\Block\Product\Renderer\Listing\Configurable;

final class VariantCard
{
    public function __construct(
        private readonly Config $navigation,
        private readonly ScopeConfigInterface $scope,
        private readonly Resolver $layer
    ) {
    }

    public function afterGetCacheKey(Configurable $subject, string $key): string
    {
        $selected = $this->selected($subject);
        return $selected ? $key . '_kk_' . hash('sha256', json_encode($selected, JSON_THROW_ON_ERROR)) : $key;
    }

    public function afterGetJsonConfig(Configurable $subject, string $json): string
    {
        $selected = $this->selected($subject);
        if (!$selected) {
            return $json;
        }
        $config = json_decode($json, true);
        if (!is_array($config) || !empty($config['defaultValues'])) {
            return $json;
        }
        $choice = CardSelection::choose($config, $selected);
        if (!$choice) {
            return $json;
        }
        // Preserve object/array distinctions and Magento's encoded media and price data.
        $data = json_decode($json);
        if (!$data instanceof \stdClass) {
            return $json;
        }
        $data->defaultValues = (object) $choice;
        $swatches = [];
        foreach ($choice as $id => $value) {
            $swatches[$config['attributes'][$id]['code']] = $value;
        }
        $data->kramkitSwatches = (object) $swatches;
        return json_encode($data, JSON_THROW_ON_ERROR | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_HEX_APOS);
    }

    private function selected(Configurable $subject): array
    {
        $route = $subject->getRequest()->getFullActionName();
        if (
            !in_array($route, ['catalog_category_view', 'catalogsearch_result_index'], true)
            || !$this->navigation->isEnabled()
            || !$this->scope->isSetFlag('kramkit_navigation/special/select_variant', ScopeInterface::SCOPE_STORE)
        ) {
            return [];
        }
        $selected = [];
        foreach ($this->layer->get()->getState()->getFilters() as $item) {
            $filter = $item->getFilter();
            $value = $item->getValue();
            if (
                $filter instanceof Attribute && (is_int($value) || is_string($value))
                && ctype_digit((string) $value)
            ) {
                $selected[$filter->getRequestVar()][(string) $value] = (string) $value;
            }
        }
        ksort($selected);
        foreach ($selected as &$values) {
            sort($values, SORT_NUMERIC);
        }
        unset($values);
        return $selected;
    }
}
