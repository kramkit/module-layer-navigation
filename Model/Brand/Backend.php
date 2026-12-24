<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\Brand;

use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Config\Value;
use Magento\Framework\Data\Collection\AbstractDb;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Model\Context;
use Magento\Framework\Model\ResourceModel\AbstractResource;
use Magento\Framework\Registry;

class Backend extends Value
{
    public function __construct(
        Context $context,
        Registry $registry,
        ScopeConfigInterface $config,
        TypeListInterface $cacheTypeList,
        private readonly Attributes $attributes,
        private readonly Sort $sort,
        ?AbstractResource $resource = null,
        ?AbstractDb $resourceCollection = null,
        array $data = []
    ) {
        parent::__construct($context, $registry, $config, $cacheTypeList, $resource, $resourceCollection, $data);
    }

    public function beforeSave(): static
    {
        $field = basename((string) $this->getPath());
        $value = $this->getValue();
        if (!is_string($value) && !is_int($value)) {
            throw new LocalizedException(__('Invalid brand setting.'));
        }
        $value = trim((string) $value);
        if ($field === 'metadata') {
            try {
                Metadata::decode($value);
            } catch (\InvalidArgumentException $exception) {
                throw new LocalizedException(__($exception->getMessage()));
            }
        } elseif ($field === 'attribute') {
            if (!in_array($value, array_column($this->attributes->toOptionArray(), 'value'), true)) {
                throw new LocalizedException(__('Select a filterable product attribute with a single selection.'));
            }
        } elseif ($field === 'bucket_limit') {
            if (!ctype_digit($value) || (int) $value < 1 || (int) $value > 500) {
                throw new LocalizedException(__('Enter a brand batch size from 1 to 500.'));
            }
        } elseif ($field === 'more_limit') {
            if (!ctype_digit($value) || (int) $value < 1 || (int) $value > 12) {
                throw new LocalizedException(__('Enter a related brand product limit from 1 to 12.'));
            }
        } elseif ($field === 'sort') {
            if (!in_array($value, array_column($this->sort->toOptionArray(), 'value'), true)) {
                throw new LocalizedException(__('Select a valid brand product sort order.'));
            }
        } elseif (in_array($field, ['tooltip_template', 'more_title'], true)) {
            if (!Text::valid($value)) {
                throw new LocalizedException(
                    __('Use up to 1,000 characters and supported brand placeholders.')
                );
            }
        } elseif ($field === 'link_label') {
            if (mb_strlen($value) > 100 || preg_match('/[<>\r\n]/u', $value)) {
                throw new LocalizedException(__('Use plain text up to 100 characters for the brand link label.'));
            }
        } elseif (preg_match('/^(popup|product|listing)_logo_(width|height)$/D', $field)) {
            $percentage = str_starts_with($field, 'listing_') && preg_match('/^(?:[1-9]|[1-9][0-9]|100)%$/D', $value);
            if (!$percentage && $value !== '' && (!ctype_digit($value) || (int) $value < 1 || (int) $value > 800)) {
                throw new LocalizedException(
                    __('Enter 1 to 800 pixels, a listing logo percentage or a blank value.')
                );
            }
        } elseif ($field === 'menu_position') {
            if (!in_array($value, ['first', 'last'], true)) {
                throw new LocalizedException(__('Select a valid menu position.'));
            }
        } elseif (in_array($field, ['popup_empty', 'show_product_title'], true)) {
            if (!in_array($value, ['', '0', '1'], true)) {
                throw new LocalizedException(__('Select Yes, No or Use Default Behavior.'));
            }
        } elseif (!in_array($value, ['0', '1'], true)) {
            throw new LocalizedException(__('Invalid brand setting.'));
        }
        $this->setValue($value);
        return parent::beforeSave();
    }
}
