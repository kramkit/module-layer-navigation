<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\FriendlyUrl;

use InvalidArgumentException;
use KramKit\LayerNavigation\Model\Config;
use KramKit\LayerNavigation\Model\Content\Settings as Content;
use KramKit\LayerNavigation\Model\Group\Settings as GroupSettings;
use Magento\Catalog\Model\ResourceModel\Product\Attribute\CollectionFactory;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;

final class Settings
{
    private array $cache = [];
    private array $rules = [];

    public function __construct(
        private readonly ScopeConfigInterface $scope,
        private readonly Config $navigation,
        private readonly Content $content,
        private readonly GroupSettings $groups,
        private readonly CollectionFactory $attributes
    ) {
    }

    public function codec(?int $storeId = null, ?string $path = null): ?Codec
    {
        $enabled = $storeId === null
            ? $this->navigation->isEnabled()
            : $this->scope->isSetFlag('kramkit_navigation/general/enabled', ScopeInterface::SCOPE_STORE, $storeId);
        if (!$enabled || !$this->scope->isSetFlag(Syntax::PATH . 'enabled', ScopeInterface::SCOPE_STORE, $storeId)) {
            return null;
        }
        $value = $this->scope->getValue(Syntax::PATH . 'rules', ScopeInterface::SCOPE_STORE, $storeId);
        $key = $storeId ?? 'current';
        $settings = $this->rules($key, $value);
        if ($settings === null) {
            return null;
        }
        if ($path !== null && !str_contains($path, '/' . $settings['key'] . '/')) {
            return null;
        }
        $records = $this->content->get('options', $storeId);
        $groupRecords = $this->groups->all($storeId);
        $previous = $this->cache[$key] ?? null;
        if (
            $previous !== null && $previous['value'] === $value && $previous['records'] === $records
            && $previous['groups'] === $groupRecords
        ) {
            return $previous['codec'];
        }
        $settings['attributes'] = $this->attributeAliases($settings);
        if ($settings['attributes'] === []) {
            return null;
        }
        $aliases = [];
        foreach ($records as $record) {
            if (!isset($settings['attributes'][$record['attribute']])) {
                continue;
            }
            $alias = Syntax::slug($record['alias'] ?? null, $settings['slug_replacement']);
            if ($alias !== null && !preg_match('/^o[0-9]+$/D', $alias)) {
                $aliases[$record['attribute']][$record['option']] = $alias;
            }
        }
        foreach (array_intersect_key($settings['option_aliases'], $settings['attributes']) as $code => $overrides) {
            $aliases[$code] = array_replace($aliases[$code] ?? [], $overrides);
        }
        foreach ($aliases as &$map) {
            $duplicates = array_count_values($map);
            $map = array_filter($map, static fn (string $alias): bool => $duplicates[$alias] === 1);
        }
        unset($map);
        $groups = [];
        foreach (array_intersect_key($groupRecords, $settings['attributes']) as $code => $rows) {
            if ($storeId === null && !$this->navigation->isMultiselect($code)) {
                continue;
            }
            foreach ($rows as $row) {
                $slug = Syntax::slug($row['alias'], $settings['slug_replacement']);
                if ($slug === null) {
                    continue;
                }
                $alias = 'g-' . $slug;
                if (!in_array($alias, $aliases[$code] ?? [], true)) {
                    $groups[$code][$alias][] = $row['members'];
                }
            }
        }
        foreach ($groups as &$map) {
            $map = array_filter(array_map(
                static fn (array $matches): ?array => count($matches) === 1 ? $matches[0] : null,
                $map
            ));
        }
        unset($map);
        $codec = new Codec($settings, $aliases, $groups);
        $this->cache[$key] = ['value' => $value, 'records' => $records, 'groups' => $groupRecords, 'codec' => $codec];
        return $codec;
    }

    private function rules(int|string $key, mixed $value): ?array
    {
        if (!isset($this->rules[$key]) || $this->rules[$key]['value'] !== $value) {
            try {
                $settings = Syntax::config(is_string($value) ? trim($value) : '');
            } catch (InvalidArgumentException) {
                $settings = null;
            }
            $this->rules[$key] = ['value' => $value, 'settings' => $settings];
        }
        return $this->rules[$key]['settings'];
    }

    private function attributeAliases(array $settings): array
    {
        $aliases = $settings['attributes'];
        if ($settings['attribute_default'] !== 'friendly') {
            return $aliases;
        }
        $reserved = array_fill_keys(array_keys($aliases), true)
            + array_fill_keys($settings['disabled_attributes'], true);
        $used = array_fill_keys(array_values($aliases), true);
        $attributes = $this->attributes->create()
            ->addIsFilterableFilter()
            ->addFieldToFilter('main_table.frontend_input', ['in' => ['select', 'multiselect', 'boolean']])
            ->setOrder('main_table.attribute_code', 'ASC');
        foreach ($attributes->getColumnValues('attribute_code') as $code) {
            if (!Syntax::attribute($code) || isset($reserved[$code])) {
                continue;
            }
            $alias = Syntax::slug($code, $settings['slug_replacement']);
            if ($alias !== null && !isset($used[$alias])) {
                $aliases[$code] = $alias;
                $used[$alias] = true;
            }
        }
        return $aliases;
    }
}
