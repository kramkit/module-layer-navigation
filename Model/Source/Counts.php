<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\Source;

use Magento\Framework\Data\OptionSourceInterface;

final class Counts implements OptionSourceInterface
{
    public function toOptionArray(): array
    {
        return [
            ['value' => 'inherit', 'label' => __('Use Magento settings')],
            ['value' => 'yes', 'label' => __('Show')],
            ['value' => 'no', 'label' => __('Hide')],
        ];
    }
}
