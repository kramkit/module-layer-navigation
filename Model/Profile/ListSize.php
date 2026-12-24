<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\Profile;

use Magento\Framework\Option\ArrayInterface;

final class ListSize implements ArrayInterface
{
    public function toOptionArray(): array
    {
        return [
            ['value' => 'unrestricted', 'label' => __('Unrestricted')],
            ['value' => 'compact', 'label' => __('Compact (10 rem)')],
            ['value' => 'regular', 'label' => __('Regular (16 rem)')],
            ['value' => 'tall', 'label' => __('Tall (24 rem)')],
        ];
    }
}
