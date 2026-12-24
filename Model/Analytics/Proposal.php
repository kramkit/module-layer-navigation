<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\Analytics;

use KramKit\LayerNavigation\Model\Management\Schema;
use KramKit\LayerNavigation\Model\Management\ScopeResolver;
use KramKit\LayerNavigation\Model\Management\Storage;
use Magento\Backend\Model\Session;
use Magento\Framework\Exception\InputException;
use stdClass;

final class Proposal
{
    private const SESSION_KEY = 'kramkit_usage_proposal';
    private const POSITIONS = ['sidebar' => 'side_position', 'top' => 'top_position'];

    public function __construct(
        private readonly Report $report,
        private readonly Storage $storage,
        private readonly ScopeResolver $scopes,
        private readonly Schema $schema,
        private readonly Session $session
    ) {
    }

    public function create(
        int $store,
        string $from,
        string $to,
        mixed $selection,
        int $category = 0,
        mixed $blocks = []
    ): array {
        $selection ??= [];
        if (!is_array($selection) || count($selection) > 25) {
            throw new InputException(__('Select options from at most 25 attributes.'));
        }
        if (!is_array($blocks) || array_diff_key($blocks, self::POSITIONS)) {
            throw new InputException(__('Choose a valid filter panel.'));
        }
        if (!$selection && !$blocks) {
            throw new InputException(__('Select filter options or filter blocks to preview their order.'));
        }
        $report = $this->report->read($store, $from, $to, $category);
        $scope = $this->scopes->resolve('stores', $report['store_code']);
        $this->storage->assertWritable('profiles', $scope);
        $existing = $this->storage->read('profiles', $scope);
        $groups = [];
        foreach ($selection as $id => $values) {
            $group = $report['groups'][$id] ?? null;
            if (!is_array($values) || count($values) < 2 || count($values) > 50 || !$group) {
                throw new InputException(__('Select at least two reported options for each chosen attribute.'));
            }
            $choices = [];
            foreach ($values as $value) {
                if (!is_string($value) || !ctype_digit($value) || !isset($group['options'][(int) $value])) {
                    throw new InputException(__('A selected option is outside the report.'));
                }
                $choices[(int) $value] = true;
            }
            if (count($choices) < 2) {
                throw new InputException(__('Select at least two different reported options.'));
            }
            $code = $group['code'];
            $groups[$code] = [
                'label' => $group['label'],
                'selected' => array_intersect_key($group['options'], $choices),
                'previous' => $existing->{$code}->option_order ?? [],
            ];
        }
        $preview = [
            'groups' => $groups, 'store' => $store, 'code' => $report['store_code'],
            'from' => $report['from'], 'to' => $report['to'],
            'category' => $category, 'blocks' => $this->blocks($blocks, $report['groups'], $existing),
            'token' => bin2hex(random_bytes(16)), 'expires' => time() + 900,
        ];
        $this->session->setData(self::SESSION_KEY, $preview);
        return $preview;
    }

    private function blocks(array $blocks, array $groups, stdClass $profiles): array
    {
        $positions = [];
        foreach ($blocks as $panel => $values) {
            if (!is_array($values) || count($values) < 2 || count($values) > 25) {
                throw new InputException(__('Select between 2 and 25 filters in each panel you want to reorder.'));
            }
            $chosen = [];
            foreach ($values as $id) {
                if (!is_string($id) || !ctype_digit($id) || !isset($groups[(int) $id]['panels'][$panel])) {
                    throw new InputException(__('A selected filter is outside the report or the chosen panel.'));
                }
                $chosen[(int) $id] = true;
            }
            if (count($chosen) < 2) {
                throw new InputException(__('Select at least two different reported filters per panel.'));
            }
            $ranked = array_intersect_key($groups, $chosen);
            $slots = array_map(static fn (array $row): int => $row['panels'][$panel], $ranked);
            sort($slots, SORT_NUMERIC);
            $slots = self::orderedSlots($slots);
            $key = self::POSITIONS[$panel];
            foreach ($ranked as $id => $group) {
                $code = $group['code'];
                $positions[$panel][$code] = [
                    'id' => $id, 'label' => $group['label'], 'uses' => $group['uses'],
                    'effective' => $group['panels'][$panel], 'current' => $profiles->{$code}->{$key} ?? null,
                    'position' => array_shift($slots),
                ];
            }
        }
        return $positions;
    }

    public static function orderedSlots(array $slots): array
    {
        $previous = -1;
        $positions = [];
        foreach ($slots as $position) {
            if ($previous === PHP_INT_MAX) {
                return range(0, count($slots) - 1);
            }
            $previous = max($position, $previous + 1);
            $positions[] = $previous;
        }
        return $positions;
    }

    public function apply(mixed $token): array
    {
        $preview = $this->session->getData(self::SESSION_KEY);
        if (
            !is_string($token) || !$preview || $preview['expires'] < time()
            || !hash_equals($preview['token'], $token)
        ) {
            throw new InputException(__('Preview the selected options again before applying the order.'));
        }
        $scope = $this->scopes->resolve('stores', $preview['code']);
        if ($scope->id !== $preview['store']) {
            throw new InputException(__('The preview store no longer matches.'));
        }
        $this->storage->write($scope, function () use ($scope, $preview): array {
            $map = $this->storage->read('profiles', $scope);
            $current = $this->report->read(
                $preview['store'],
                $preview['from'],
                $preview['to'],
                $preview['category'] ?? 0
            );
            foreach ($preview['groups'] as $code => $group) {
                $profile = $map->{$code} ?? new stdClass();
                if (!$profile instanceof stdClass || ($profile->option_order ?? []) !== $group['previous']) {
                    throw new InputException(__('The profile order changed. Generate a fresh preview.'));
                }
                $currentGroup = array_filter(
                    $current['groups'],
                    static fn (array $row): bool => $row['code'] === $code
                );
                $currentOptions = (reset($currentGroup) ?: [])['options'] ?? [];
                if (array_diff_key($group['selected'], $currentOptions)) {
                    throw new InputException(__('A previewed option changed. Generate a fresh preview.'));
                }
                $profile->option_order = OptionOrder::merge($group['previous'], array_keys($group['selected']));
                $map->{$code} = $profile;
            }
            foreach ($preview['blocks'] ?? [] as $panel => $blocks) {
                $key = self::POSITIONS[$panel];
                foreach ($blocks as $code => $change) {
                    $group = $current['groups'][$change['id']] ?? [];
                    $profile = $map->{$code} ?? new stdClass();
                    if (
                        !$profile instanceof stdClass || ($profile->{$key} ?? null) !== $change['current']
                        || ($group['code'] ?? null) !== $code
                        || ($group['panels'][$panel] ?? null) !== $change['effective']
                    ) {
                        throw new InputException(__('The filter panel changed. Generate a fresh preview.'));
                    }
                    $profile->{$key} = $change['position'];
                    $map->{$code} = $profile;
                }
            }
            $this->schema->validate('profiles', $map);
            return ['profiles' => $map];
        });
        $this->session->unsetData(self::SESSION_KEY);
        return [
            'store_id' => $preview['store'], 'from' => $preview['from'], 'to' => $preview['to'],
            'category_id' => $preview['category'] ?? 0,
        ];
    }
}
