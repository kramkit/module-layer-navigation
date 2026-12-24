<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\Source;

use Magento\Framework\Data\OptionSourceInterface;

final class Sort implements OptionSourceInterface
{
    public function toOptionArray(): array
    {
        return [
            ['value' => 'position', 'label' => __('Attribute Option Position')],
            ['value' => 'count', 'label' => __('Highest Result Count First')],
            ['value' => 'name', 'label' => __('Alphabetically by Label')],
        ];
    }
}
