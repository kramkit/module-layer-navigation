<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\Source;

use Magento\Framework\Data\OptionSourceInterface;

final class ScrollTarget implements OptionSourceInterface
{
    public function toOptionArray(): array
    {
        return [
            ['value' => '0', 'label' => __('Stay at the Current Position')],
            ['value' => 'page', 'label' => __('Jump to the Page Content')],
            ['value' => '1', 'label' => __('Jump to the Product List')],
        ];
    }
}
