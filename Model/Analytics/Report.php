<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\Analytics;

use DateTimeImmutable;
use DateTimeZone;
use KramKit\LayerNavigation\Model\Config as NavigationConfig;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\ResourceModel\Eav\Attribute;
use Magento\Eav\Model\Config;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Exception\InputException;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\StoreManagerInterface;

final class Report
{
    public function __construct(
        private readonly Usage $usage,
        private readonly Settings $settings,
        private readonly Config $eav,
        private readonly StoreManagerInterface $stores,
        private readonly NavigationConfig $navigation,
        private readonly ScopeConfigInterface $config
    ) {
    }

    public function read(int $store, string $from = '', string $to = '', int $category = 0): array
    {
        if ($store < 1) {
            throw new InputException(__('Select a storefront.'));
        }
        if ($category < 0) {
            throw new InputException(__('Choose a positive category ID or enter 0 for all listings.'));
        }
        $storeModel = $this->stores->getStore($store);
        $today = Usage::today();
        $earliest = $today->modify('-89 days');
        $first = $from === '' ? $today->modify('-6 days') : $this->date($from);
        $last = $to === '' ? $today : $this->date($to);
        if ($first < $earliest || $first > $last || $last > $today) {
            throw new InputException(__('Choose an ordered date range within the last 90 UTC days.'));
        }
        $from = $first->format('Y-m-d');
        $to = $last->format('Y-m-d');
        $limit = $this->settings->optionLimit($store);
        $defaultPlacement = (string) $this->config->getValue(
            'kramkit_navigation/presentation/placement',
            ScopeInterface::SCOPE_STORE,
            $store
        );
        if (!in_array($defaultPlacement, ['sidebar', 'top', 'both'], true)) {
            $defaultPlacement = 'sidebar';
        }
        $profiles = $this->navigation->profiles($store);
        $groups = $attributeData = [];
        foreach ($this->usage->report($store, $from, $to, $category) as $row) {
            $id = (int) $row['attribute_id'];
            $attribute = $this->attribute($attributeData, $id, $store);
            $option = (int) $row['option_id'];
            if (!$attribute || !isset($attribute['labels'][$option])) {
                continue;
            }
            $profile = $profiles[$attribute['code']] ?? [];
            $groups[$id] ??= [
                'code' => $attribute['code'], 'label' => $attribute['label'], 'uses' => 0, 'options' => [],
                'panels' => $this->panels($profile, $defaultPlacement, $attribute['position']),
            ];
            $groups[$id]['uses'] += (int) $row['uses'];
            if (count($groups[$id]['options']) < $limit) {
                $groups[$id]['options'][$option] = [
                    'label' => $attribute['labels'][$option], 'uses' => (int) $row['uses'],
                ];
            }
        }
        uasort($groups, static fn (array $a, array $b): int => $b['uses'] <=> $a['uses'] ?: $a['code'] <=> $b['code']);
        return [
            'store' => $store,
            'store_code' => $storeModel->getCode(),
            'from' => $from,
            'to' => $to,
            'category' => $category,
            'sessions' => $this->settings->sessions($store) ? $this->usage->sessions($store, $category) : null,
            'groups' => $groups,
            'sets' => $this->sets($store, $from, $to, $category, $attributeData),
            'empty_results' => $this->emptyResults(
                (int) $storeModel->getWebsiteId(),
                $store,
                $from,
                $to,
                $category,
                $today,
                $attributeData
            ),
            'enabled' => $this->settings->enabled($store),
            'retention' => $this->settings->retention($store),
        ];
    }

    private function attribute(array &$cache, int $id, int $store): ?array
    {
        if (!array_key_exists($id, $cache)) {
            $attribute = $this->eav->getAttribute(Product::ENTITY, $id);
            $cache[$id] = $attribute instanceof Attribute && $attribute->getId() && Attributes::supports($attribute)
                ? [
                    'code' => (string) $attribute->getAttributeCode(),
                    'label' => (string) $attribute->getStoreLabel($store),
                    'labels' => Attributes::labels($attribute, $store),
                    'position' => (int) $attribute->getPosition(),
                ] : null;
        }
        return $cache[$id];
    }

    private function panels(array $profile, string $default, int $position): array
    {
        if (($profile['visibility'] ?? 'show') === 'hide') {
            return [];
        }
        $placement = $profile['placement'] ?? 'inherit';
        $placement = $placement === 'inherit' ? $default : $placement;
        $positions = [];
        foreach (['sidebar' => 'side_position', 'top' => 'top_position'] as $panel => $key) {
            if ($placement === 'both' || $placement === $panel) {
                $positions[$panel] = $profile[$key] ?? $profile['position'] ?? $position;
            }
        }
        return $positions;
    }

    private function sets(int $store, string $from, string $to, int $category, array &$attributes): array
    {
        $sets = [];
        foreach ($this->usage->sets($store, $from, $to, $category) as $row) {
            $selection = [];
            foreach (explode(',', (string) $row['selection']) as $pair) {
                if (!preg_match('/^([1-9][0-9]*):([1-9][0-9]*)$/D', $pair, $ids)) {
                    continue 2;
                }
                $attribute = $this->attribute($attributes, (int) $ids[1], $store);
                $option = $attribute['labels'][(int) $ids[2]] ?? null;
                if ($option === null) {
                    continue 2;
                }
                $selection[] = ['attribute' => $attribute['label'], 'option' => $option];
            }
            $sets[] = ['options' => $selection, 'uses' => (int) $row['uses']];
        }
        return $sets;
    }

    private function emptyResults(
        int $website,
        int $store,
        string $from,
        string $to,
        int $category,
        DateTimeImmutable $today,
        array &$attributes
    ): array {
        $totals = $selected = [];
        foreach ($this->stores->getStores() as $storeView) {
            if ((int) $storeView->getWebsiteId() !== $website) {
                continue;
            }
            $id = (int) $storeView->getId();
            $retention = $this->settings->retention($id);
            $start = max($from, $today->modify('-' . ($retention - 1) . ' days')->format('Y-m-d'));
            if ($start > $to) {
                continue;
            }
            $counts = $this->usage->emptyResults($website, $id, $start, $to, $category);
            foreach ($counts as $attribute => $uses) {
                $totals[$attribute] = ($totals[$attribute] ?? 0) + (int) $uses;
            }
            if ($id === $store) {
                $selected = $counts;
            }
        }
        $rows = [];
        foreach ($totals as $id => $uses) {
            $attribute = $this->attribute($attributes, (int) $id, $store);
            if ($attribute) {
                $rows[] = [
                    'code' => $attribute['code'],
                    'label' => $attribute['label'],
                    'store_uses' => (int) ($selected[$id] ?? 0),
                    'website_uses' => $uses,
                ];
            }
        }
        usort($rows, static fn (array $a, array $b): int =>
            $b['website_uses'] <=> $a['website_uses'] ?: $a['code'] <=> $b['code']);
        return $rows;
    }

    private function date(string $value): DateTimeImmutable
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value)) {
            $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value, new DateTimeZone('UTC'));
            if ($date && $date->format('Y-m-d') === $value) {
                return $date;
            }
        }
        throw new InputException(__('Use a valid date in YYYY-MM-DD format.'));
    }
}
