<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\Range;

use InvalidArgumentException;
use JsonException;
use KramKit\LayerNavigation\Model\RequestResetInterface;
use Magento\Elasticsearch\Model\Adapter\FieldMapperInterface;

class Statistics implements RequestResetInterface
{
    private const PREFIX = 'kk_range_stats_';
    private array $bounds = [];

    public function __construct(
        private readonly Config $config,
        private readonly FieldMapperInterface $fields
    ) {
    }

    // phpcs:ignore PSR2.Methods.MethodDeclaration.Underscore -- Magento request lifecycle.
    public function _resetState(): void
    {
        $this->bounds = [];
    }

    public function add(array $body, array $buckets): array
    {
        try {
            $attributes = array_keys($this->config->decimal());
        } catch (InvalidArgumentException | JsonException) {
            $attributes = [];
        }
        if ($this->config->priceEnabled()) {
            $attributes[] = 'price';
        }
        $available = array_map(static fn ($bucket): string => (string) $bucket->getField(), $buckets);
        foreach (array_unique(array_intersect($attributes, $available)) as $attribute) {
            $body['aggregations'][self::PREFIX . $attribute] = [
                'stats' => ['field' => $this->fields->getFieldName($attribute)],
            ];
        }
        return $body;
    }

    public function capture(array $response): void
    {
        foreach ($response['aggregations'] ?? [] as $key => $stats) {
            if (str_starts_with($key, self::PREFIX)) {
                $attribute = substr($key, strlen(self::PREFIX));
                if (!empty($stats['count']) && is_numeric($stats['min'] ?? null) && is_numeric($stats['max'] ?? null)) {
                    $this->bounds[$attribute] = [(float) $stats['min'], (float) $stats['max']];
                } else {
                    unset($this->bounds[$attribute]);
                }
            }
        }
    }

    public function get(string $code): ?array
    {
        return $this->bounds[$code] ?? null;
    }
}
