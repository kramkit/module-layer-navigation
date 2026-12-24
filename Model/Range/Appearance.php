<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\Range;

use Magento\Framework\Data\OptionSourceInterface;

final class Appearance implements OptionSourceInterface
{
    public function toOptionArray(): array
    {
        return [
            ['value' => 'default', 'label' => __('Browser native')],
            ['value' => 'light', 'label' => __('Thin gray track')],
            ['value' => 'improved', 'label' => __('Soft blue track')],
            ['value' => 'dark', 'label' => __('Midnight track')],
            ['value' => 'gradient', 'label' => __('Shaded silver track')],
            ['value' => 'accent', 'label' => __('Classic blue accent')],
        ];
    }
}
