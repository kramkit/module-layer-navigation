<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\Presentation;

use Magento\Framework\Data\OptionSourceInterface;

final class Placement implements OptionSourceInterface
{
    public function toOptionArray(): array
    {
        return [
            ['value' => 'sidebar', 'label' => __('Beside the Product List')],
            ['value' => 'both', 'label' => __('Beside and Above the Product List')],
            ['value' => 'top', 'label' => __('Across the Product List Header')],
        ];
    }
}
