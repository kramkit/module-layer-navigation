<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\Analytics;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;

final class Settings
{
    private const PATH = 'kramkit_navigation/analytics/';

    public function __construct(private readonly ScopeConfigInterface $config)
    {
    }

    public function enabled(int $store): bool
    {
        return $store > 0
            && $this->config->isSetFlag(self::PATH . 'enabled', ScopeInterface::SCOPE_STORE, $store)
            && $this->config->isSetFlag('kramkit_navigation/general/enabled', ScopeInterface::SCOPE_STORE, $store);
    }

    public function adaptive(int $store): bool
    {
        return $this->enabled($store)
            && $this->config->isSetFlag(self::PATH . 'adaptive_order', ScopeInterface::SCOPE_STORE, $store);
    }

    public function minimumUses(int $store): int
    {
        return $this->number('minimum_uses', $store, 20, 5, 10000);
    }

    public function sessions(int $store): bool
    {
        return $this->enabled($store)
            && $this->config->isSetFlag(self::PATH . 'sessions', ScopeInterface::SCOPE_STORE, $store);
    }

    public function retention(int $store): int
    {
        return $this->number('retention_days', $store, 30, 7, 90);
    }

    public function optionLimit(int $store): int
    {
        return $this->number('report_option_limit', $store, 10, 2, 50);
    }

    private function number(string $key, int $store, int $default, int $min, int $max): int
    {
        $value = (string) $this->config->getValue(self::PATH . $key, ScopeInterface::SCOPE_STORE, $store);
        return ctype_digit($value) && (int) $value >= $min && (int) $value <= $max ? (int) $value : $default;
    }
}
