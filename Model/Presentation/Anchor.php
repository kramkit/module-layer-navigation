<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\Presentation;

use Magento\Framework\Data\OptionSourceInterface;

final class Anchor implements OptionSourceInterface
{
    public function toOptionArray(): array
    {
        return [
            ['value' => 'current', 'label' => __('Current Category With Its Branches')],
            ['value' => 'root', 'label' => __('Whole Store Category Tree')],
            ['value' => 'children', 'label' => __('Branches Below the Current Category')],
        ];
    }
}
