<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\Source;

use Magento\Framework\Data\OptionSourceInterface;

final class MultiMode implements OptionSourceInterface
{
    public function toOptionArray(): array
    {
        return [
            ['value' => 'all', 'label' => __('All supported attributes')],
            ['value' => 'selected', 'label' => __('Selected attributes only')],
            ['value' => 'none', 'label' => __('Single selection')],
        ];
    }
}
