<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\Resolver;

use KramKit\LayerNavigation\Model\Analytics\Collector;
use Magento\Framework\GraphQl\Config\Element\Field;
use Magento\Framework\GraphQl\Query\ResolverInterface;
use Magento\Framework\GraphQl\Schema\Type\ResolveInfo;

class RecordUsage implements ResolverInterface
{
    public function __construct(private readonly Collector $collector)
    {
    }

    public function resolve(
        Field $field,
        $context,
        ResolveInfo $info,
        ?array $value = null,
        ?array $args = null
    ): bool {
        return $this->collector->collect(
            $args['receipt'],
            $args['added'],
            $args['selection'] ?? null,
            (int) ($args['categoryId'] ?? 0),
            $args['sessionToken'] ?? null,
            $args['emptyResult'] ?? false
        );
    }
}
