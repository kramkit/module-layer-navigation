<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\Range;

use Magento\Framework\Data\OptionSourceInterface;

class DisplayMode implements OptionSourceInterface
{
    public const MODES = ['slider_fields', 'slider', 'fields', 'intervals'];

    public function toOptionArray(): array
    {
        return [
            ['value' => 'slider_fields', 'label' => __('Drag Handles and Enter Bounds')],
            ['value' => 'intervals', 'label' => __('Choose a Preset Range')],
            ['value' => 'fields', 'label' => __('Enter Bounds')],
            ['value' => 'slider', 'label' => __('Drag Handles')],
        ];
    }
}
