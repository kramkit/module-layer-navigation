<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\Analytics;

use Magento\Catalog\Api\ProductAttributeRepositoryInterface;
use Magento\Catalog\Model\ResourceModel\Eav\Attribute;
use Magento\Framework\Exception\NoSuchEntityException;

final class Attributes
{
    public function __construct(private readonly ProductAttributeRepositoryInterface $repository)
    {
    }

    public static function supports(Attribute $attribute): bool
    {
        return in_array($attribute->getFrontendInput(), ['select', 'multiselect'], true)
            && ((int) $attribute->getIsFilterable() > 0 || (bool) $attribute->getIsFilterableInSearch());
    }

    /** @return array<int, string> */
    public static function labels(Attribute $attribute, int $store): array
    {
        $attribute = clone $attribute;
        $attribute->setStoreId($store);
        $options = [];
        foreach ($attribute->getOptions() as $option) {
            $value = $option->getValue();
            if (is_scalar($value) && ctype_digit((string) $value) && (int) $value > 0) {
                $options[(int) $value] = (string) $option->getLabel();
            }
        }
        return $options;
    }

    /** @return list<array{attribute_id: int, option_id: int}> */
    public function resolve(mixed $objects, int $store): array
    {
        if (!is_array($objects) || !array_is_list($objects) || count($objects) > 32) {
            return [];
        }
        $result = $attributes = [];
        foreach ($objects as $row) {
            if (
                !is_array($row) || count($row) !== 2 || !is_string($row['attribute'] ?? null)
                || !preg_match('/^[a-z][a-z0-9_]{0,59}$/D', $row['attribute'])
                || !is_int($row['option'] ?? null) || $row['option'] < 1
            ) {
                return [];
            }
            $code = $row['attribute'];
            if (!array_key_exists($code, $attributes)) {
                try {
                    $attribute = $this->repository->get($code);
                    $attributes[$code] = $attribute instanceof Attribute && self::supports($attribute)
                        ? [(int) $attribute->getId(), self::labels($attribute, $store)] : null;
                } catch (NoSuchEntityException $exception) {
                    $attributes[$code] = null;
                }
            }
            $data = $attributes[$code];
            $id = $row['option'];
            if ($data && isset($data[1][$id])) {
                $result[$data[0] . ':' . $id] = ['attribute_id' => $data[0], 'option_id' => $id];
            }
        }
        ksort($result, SORT_STRING);
        return array_values($result);
    }
}
