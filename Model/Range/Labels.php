<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\Range;

use Magento\Framework\Locale\ResolverInterface;
use Magento\Framework\Pricing\PriceCurrencyInterface;
use Magento\Store\Model\StoreManagerInterface;
use NumberFormatter;

class Labels
{
    public function __construct(
        private readonly ResolverInterface $locale,
        private readonly StoreManagerInterface $stores,
        private readonly PriceCurrencyInterface $currency
    ) {
    }

    public function number(string $value, array $settings, bool $price = false): string
    {
        $amount = (float) $value;
        $nativeCurrency = $price && $settings['unit'] === '';
        if ($nativeCurrency && !$settings['hide_zero_fraction']) {
            return (string) $this->currency->format($amount, false);
        }
        $formatter = new NumberFormatter(
            $this->locale->getLocale(),
            $nativeCurrency ? NumberFormatter::CURRENCY : NumberFormatter::DECIMAL
        );
        $formatter->setAttribute(NumberFormatter::MIN_FRACTION_DIGITS, $settings['hide_zero_fraction'] ? 0 : 2);
        $formatter->setAttribute(NumberFormatter::MAX_FRACTION_DIGITS, $nativeCurrency ? 2 : 4);
        $formatted = $nativeCurrency
            ? $formatter->formatCurrency($amount, $this->stores->getStore()->getCurrentCurrencyCode())
            : $formatter->format($amount);
        $number = $formatted === false ? $value : $formatted;
        $unit = $settings['unit'];
        if ($unit === '') {
            return $number;
        }
        return $settings['unit_position'] === 'before' ? $unit . ' ' . $number : $number . ' ' . $unit;
    }

    public function range(Bounds $bounds, array $settings, bool $price = false): string
    {
        $from = $bounds->from === null ? null : $this->number($bounds->from, $settings, $price);
        $to = $bounds->to === null ? null : $this->number($bounds->to, $settings, $price);
        return (string) match (true) {
            $from === null => __('Up to %1', $to),
            $to === null => __('From %1', $from),
            $bounds->from === $bounds->to => $from,
            $price => __('%1 to under %2', $from, $to),
            default => __('%1 to %2', $from, $to),
        };
    }
}
