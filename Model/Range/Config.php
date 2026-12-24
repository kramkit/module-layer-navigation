<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\Range;

use InvalidArgumentException;
use JsonException;
use KramKit\LayerNavigation\Model\Config as NavigationConfig;
use Magento\Catalog\Model\Layer\Filter\FilterInterface;
use Magento\CatalogSearch\Model\Layer\Filter\Decimal;
use Magento\CatalogSearch\Model\Layer\Filter\Price;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;

final class Config
{
    private const PATH = 'kramkit_navigation/range/';
    private const DISPLAY_EXCLUDING_TAX = 1;
    private const DISPLAY_INCLUDING_TAX = 2;
    private const DISPLAY_BOTH = 3;

    public function __construct(
        private readonly ScopeConfigInterface $scope,
        private readonly NavigationConfig $navigation
    ) {
    }

    public function settings(FilterInterface $filter): ?array
    {
        if (!$this->navigation->isEnabled()) {
            return null;
        }
        if ($filter instanceof Price) {
            if (!$this->priceEnabled()) {
                return null;
            }
            $step = Bounds::number($this->value('price_step'));

            $min = Bounds::number($this->value('price_min'));
            $max = Bounds::number($this->value('price_max'));
            $mode = $this->value('price_mode');
            return [
                'min' => $min !== null && (float) $min >= 0 ? $min : null,
                'max' => $max !== null && (float) $max >= 0 ? $max : null,
                'step' => (float) $step > 0 ? $step : '0.01',
                'unit' => trim($this->value('price_unit')),
                'unit_position' => $this->value('price_unit_position') === 'before' ? 'before' : 'after',
                'hide_zero_fraction' => $this->value('price_hide_zero_fraction') === '1',
                'mode' => in_array($mode, DisplayMode::MODES, true) ? $mode : 'slider_fields',
            ];
        }
        if (!$filter instanceof Decimal || $filter->getAttributeModel()->getBackendType() !== 'decimal') {
            return null;
        }

        try {
            return $this->decimal()[$filter->getRequestVar()] ?? null;
        } catch (InvalidArgumentException | JsonException) {
            return null;
        }
    }

    public function multiPrice(): bool
    {
        return $this->value('price_multi') === '1';
    }

    public function appearance(): string
    {
        $style = $this->value('appearance');
        return in_array($style, ['accent', 'improved', 'gradient', 'light', 'dark'], true) ? $style : 'default';
    }

    public function color(): string
    {
        $color = trim($this->value('color'));
        return preg_match('/^#[a-fA-F0-9]{6}$/D', $color) ? $color : '';
    }

    public function decimal(): array
    {
        return self::decimalSettings($this->value('decimal'));
    }

    public function priceEnabled(): bool
    {
        return $this->scope->isSetFlag(self::PATH . 'price_enabled', ScopeInterface::SCOPE_STORE);
    }

    public function priceTaxNotice(): ?string
    {
        $scope = ScopeInterface::SCOPE_STORE;
        $display = (int) $this->scope->getValue('tax/display/type', $scope);
        if (!in_array($display, [self::DISPLAY_EXCLUDING_TAX, self::DISPLAY_INCLUDING_TAX, self::DISPLAY_BOTH], true)) {
            return null;
        }
        if (!$this->scope->isSetFlag('tax/calculation/price_includes_tax', $scope)) {
            return $display === self::DISPLAY_EXCLUDING_TAX
                ? null
                : (string) __('The price filter uses prices before tax.');
        }
        if (
            $display === self::DISPLAY_INCLUDING_TAX
            && $this->scope->isSetFlag('tax/calculation/cross_border_trade_enabled', $scope)
        ) {
            return null;
        }

        return (string) __('The price filter uses catalog prices entered including tax. Displayed prices may vary.');
    }

    public static function decimalSettings(string $value): array
    {
        $value = trim($value);
        if ($value === '') {
            return [];
        }
        $config = json_decode($value, true, 5, JSON_THROW_ON_ERROR);
        if (!str_starts_with($value, '{') || !is_array($config) || count($config) > 30) {
            throw new InvalidArgumentException('Enter an object with up to 30 decimal attribute codes.');
        }

        $settings = [];
        foreach ($config as $code => $row) {
            if (
                !preg_match('/^[a-z][a-z0-9_]{0,59}$/D', (string) $code) || !is_array($row)
                || array_diff(array_keys($row), ['min', 'max', 'step', 'unit', 'unit_position', 'hide_zero_fraction',
                    'mode'])
            ) {
                throw new InvalidArgumentException('Use decimal attribute codes with min, max, step, or unit fields.');
            }
            $min = Bounds::number($row['min'] ?? null);
            $max = Bounds::number($row['max'] ?? null);
            $step = Bounds::number($row['step'] ?? '0.1');
            $unit = $row['unit'] ?? '';
            $position = $row['unit_position'] ?? 'after';
            $hide = $row['hide_zero_fraction'] ?? true;
            $mode = $row['mode'] ?? 'slider_fields';
            if (
                (isset($row['min']) && $min === null) || (isset($row['max']) && $max === null)
                || ($min !== null && $max !== null && (float) $min >= (float) $max)
                || $step === null || (float) $step <= 0 || !is_string($unit)
                || strlen($unit) > 48 || preg_match('/[\p{Cc}\p{Cf}]/u', $unit)
                || !in_array($position, ['before', 'after'], true) || !is_bool($hide)
                || !in_array($mode, DisplayMode::MODES, true)
            ) {
                throw new InvalidArgumentException('Use ordered numeric bounds, a positive step and a short unit.');
            }
            $settings[$code] = [
                'min' => $min, 'max' => $max, 'step' => $step, 'unit' => trim($unit),
                'unit_position' => $position, 'hide_zero_fraction' => $hide, 'mode' => $mode,
            ];
        }

        return $settings;
    }

    private function value(string $key): string
    {
        return (string) $this->scope->getValue(self::PATH . $key, ScopeInterface::SCOPE_STORE);
    }
}
