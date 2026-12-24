<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\Brand;

use Magento\Catalog\Model\ResourceModel\Product\Attribute\CollectionFactory;
use Magento\Framework\Data\OptionSourceInterface;

final class Attributes implements OptionSourceInterface
{
    public function __construct(private readonly CollectionFactory $attributes)
    {
    }

    public function toOptionArray(): array
    {
        $collection = $this->attributes->create()->addFieldToFilter('frontend_input', 'select')
            ->setOrder('attribute_code', 'ASC');
        $options = [['value' => '', 'label' => __('Select an attribute')]];
        foreach ($collection as $attribute) {
            if ($attribute->getIsFilterable()) {
                $code = $attribute->getAttributeCode();
                $options[] = ['value' => $code, 'label' => $attribute->getFrontendLabel() . ' (' . $code . ')'];
            }
        }
        return $options;
    }
}
