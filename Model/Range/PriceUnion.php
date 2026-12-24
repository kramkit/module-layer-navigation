<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\Range;

use Magento\Elasticsearch\Model\Adapter\FieldMapperInterface;

final class PriceUnion
{
    public const FIELD = 'price.kramkit_union';
    public const LIMIT = 8;

    public function __construct(private readonly FieldMapperInterface $fields)
    {
    }

    /** @return list<Bounds> */
    public static function parse(mixed $raw): array
    {
        if (!is_string($raw) || strlen($raw) > 320 || (str_contains($raw, '|') && str_contains($raw, ','))) {
            return [];
        }
        $parts = explode('|', str_replace(',', '|', $raw));
        if (count($parts) > self::LIMIT) {
            return [];
        }
        $intervals = [];
        foreach ($parts as $part) {
            $bounds = Bounds::parse($part, false);
            if ($bounds === null) {
                return [];
            }
            $intervals[$bounds->value()] = $bounds;
        }
        return array_values($intervals);
    }

    /** @param list<Bounds> $intervals */
    public function apply(array $body, array $intervals): array
    {
        if ($intervals === []) {
            return $body;
        }
        $field = $this->fields->getFieldName('price');
        $should = [];
        foreach ($intervals as $bounds) {
            $range = [];
            if ($bounds->from !== null) {
                $range['gte'] = (float) $bounds->from;
            }
            if ($bounds->to !== null) {
                $inclusive = $bounds->from === $bounds->to || $bounds->to === '0';
                $range[$inclusive ? 'lte' : 'lt'] = (float) $bounds->to;
            }
            $should[] = ['range' => [$field => $range]];
        }
        $body['query'] = ['bool' => [
            'must' => [$body['query']],
            'filter' => [['bool' => ['should' => $should, 'minimum_should_match' => 1]]],
        ]];
        return $body;
    }
}
