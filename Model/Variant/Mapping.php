<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\Variant;

use Magento\Elasticsearch\Model\Adapter\FieldMapper\Product\FieldProviderInterface;

final class Mapping implements FieldProviderInterface
{
    public const ATTRIBUTES = 'kramkit_axes';
    public const VARIANTS = 'kramkit_variants';

    public function getFields(array $context = []): array
    {
        return [
            'kramkit_exhausted' => ['type' => 'boolean'],
            'kramkit_rating' => ['type' => 'integer'],
            'kramkit_sale_group' => ['type' => 'integer'],
            'kramkit_new_from' => ['type' => 'integer'],
            'kramkit_new_to' => ['type' => 'integer'],
            self::ATTRIBUTES => ['type' => 'integer'],
            self::VARIANTS => ['type' => 'nested', 'dynamic' => true],
        ];
    }
}
