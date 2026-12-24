<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\Management;

use Magento\Catalog\Api\CategoryRepositoryInterface;
use Magento\Catalog\Api\ProductAttributeRepositoryInterface;
use Magento\Cms\Api\GetBlockByIdentifierInterface;
use Magento\Framework\Exception\InputException;
use Magento\Framework\Exception\NoSuchEntityException;

final class References
{
    public function __construct(
        private readonly ProductAttributeRepositoryInterface $attributes,
        private readonly CategoryRepositoryInterface $categories,
        private readonly GetBlockByIdentifierInterface $blocks
    ) {
    }

    public function validate(string $resource, string $key, array $row, Scope $scope): void
    {
        if ($resource === 'profiles') {
            $this->attribute($key, array_merge($row['featured'] ?? [], $row['option_order'] ?? []));
            foreach ($row['dependencies'] ?? [] as $conditions) {
                $this->conditions($conditions);
            }
            foreach (array_merge($row['include_categories'] ?? [], $row['exclude_categories'] ?? []) as $category) {
                $this->category($category, $scope);
            }
            return;
        }
        if ($resource === 'options') {
            $this->attribute($row['attribute'], [$row['option']]);
        } else {
            $this->category($row['category'], $scope);
            $this->conditions($row['conditions'] ?? []);
        }
        foreach (['top_block', 'bottom_block'] as $field) {
            if (isset($row[$field])) {
                $this->block($row[$field], $scope);
            }
        }
    }

    private function conditions(array $conditions): void
    {
        foreach ($conditions as $code => $options) {
            $this->attribute($code, $options);
        }
    }

    private function attribute(string $code, array $values): void
    {
        try {
            $attribute = $this->attributes->get($code);
        } catch (NoSuchEntityException $exception) {
            throw new InputException(__('Unknown product attribute "%1".', $code));
        }
        if (!$values) {
            return;
        }
        $allowed = [];
        foreach ($attribute->getOptions() ?? [] as $option) {
            $value = $option->getValue();
            if (is_scalar($value) && ctype_digit((string) $value)) {
                $allowed[(string) $value] = true;
            }
        }
        foreach ($values as $value) {
            if (!isset($allowed[(string) $value])) {
                throw new InputException(__('Option %1 does not belong to attribute "%2".', $value, $code));
            }
        }
    }

    private function category(int $id, Scope $scope): void
    {
        try {
            $category = $this->categories->get($id, 0);
            $pathIds = array_map('intval', explode('/', (string) $category->getPath()));
            if (array_intersect($scope->roots, $pathIds)) {
                return;
            }
        } catch (NoSuchEntityException $exception) {
            // A missing category and one outside the scope fail the same reference check.
        }
        throw new InputException(__('Category %1 is outside the selected catalog scope or does not exist.', $id));
    }

    private function block(string $identifier, Scope $scope): void
    {
        foreach (array_keys($scope->roots) as $storeId) {
            try {
                $this->blocks->execute($identifier, $storeId);
                return;
            } catch (NoSuchEntityException $exception) {
                // Other store views in this scope may own the block.
            }
        }
        throw new InputException(__('CMS block "%1" does not exist in the selected scope.', $identifier));
    }
}
