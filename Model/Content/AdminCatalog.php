<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\Content;

use KramKit\LayerNavigation\Model\Presentation\CategoryScope;
use KramKit\LayerNavigation\Model\Special\Definitions;
use Magento\Catalog\Api\ProductAttributeRepositoryInterface;
use Magento\Catalog\Model\ResourceModel\Category\CollectionFactory as CategoryCollectionFactory;
use Magento\Catalog\Model\ResourceModel\Product\Attribute\CollectionFactory as AttributeCollectionFactory;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Store\Model\StoreManagerInterface;

final class AdminCatalog
{
    private const INPUTS = ['select', 'multiselect', 'boolean'];

    public function __construct(
        private readonly CategoryCollectionFactory $categoryCollection,
        private readonly AttributeCollectionFactory $attributeCollection,
        private readonly ProductAttributeRepositoryInterface $attributes,
        private readonly StoreManagerInterface $stores
    ) {
    }

    /** @return list<array{value: int, label: string, level: int, path: string}> */
    public function categories(int $storeId, array $rootIds = []): array
    {
        if ($rootIds === []) {
            $groups = $storeId > 0 ? [$this->stores->getStore($storeId)->getGroup()] : $this->stores->getGroups();
            foreach ($groups as $group) {
                if ((int) $group->getRootCategoryId() > 1) {
                    $rootIds[] = (int) $group->getRootCategoryId();
                }
            }
        }
        if ($rootIds === []) {
            return [];
        }
        $collection = $this->categoryCollection->create()->setStoreId($storeId)
            ->addAttributeToSelect('name')
            ->setOrder('path', 'ASC');
        $paths = [];
        foreach (array_unique($rootIds) as $id) {
            $paths[] = ['attribute' => 'path', 'like' => '1/' . (int) $id . '/%'];
            $paths[] = ['attribute' => 'path', 'eq' => '1/' . (int) $id];
        }
        $collection->addAttributeToFilter($paths);
        $result = [];
        foreach ($collection as $category) {
            $result[] = [
                'value' => (int) $category->getId(),
                'label' => (string) $category->getName(),
                'level' => (int) $category->getLevel(),
                'path' => (string) $category->getPath(),
            ];
        }
        return $result;
    }

    /** @return list<array{value: string, label: string}> */
    public function attributes(int $storeId): array
    {
        $collection = $this->attributeCollection->create()
            ->addFieldToFilter('frontend_input', ['in' => self::INPUTS])
            ->setOrder('frontend_label', 'ASC');
        $result = [];
        foreach ($collection as $attribute) {
            if (!$attribute->getIsFilterable() && !$attribute->getIsFilterableInSearch()) {
                continue;
            }
            $code = $attribute->getAttributeCode();
            $result[] = [
                'value' => $code,
                'label' => (string) $attribute->getStoreLabel($storeId) . ' (' . $code . ')',
            ];
        }
        return $result;
    }

    /** @return list<array{value: string, label: string}> */
    public function choices(string $code, int $storeId): array
    {
        if (in_array($code, Definitions::KEYS, true)) {
            $result = [];
            foreach (Definitions::choices($code) as $value => $label) {
                $result[] = ['value' => (string) $value, 'label' => (string) $label];
            }
            return $result;
        }
        if (!preg_match('/^[a-zA-Z][a-zA-Z0-9_]{0,59}$/D', $code)) {
            return [];
        }
        try {
            $attribute = $this->attributes->get($code);
        } catch (NoSuchEntityException) {
            return [];
        }
        if (
            !in_array($attribute->getFrontendInput(), self::INPUTS, true)
            || !($attribute->getIsFilterable() || $attribute->getIsFilterableInSearch())
        ) {
            return [];
        }
        $originalStore = $attribute->getStoreId();
        $attribute->setStoreId($storeId);
        try {
            $result = [];
            foreach ($attribute->getSource()->getAllOptions(false) as $option) {
                if (is_scalar($option['value']) && ctype_digit((string) $option['value'])) {
                    $result[] = ['value' => (string) $option['value'], 'label' => (string) $option['label']];
                }
            }
            return $result;
        } finally {
            $attribute->setStoreId($originalStore);
        }
    }

    public function filters(array $attributes): array
    {
        foreach (Definitions::KEYS as $code) {
            $attributes[] = ['value' => $code, 'label' => Definitions::title($code)];
        }
        return [
            ...$attributes,
            ['value' => CategoryScope::FIELD, 'label' => (string) __('Category selection')],
            ['value' => 'price', 'label' => (string) __('Price range')],
        ];
    }
}
