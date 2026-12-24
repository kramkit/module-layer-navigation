<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\Content;

use InvalidArgumentException;
use Magento\Framework\App\Config\Value;
use Magento\Framework\Exception\LocalizedException;

class Backend extends Value
{
    public function beforeSave(): static
    {
        $field = basename((string) $this->getPath());
        $value = $this->getValue();
        try {
            if (in_array($field, ['enabled', 'liveview'], true) && in_array($value, [0, 1, '0', '1'], true)) {
                $this->setValue((string) $value);
            } elseif (
                in_array($field, ['options', 'landings', 'composition', 'seo'], true)
                && ($value === null || is_string($value))
            ) {
                $value = trim((string) $value);
                Rules::decode($field, $value);
                $this->setValue($value === '' ? '{}' : $value);
            } else {
                throw new InvalidArgumentException($field);
            }
        } catch (InvalidArgumentException $error) {
            throw new LocalizedException(__('Invalid content or SEO setting "%1".', $error->getMessage()), $error);
        }
        return parent::beforeSave();
    }
}
