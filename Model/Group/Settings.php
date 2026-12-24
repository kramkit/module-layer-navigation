<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\Group;

use InvalidArgumentException;
use KramKit\LayerNavigation\Model\Config;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\StoreManagerInterface;

final class Settings
{
    private array $cache = [];

    public function __construct(
        private readonly ScopeConfigInterface $scope,
        private readonly Config $navigation,
        private readonly StoreManagerInterface $stores
    ) {
    }

    public function all(?int $storeId = null): array
    {
        if (!$this->scope->isSetFlag(Rules::PATH . 'enabled', ScopeInterface::SCOPE_STORE, $storeId)) {
            return [];
        }
        $raw = $this->scope->getValue(Rules::PATH . 'groups', ScopeInterface::SCOPE_STORE, $storeId);
        $key = $storeId ?? 'current';
        if (!isset($this->cache[$key]) || $this->cache[$key]['raw'] !== $raw) {
            try {
                $records = Rules::decode(is_string($raw) ? trim($raw) : '');
            } catch (InvalidArgumentException) {
                $records = [];
            }
            $this->cache[$key] = ['raw' => $raw, 'records' => $records];
        }
        $records = $this->cache[$key]['records'];
        if ($records === []) {
            return [];
        }
        $code = (string) $this->stores->getStore($storeId)->getCode();
        $active = [];
        foreach ($records as $attribute => $groups) {
            foreach ($groups as $id => $row) {
                if ($row['enabled']) {
                    $row['label'] = $row['labels'][$code] ?? $row['label'];
                    $active[$attribute][$id] = $row;
                }
            }
        }
        return $active;
    }

    public function forAttribute(string $code): array
    {
        $records = $this->all()[$code] ?? [];
        return $records !== [] && $this->navigation->isMultiselect($code) ? $records : [];
    }

    public function matches(string $code, array $ids): array
    {
        return array_filter(
            $this->forAttribute($code),
            static fn (array $rule): bool => array_diff($rule['members'], $ids) === []
        );
    }
}
