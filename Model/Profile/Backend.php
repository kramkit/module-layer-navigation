<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\Profile;

use InvalidArgumentException;
use Magento\Framework\App\Config\Value;
use Magento\Framework\Exception\LocalizedException;

class Backend extends Value
{
    public function beforeSave(): static
    {
        $value = match ($this->getPath()) {
            Definition::PATH => $this->attributes($this->getValue()),
            'kramkit_navigation/profiles/show_help' => $this->oneOf($this->getValue(), ['0', '1']),
            'kramkit_navigation/profiles/list_size' => $this->oneOf($this->getValue(), Definition::LIST_SIZES),
            'kramkit_navigation/profiles/state_limit' => $this->stateLimit($this->getValue()),
            default => throw new LocalizedException(__('Invalid attribute profile configuration path.')),
        };
        $this->setValue($value);
        return parent::beforeSave();
    }

    private function attributes(mixed $value): string
    {
        try {
            if ($value !== null && !is_string($value)) {
                throw new InvalidArgumentException('attributes');
            }
            $value = trim((string) $value);
            Definition::decode($value);
        } catch (InvalidArgumentException $error) {
            throw new LocalizedException(__('Invalid attribute profile setting "%1".', $error->getMessage()), $error);
        }
        return $value === '' ? '{}' : $value;
    }

    private function oneOf(mixed $value, array $choices): string
    {
        if ((is_string($value) || is_int($value)) && in_array((string) $value, $choices, true)) {
            return (string) $value;
        }
        throw new LocalizedException(__('Choose a valid option for "%1".', $this->getPath()));
    }

    private function stateLimit(mixed $value): string
    {
        if ((is_string($value) || is_int($value)) && ctype_digit((string) $value)) {
            $digits = ltrim((string) $value, '0') ?: '0';
            if ((string) (int) $digits === $digits) {
                return $digits;
            }
        }
        throw new LocalizedException(__('Enter a whole number from 0 to %1 for "%2".', PHP_INT_MAX, $this->getPath()));
    }
}
