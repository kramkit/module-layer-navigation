<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\Brand;

use Magento\Framework\Data\OptionSourceInterface;
use Magento\Framework\Module\Manager;

final class Sort implements OptionSourceInterface
{
    public function __construct(private readonly Manager $modules, private readonly Settings $settings)
    {
    }

    public function toOptionArray(): array
    {
        $options = [
            ['value' => 'position', 'label' => __('Position')],
            ['value' => 'name', 'label' => __('Product Name')],
            ['value' => 'price', 'label' => __('Price')],
            ['value' => 'created_at', 'label' => __('Newest')],
        ];
        if ($this->modules->isEnabled('Magento_InventoryElasticsearch')) {
            $options[] = ['value' => 'is_out_of_stock', 'label' => __('In Stock First')];
        }
        if ($this->settings->usesOpenSearch()) {
            $options[] = ['value' => ManualOrder::OPTION, 'label' => __('Manual Order')];
        }
        return $options;
    }
}
