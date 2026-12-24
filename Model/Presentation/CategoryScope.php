<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\Presentation;

final class CategoryScope
{
    public const FIELD = 'kk_categories';
    public const MAX_SELECTED = 20;
    public const BUCKET = 'kk_category_tree_availability';

    /** @var array<int, int>|null */
    public ?array $counts = null;

    public function __construct(
        public readonly array $selected,
        public readonly array $counted,
        public readonly bool $limited
    ) {
    }

    public static function selected(mixed $value, array $allowed): array
    {
        if (!is_string($value) && !is_int($value)) {
            return [];
        }
        $value = (string) $value;
        if (strlen($value) > self::MAX_SELECTED * 12 || substr_count($value, ',') >= self::MAX_SELECTED) {
            return [];
        }
        $ids = [];
        foreach (explode(',', $value) as $candidate) {
            if (ctype_digit($candidate) && strlen($candidate) <= 10 && (int) $candidate > 0) {
                $ids[(int) $candidate] = true;
            }
        }
        return array_values(array_intersect($allowed, array_keys($ids)));
    }

    public function toggle(int $id): ?array
    {
        if (in_array($id, $this->selected, true)) {
            return array_values(array_diff($this->selected, [$id]));
        }
        return count($this->selected) < self::MAX_SELECTED ? [...$this->selected, $id] : null;
    }

    public function build(array $body, bool $aggregate): array
    {
        $base = $body['query'] ?? ['match_all' => new \stdClass()];
        if ($this->selected !== []) {
            $body['query'] = ['bool' => [
                'must' => [$base],
                'filter' => [['terms' => ['category_ids' => $this->selected]]],
            ]];
        }
        if ($aggregate && $this->counted !== []) {
            $body['aggregations'][self::BUCKET] = [
                'global' => new \stdClass(),
                'aggs' => ['listing' => [
                    'filter' => $base,
                    'aggs' => ['counts' => ['terms' => [
                        'field' => 'category_ids',
                        'include' => $this->counted,
                        'size' => count($this->counted),
                    ]]],
                ]],
            ];
        }
        return $body;
    }

    public function receive(array $response): void
    {
        $buckets = $response['aggregations'][self::BUCKET]['listing']['counts']['buckets'] ?? null;
        if (!is_array($buckets)) {
            return;
        }
        $this->counts = array_fill_keys($this->counted, 0);
        foreach ($buckets as $bucket) {
            $id = (int) ($bucket['key'] ?? 0);
            if (isset($this->counts[$id])) {
                $this->counts[$id] = max(0, (int) ($bucket['doc_count'] ?? 0));
            }
        }
    }
}
