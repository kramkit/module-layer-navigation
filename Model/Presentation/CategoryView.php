<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\Presentation;

use Magento\Framework\Data\OptionSourceInterface;

final class CategoryView implements OptionSourceInterface
{
    public function toOptionArray(): array
    {
        return [
            ['value' => 'off', 'label' => __('Hide Category Links')],
            ['value' => 'images', 'label' => __('Image Tiles')],
            ['value' => 'labels', 'label' => __('Text Links')],
        ];
    }
}
