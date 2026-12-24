<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\Presentation;

use Magento\Framework\Data\OptionSourceInterface;

final class CategoryMode implements OptionSourceInterface
{
    public function toOptionArray(): array
    {
        return [
            ['value' => 'single', 'label' => __('Navigate to one category')],
            ['value' => 'multi', 'label' => __('Filter by any selected category')],
        ];
    }
}
