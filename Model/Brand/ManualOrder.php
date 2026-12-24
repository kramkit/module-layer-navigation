<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\Brand;

final class ManualOrder
{
    public const OPTION = 'kk_brand_position';
    public const CRITERION = 'kk_brand_sort_scope';

    public function __construct(private readonly array $positions)
    {
    }

    public function apply(array $body): array
    {
        if ($this->positions === []) {
            return $body;
        }
        $functions = [];
        $weight = count($this->positions) + 1;
        foreach ($this->positions as $id) {
            $functions[] = ['filter' => ['ids' => ['values' => [(string) $id]]], 'weight' => $weight--];
        }
        $functions[] = ['filter' => ['match_all' => new \stdClass()], 'weight' => 1];
        $body['query'] = ['function_score' => [
            'query' => $body['query'] ?? ['match_all' => new \stdClass()],
            'functions' => $functions,
            'score_mode' => 'first',
            'boost_mode' => 'replace',
        ]];
        $body['sort'] = [['_score' => ['order' => 'desc']], ...($body['sort'] ?? [])];
        return $body;
    }
}
