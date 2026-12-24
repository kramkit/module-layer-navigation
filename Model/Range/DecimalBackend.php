<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\Range;

use InvalidArgumentException;
use JsonException;
use Magento\Framework\App\Config\Value;
use Magento\Framework\Exception\LocalizedException;

class DecimalBackend extends Value
{
    public function beforeSave(): static
    {
        try {
            Config::decimalSettings((string) $this->getValue());
        } catch (InvalidArgumentException | JsonException $exception) {
            throw new LocalizedException(__('Invalid decimal range configuration. %1', $exception->getMessage()));
        }

        return parent::beforeSave();
    }
}
