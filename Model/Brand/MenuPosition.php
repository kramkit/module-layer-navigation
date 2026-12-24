<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\Brand;

use Magento\Framework\Data\OptionSourceInterface;

final class MenuPosition implements OptionSourceInterface
{
    public function toOptionArray(): array
    {
        return [
            ['value' => 'last', 'label' => __('Last')],
            ['value' => 'first', 'label' => __('First')],
        ];
    }
}
