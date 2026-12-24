<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\Presentation;

use Magento\Framework\Data\OptionSourceInterface;

final class CategoryDisplay implements OptionSourceInterface
{
    public function toOptionArray(): array
    {
        return [
            ['value' => 'fold', 'label' => __('Expand Within the Tree')],
            ['value' => 'flyout', 'label' => __('Open Beside the Tree on Desktop')],
        ];
    }
}
