<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model;

use InvalidArgumentException;
use KramKit\LayerNavigation\Model\Profile\Definition;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;

final class Config
{
    private const PATH = 'kramkit_navigation/general/';
    private ?string $profileValue = null;
    private array $profiles = [];

    public function __construct(private readonly ScopeConfigInterface $scope)
    {
    }

    public function isEnabled(?int $storeId = null): bool
    {
        return $this->scope->isSetFlag(self::PATH . 'enabled', ScopeInterface::SCOPE_STORE, $storeId);
    }

    public function isMultiselect(string $code): bool
    {
        return $this->selectionMode($code) !== 'single';
    }

    public function selectionMode(string $code): string
    {
        $mode = $this->profile($code)['mode'] ?? 'inherit';
        if ($mode !== 'inherit') {
            return $mode;
        }
        $global = $this->value('multi_mode');
        if (
            $global === 'all' || ($global === 'selected'
            && in_array($code, explode(',', $this->value('multi_attributes')), true))
        ) {
            return 'any';
        }
        return 'single';
    }

    public function profile(string $code, ?int $storeId = null): array
    {
        return $this->profiles($storeId)[$code] ?? [];
    }

    /** @return array<string, array<string, mixed>> */
    public function profiles(?int $storeId = null): array
    {
        $value = $this->profileSetting('attributes', $storeId);
        if ($this->profileValue !== $value) {
            $this->profileValue = $value;
            try {
                $this->profiles = Definition::decode($value);
            } catch (InvalidArgumentException) {
                $this->profiles = [];
            }
        }
        return $this->profiles;
    }

    public function specialEnabled(string $code, ?int $storeId = null): bool
    {
        return match ($this->profile($code, $storeId)['enabled'] ?? 'inherit') {
            'yes' => true,
            'no' => false,
            default => $this->scope->isSetFlag(
                'kramkit_navigation/special/' . $code,
                ScopeInterface::SCOPE_STORE,
                $storeId
            ),
        };
    }

    public function requiresPositiveQuantity(): bool
    {
        return $this->scope->isSetFlag(Special\SalableQuantity::PATH, ScopeInterface::SCOPE_STORE);
    }

    public function searchThreshold(): int
    {
        return max(0, (int) $this->value('search_threshold'));
    }

    public function visibleLimit(): int
    {
        return max(0, (int) $this->value('visible_limit'));
    }

    public function showCounts(bool $default, array $profile = []): bool
    {
        return $this->flag($profile['counts'] ?? 'inherit', match ($this->value('show_counts')) {
            'yes' => true,
            'no' => false,
            default => $default,
        });
    }

    public function swatches(array $profile = []): bool
    {
        return $this->flag(
            $profile['swatches'] ?? 'inherit',
            $this->scope->isSetFlag(self::PATH . 'swatches', ScopeInterface::SCOPE_STORE)
        );
    }

    public function sort(array $profile = []): string
    {
        return ($profile['sort'] ?? 'inherit') === 'inherit' ? $this->value('sort') : $profile['sort'];
    }

    public function listSize(array $profile): string
    {
        $size = ($profile['list_size'] ?? 'inherit') === 'inherit'
            ? $this->profileSetting('list_size')
            : $profile['list_size'];
        return in_array($size, ['compact', 'regular', 'tall'], true) ? $size : '';
    }

    public function showHelp(): bool
    {
        return $this->scope->isSetFlag('kramkit_navigation/profiles/show_help', ScopeInterface::SCOPE_STORE);
    }

    public function stateLimit(): int
    {
        return max(0, (int) $this->profileSetting('state_limit'));
    }

    private function flag(string $override, bool $default): bool
    {
        return match ($override) {
            'yes' => true,
            'no' => false,
            default => $default,
        };
    }

    private function profileSetting(string $field, ?int $storeId = null): string
    {
        return (string) $this->scope->getValue(
            'kramkit_navigation/profiles/' . $field,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    private function value(string $key): string
    {
        return (string) $this->scope->getValue(self::PATH . $key, ScopeInterface::SCOPE_STORE);
    }
}
