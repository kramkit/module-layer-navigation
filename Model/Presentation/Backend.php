<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\Presentation;

use Magento\Framework\App\Config\Value;
use Magento\Framework\Exception\LocalizedException;

class Backend extends Value
{
    public function beforeSave(): static
    {
        $path = (string) $this->getPath();
        $field = substr($path, strrpos($path, '/') + 1);
        $value = $this->getValue();
        $options = match ($field) {
            'placement' => ['sidebar', 'top', 'both'],
            'anchor' => ['root', 'current', 'children'],
            'mode' => ['single', 'multi'],
            'display' => ['fold', 'flyout'],
            'view' => ['off', 'labels', 'images'],
            'before_filters',
            'sticky', 'accordion', 'enabled', 'thumbnails', 'counts', 'show_labels', 'carousel', 'loop' => ['0', '1'],
            default => [],
        };
        $maximum = match ($field) {
            'depth' => 8,
            'image_size' => 600,
            'page_size' => 12,
            'count_limit' => 2000,
            default => 0,
        };
        if (!is_int($value) && !is_string($value)) {
            throw new LocalizedException(__('Invalid value for "%1".', $path));
        }
        $value = trim((string) $value);
        if ($maximum > 0 && (!ctype_digit($value) || (int) $value < 1 || (int) $value > $maximum)) {
            throw new LocalizedException(__('Enter a whole number from 1 to %1 for "%2".', $maximum, $path));
        }
        if ($field === 'exclude') {
            $ids = preg_split('/[\s,]+/', $value, -1, PREG_SPLIT_NO_EMPTY);
            foreach ($ids as $id) {
                if (!ctype_digit($id) || (int) $id < 1 || (string) (int) $id !== ltrim($id, '0')) {
                    throw new LocalizedException(__('Enter only positive category IDs separated by commas or spaces.'));
                }
            }
            $value = implode(',', array_unique(array_map('intval', $ids)));
        } elseif ($maximum === 0 && !in_array($value, $options, true)) {
            throw new LocalizedException(__('Invalid value for "%1".', $path));
        }
        $this->setValue($value);
        return parent::beforeSave();
    }
}
