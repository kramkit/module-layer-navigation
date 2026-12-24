<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\Analytics;

use Magento\Framework\App\Config\Value;
use Magento\Framework\Exception\LocalizedException;

class Backend extends Value
{
    public function beforeSave(): static
    {
        $value = trim((string) $this->getValue());
        $valid = match (basename((string) $this->getPath())) {
            'enabled', 'sessions', 'adaptive_order' => in_array($value, ['0', '1'], true),
            'minimum_uses' => ctype_digit($value) && (int) $value >= 5 && (int) $value <= 10000,
            'retention_days' => ctype_digit($value) && (int) $value >= 7 && (int) $value <= 90,
            'report_option_limit' => ctype_digit($value) && (int) $value >= 2 && (int) $value <= 50,
            'schedule' => preg_match('/^(?:[0-5]?[0-9]) (?:[01]?[0-9]|2[0-3]) \* \* \*$/D', $value),
            default => false,
        };
        if (!$valid) {
            throw new LocalizedException(__('Enter a valid filter analytics setting.'));
        }
        $this->setValue($value);
        return parent::beforeSave();
    }
}
