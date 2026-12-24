<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\Brand;

use Magento\Framework\Data\OptionSourceInterface;

final class DefaultToggle implements OptionSourceInterface
{
    public function toOptionArray(): array
    {
        return [
            ['value' => '', 'label' => __('Use Default Behavior')],
            ['value' => '1', 'label' => __('Yes')],
            ['value' => '0', 'label' => __('No')],
        ];
    }
}
