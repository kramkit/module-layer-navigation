<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\Brand;

use Magento\Catalog\Api\ProductAttributeRepositoryInterface;
use Magento\Catalog\Model\ResourceModel\Eav\Attribute;
use Magento\Eav\Model\ResourceModel\Entity\Attribute\Option\CollectionFactory;
use Magento\Framework\Exception\NoSuchEntityException;

final class Options
{
    public function __construct(
        private readonly ProductAttributeRepositoryInterface $attributes,
        private readonly CollectionFactory $options
    ) {
    }

    public function attribute(string $code): ?Attribute
    {
        if ($code === '') {
            return null;
        }
        try {
            $attribute = $this->attributes->get($code);
            return $attribute instanceof Attribute && $attribute->getFrontendInput() === 'select'
                && (int) $attribute->getIsFilterable() > 0 ? $attribute : null;
        } catch (NoSuchEntityException) {
            return null;
        }
    }

    public function labels(Attribute $attribute, int $storeId): array
    {
        $collection = $this->options->create()
            ->setAttributeFilter((int) $attribute->getId())
            ->setStoreFilter($storeId)
            ->setPositionOrder();
        $labels = [];
        foreach ($collection as $option) {
            $label = trim((string) $option->getValue());
            if ($label !== '') {
                $labels[(int) $option->getId()] = $label;
            }
        }
        return $labels;
    }
}
