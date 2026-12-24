<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\Group;

use Magento\Catalog\Model\ResourceModel\Product\Attribute\CollectionFactory;

class Catalog
{
    public function __construct(private readonly CollectionFactory $attributes)
    {
    }

    public function attributes(?array $codes = null): array
    {
        $collection = $this->attributes->create()
            ->addFieldToFilter('frontend_input', ['in' => ['select', 'multiselect']])
            ->setOrder('attribute_code', 'ASC');
        if ($codes !== null) {
            $collection->addFieldToFilter('attribute_code', ['in' => $codes]);
        }
        $result = [];
        foreach ($collection as $attribute) {
            if (!$attribute->getIsFilterable() && !$attribute->getIsFilterableInSearch()) {
                continue;
            }
            $attribute->setStoreId(0);
            $options = [];
            foreach ($attribute->getSource()->getAllOptions(false) as $option) {
                $id = $option['value'] ?? null;
                if ((is_int($id) || is_string($id)) && preg_match('/^[1-9][0-9]{0,9}$/D', (string) $id)) {
                    $options[(string) $id] = (string) $option['label'];
                }
            }
            if ($options !== []) {
                $code = $attribute->getAttributeCode();
                $result[$code] = ['name' => $attribute->getFrontendLabel() . ' (' . $code . ')', 'options' => $options];
            }
        }
        return $result;
    }
}
