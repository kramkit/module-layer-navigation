<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\Content;

use InvalidArgumentException;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;

final class Settings
{
    private array $decoded = [];

    public function __construct(private readonly ScopeConfigInterface $scope)
    {
    }

    public function enabled(): bool
    {
        return $this->scope->isSetFlag(Rules::PATH . 'enabled', ScopeInterface::SCOPE_STORE);
    }

    public function get(string $field, ?int $storeId = null): array
    {
        $raw = $this->scope->getValue(Rules::PATH . $field, ScopeInterface::SCOPE_STORE, $storeId);
        $value = is_string($raw) ? trim($raw) : '';
        $cacheKey = ($storeId ?? 'current') . ':' . $field;
        if (($this->decoded[$cacheKey]['raw'] ?? null) !== $value) {
            try {
                $records = Rules::decode($field, $value);
            } catch (InvalidArgumentException) {
                $records = [];
            }
            $this->decoded[$cacheKey] = ['raw' => $value, 'records' => $records];
        }
        return $this->decoded[$cacheKey]['records'];
    }

    public function nofollow(string $code, bool $default = true): bool
    {
        $mode = $this->linkMode($code, $default);
        return is_bool($mode) ? $mode : $default;
    }

    public function linkMode(string $code, bool $default = true): bool|string
    {
        if (!$this->enabled()) {
            return $default;
        }
        $seo = $this->get('seo');
        return $seo['attributes'][$code]['nofollow'] ?? $seo['nofollow'] ?? $default;
    }

    public function featured(string $code): array
    {
        if (!$this->enabled()) {
            return [];
        }
        $records = $this->get('options');
        return array_column(array_filter($records, static fn (array $record): bool =>
            $record['attribute'] === $code && ($record['featured'] ?? false)), 'option');
    }
}
