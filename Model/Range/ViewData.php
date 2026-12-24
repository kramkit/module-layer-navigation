<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\Range;

use KramKit\LayerNavigation\Model\Facet\ListingUrl;
use Magento\CatalogSearch\Model\Layer\Filter\Decimal;
use Magento\CatalogSearch\Model\Layer\Filter\Price;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Locale\ResolverInterface;
use Magento\Store\Model\StoreManagerInterface;

final class ViewData
{
    public function __construct(
        private readonly Config $config,
        private readonly ListingUrl $url,
        private readonly ResolverInterface $locale,
        private readonly StoreManagerInterface $stores,
        private readonly Statistics $statistics,
        private readonly Labels $labels
    ) {
    }

    public function build(Price | Decimal $filter, RequestInterface $request): ?array
    {
        $settings = $this->config->settings($filter);
        if ($settings === null) {
            return null;
        }
        $price = $filter instanceof Price;
        $code = $filter->getRequestVar();
        $rate = $price ? (float) $filter->getCurrencyRate() : 1.0;
        $rate = is_finite($rate) && $rate > 0 ? $rate : 1.0;
        $multi = $price && $this->config->multiPrice();
        $raw = $request->getParam($code);
        $intervals = $multi ? PriceUnion::parse($raw) : [];
        $selection = $intervals[0] ?? Bounds::parse(is_string($raw) ? explode(',', $raw, 2)[0] : null, !$price);
        $values = array_map(static fn (Bounds $bounds): string => $bounds->value(), $intervals);
        $convert = static fn (Bounds $bounds): Bounds => new Bounds(
            $bounds->from === null ? null : Bounds::format((float) $bounds->from * $rate),
            $bounds->to === null ? null : Bounds::format((float) $bounds->to * $rate)
        );
        $display = $selection === null ? new Bounds(null, null) : $convert($selection);
        $links = [];
        $endpoints = [];
        foreach ($filter->getItems() as $item) {
            $value = (string) $item->getValue();
            $bounds = Bounds::parse(str_replace('*', '', explode(',', $value, 2)[0]), !$price);
            if ($bounds === null) {
                continue;
            }
            $displayBounds = $convert($bounds);
            foreach ([$displayBounds->from, $displayBounds->to] as $endpoint) {
                if ($endpoint !== null) {
                    $endpoints[] = (float) $endpoint;
                }
            }
            $links[] = [
                'url' => $price && !$multi ? $item->getUrl() : $this->url->refinement([$code => $bounds->value()]),
                'label' => $this->labels->range($displayBounds, $settings, $price),
                'count' => (int) $item->getCount(),
            ];
        }
        $stats = $this->statistics->get($code);
        $window = $stats === null
            ? ($endpoints === [] ? null : [min($endpoints), max($endpoints)])
            : [$stats[0] * $rate, $stats[1] * $rate];
        if ($window === null && $price) {
            $collection = $filter->getLayer()->getProductCollection();
            if ($collection->getPricesCount() > 0) {
                $window = [(float) $collection->getMinPrice(), (float) $collection->getMaxPrice()];
            }
        }
        [$min, $max] = self::sliderBounds($window, $settings, $price);
        $mode = $settings['mode'];
        $currency = $price && $settings['unit'] === '' ? $this->stores->getStore()->getCurrentCurrencyCode() : '';
        return [
            'code' => $code,
            'name' => (string) $filter->getName(),
            'locale' => str_replace('_', '-', $this->locale->getLocale()),
            'step' => $settings['step'],
            'unit' => $settings['unit'],
            'unit_position' => $settings['unit_position'],
            'currency' => $currency,
            'hide_zero_fraction' => $settings['hide_zero_fraction'],
            'price' => $price,
            'price_tax_notice' => $price ? $this->config->priceTaxNotice() : null,
            'rate' => $rate,
            'from' => $display->from,
            'to' => $display->to,
            'min' => $min,
            'max' => $max,
            'input_min' => $settings['min'],
            'input_max' => $settings['max'],
            'slider' => in_array($mode, ['slider_fields', 'slider'], true) && $min !== null && $max !== null,
            'fields' => in_array($mode, ['slider_fields', 'fields'], true),
            'url' => $this->url->refinement([$code => null]),
            'appearance' => $this->config->appearance(),
            'color' => $this->config->color(),
            'existing' => count($values) < PriceUnion::LIMIT ? implode('|', $values) : '',
            'remove' => count($values) < 2 ? [] : array_map(fn (Bounds $bounds): array => [
                'url' => $this->url->refinement([$code => implode('|', array_diff($values, [$bounds->value()]))]),
                'label' => $this->labels->range($convert($bounds), $settings, true),
            ], $intervals),
            'intervals' => in_array($mode, ['intervals', 'slider_fields', 'slider'], true) ? $links : [],
        ];
    }

    public static function sliderBounds(?array $window, array $settings, bool $price): array
    {
        if ($window === null) {
            return [null, null];
        }
        [$min, $max] = $window;
        $min = $settings['min'] === null ? $min : max($min, (float) $settings['min']);
        $step = (float) $settings['step'];
        if ($max < $min) {
            return [null, null];
        }
        $steps = round(($max - $min) / $step, 8);
        // HTML range inputs can only land on step-aligned values. The price ceiling is exclusive.
        $max = $min + ($price ? floor($steps) + 1 : ceil($steps)) * $step;
        if ($settings['max'] !== null) {
            $lastStep = floor(round(((float) $settings['max'] - $min) / $step, 8));
            $max = min($max, $min + $lastStep * $step);
        }
        if ($min >= $max) {
            return [null, null];
        }
        return [Bounds::format($min), Bounds::format($max)];
    }
}
