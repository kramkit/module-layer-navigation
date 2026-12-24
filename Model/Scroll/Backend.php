<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\Scroll;

use Magento\Framework\App\Config\Value;
use Magento\Framework\Exception\LocalizedException;

class Backend extends Value
{
    public function beforeSave(): static
    {
        $field = basename((string) $this->getPath());
        $raw = $this->getValue() ?? '';
        $value = is_string($raw) || is_int($raw) ? trim((string) $raw) : '';
        $valid = (is_string($raw) || is_int($raw)) && match ($field) {
            'desktop', 'mobile' => in_array($value, Settings::MODES, true),
            'page_markers', 'show_counter' => in_array($value, ['0', '1'], true),
            'transition' => preg_match('/^[1-8]$/D', $value) === 1,
            'marker_style' => in_array($value, Settings::MARKERS, true),
            'appearance' => in_array($value, Settings::APPEARANCES, true),
            'desktop_info', 'mobile_info' => in_array($value, Settings::STYLES, true),
            'previous_label', 'next_label' => mb_strlen($value) <= 80,
            default => Customization::valid($field, $value),
        };
        if (!$valid) {
            throw new LocalizedException(__('Enter a valid Ajax Scroll setting for "%1".', $field));
        }
        $this->setValue($value);
        return parent::beforeSave();
    }
}
