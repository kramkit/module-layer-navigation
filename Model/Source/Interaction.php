<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\Source;

use Magento\Framework\Data\OptionSourceInterface;

final class Interaction implements OptionSourceInterface
{
    public function toOptionArray(): array
    {
        return [
            ['value' => 'off', 'label' => __('Load a new page')],
            ['value' => 'instant', 'label' => __('Update immediately')],
            ['value' => 'apply', 'label' => __('Preview and apply')],
        ];
    }
}
