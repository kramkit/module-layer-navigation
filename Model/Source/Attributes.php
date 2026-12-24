<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\Source;

use Magento\Catalog\Model\ResourceModel\Product\Attribute\CollectionFactory;
use Magento\Framework\Data\OptionSourceInterface;

final class Attributes implements OptionSourceInterface
{
    public function __construct(private readonly CollectionFactory $attributes)
    {
    }

    public function toOptionArray(): array
    {
        $collection = $this->attributes->create();
        $collection->addFieldToFilter('frontend_input', ['in' => ['select', 'multiselect']]);
        $collection->setOrder('attribute_code', 'ASC');
        $options = [];
        foreach ($collection as $attribute) {
            if (!$attribute->getIsFilterable() && !$attribute->getIsFilterableInSearch()) {
                continue;
            }
            $code = $attribute->getAttributeCode();
            $options[] = ['value' => $code, 'label' => $attribute->getFrontendLabel() . ' (' . $code . ')'];
        }
        return $options;
    }
}
