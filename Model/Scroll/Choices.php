<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\Scroll;

use Magento\Framework\Option\ArrayInterface;

class Choices implements ArrayInterface
{
    public function __construct(private readonly string $kind = 'mode')
    {
    }

    public function toOptionArray(): array
    {
        $choices = match ($this->kind) {
            'style' => ['inline' => __('Inline'), 'sticky' => __('Sticky'), 'off' => __('Off')],
            'appearance' => ['neutral' => __('Neutral'), 'accent' => __('Blue'), 'contrast' => __('High contrast')],
            'markers' => ['plain' => __('Plain'), 'pill' => __('Pill')],
            default => [
                'off' => __('Use Standard Pagination'),
                'auto' => __('Load While Scrolling'),
                'auto_to_button' => __('Scroll First, Then Load on Request'),
                'button' => __('Load on Request'),
                'button_to_auto' => __('Load on Request First, Then Scroll'),
            ],
        };
        $options = [];
        foreach ($choices as $key => $label) {
            $options[] = ['value' => $key, 'label' => $label];
        }
        return $options;
    }
}
