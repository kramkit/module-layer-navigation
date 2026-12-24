<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\Range;

use Magento\Framework\Data\OptionSourceInterface;

class UnitPosition implements OptionSourceInterface
{
    public function toOptionArray(): array
    {
        return [
            ['value' => 'after', 'label' => __('After the number')],
            ['value' => 'before', 'label' => __('Before the number')],
        ];
    }
}
