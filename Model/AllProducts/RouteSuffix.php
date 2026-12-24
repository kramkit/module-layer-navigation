<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\AllProducts;

use Magento\Framework\Data\OptionSourceInterface;

final class RouteSuffix implements OptionSourceInterface
{
    public static function valid(string $suffix): bool
    {
        return in_array($suffix, ['', '.html', '.htm'], true);
    }

    public static function normalize(string $suffix): string
    {
        return self::valid($suffix) ? $suffix : '';
    }

    public function toOptionArray(): array
    {
        return [
            ['value' => '', 'label' => __('No suffix')],
            ['value' => '.html', 'label' => '.html'],
            ['value' => '.htm', 'label' => '.htm'],
        ];
    }
}
