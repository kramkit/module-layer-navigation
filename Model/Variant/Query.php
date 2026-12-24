<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\Variant;

/**
 * Keep ordinary product counts and count matching variants once per distinct parent.
 * A configurable can also have a parent-only attribute used as an axis by another product.
 */
final class Query
{
    public function apply(array $body, array $axes, array $selected, array $all): array
    {
        $filters = [];
        foreach ($all as $code => $values) {
            foreach ($values as $value) {
                $operator = is_array($value) ? 'terms' : 'term';
                $filters[] = [$operator => [$code => $value]];
            }
        }

        $selected = array_intersect_key($selected, $axes);
        $children = $this->matchingChildren($selected);
        if ($selected !== []) {
            $filters[] = ['bool' => [
                'minimum_should_match' => 1,
                'should' => [
                    ['bool' => ['must_not' => [['terms' => [
                        Mapping::ATTRIBUTES => array_values(array_intersect_key($axes, $selected)),
                    ]]]]],
                    ['nested' => [
                        'path' => Mapping::VARIANTS,
                        'ignore_unmapped' => true,
                        'query' => $children,
                        'score_mode' => 'none',
                    ]],
                ],
            ]];
        }
        if ($filters !== []) {
            $body['query'] = ['bool' => ['must' => [$body['query']], 'filter' => $filters]];
        }

        foreach ($body['aggregations'] ?? [] as $bucket => $aggregation) {
            $field = $aggregation['terms']['field'] ?? '';
            if (!isset($axes[$field])) {
                continue;
            }
            $terms = $aggregation['terms'];
            $terms['field'] = Mapping::VARIANTS . '.' . $field;
            $body['aggregations'][$bucket] = [
                'filter' => ['match_all' => new \stdClass()],
                'aggs' => [
                    'kk_regular' => [
                        'filter' => ['bool' => ['must_not' => [['term' => [Mapping::ATTRIBUTES => $axes[$field]]]]]],
                        'aggs' => ['options' => $aggregation],
                    ],
                    'kk_children' => [
                        'nested' => ['path' => Mapping::VARIANTS],
                        'aggs' => ['matching' => [
                            'filter' => $children,
                            'aggs' => ['options' => [
                                'terms' => $terms,
                                'aggs' => ['parents' => ['reverse_nested' => new \stdClass()]],
                            ]],
                        ]],
                    ],
                ],
            ];
        }
        return $body;
    }

    public function merge(array $response): array
    {
        foreach ($response['aggregations'] ?? [] as $name => $aggregation) {
            if (!isset($aggregation['kk_regular'], $aggregation['kk_children'])) {
                continue;
            }
            $counts = [];
            foreach ($aggregation['kk_regular']['options']['buckets'] ?? [] as $bucket) {
                $counts[$bucket['key']] = (int) $bucket['doc_count'];
            }
            foreach ($aggregation['kk_children']['matching']['options']['buckets'] ?? [] as $bucket) {
                $key = $bucket['key'];
                $counts[$key] = ($counts[$key] ?? 0) + (int) ($bucket['parents']['doc_count'] ?? 0);
            }
            $buckets = [];
            foreach ($counts as $key => $count) {
                $buckets[] = ['key' => $key, 'doc_count' => $count];
            }
            $response['aggregations'][$name] = ['buckets' => $buckets];
        }
        return $response;
    }

    private function matchingChildren(array $selected): array
    {
        $filters = [];
        foreach ($selected as $code => $values) {
            $field = Mapping::VARIANTS . '.' . $code;
            $filters[] = ['bool' => [
                'minimum_should_match' => 1,
                'should' => [
                    ['bool' => ['must_not' => [['exists' => ['field' => $field]]]]],
                    ['terms' => [$field => $values]],
                ],
            ]];
        }
        return $filters ? ['bool' => ['filter' => $filters]] : ['match_all' => new \stdClass()];
    }
}
