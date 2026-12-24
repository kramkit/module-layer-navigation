<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\FriendlyUrl;

use InvalidArgumentException;
use Magento\Framework\App\Config\Value;
use Magento\Framework\Exception\LocalizedException;

class Backend extends Value
{
    public function beforeSave(): static
    {
        $value = $this->getValue();
        try {
            if (
                $this->getPath() === Syntax::PATH . 'enabled'
                && in_array($value, ['0', '1', 0, 1], true)
            ) {
                $this->setValue((string) $value);
            } elseif ($this->getPath() === Syntax::PATH . 'legacy' && ($value === null || is_string($value))) {
                LegacyPaths::decode((string) $value);
                $this->setValue(trim((string) $value));
            } elseif ($this->getPath() === Syntax::PATH . 'rules' && ($value === null || is_string($value))) {
                $value = trim((string) $value);
                Syntax::config($value);
                $this->setValue($value === '' ? '{}' : $value);
            } else {
                throw new InvalidArgumentException('settings');
            }
        } catch (InvalidArgumentException $error) {
            throw new LocalizedException(__('Invalid friendly URL setting "%1".', $error->getMessage()), $error);
        }
        return parent::beforeSave();
    }
}
