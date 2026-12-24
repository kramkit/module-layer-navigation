<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\Brand;

use KramKit\LayerNavigation\Model\RequestResetInterface;

final class Context implements RequestResetInterface
{
    private ?array $brand = null;
    private string $attribute = '';

    public function set(array $brand, string $attribute): void
    {
        $this->brand = $brand;
        $this->attribute = $attribute;
    }

    public function brand(): ?array
    {
        return $this->brand;
    }

    public function attribute(): string
    {
        return $this->attribute;
    }

    // phpcs:ignore PSR2.Methods.MethodDeclaration.Underscore -- Magento defines the request reset method.
    public function _resetState(): void
    {
        $this->brand = null;
        $this->attribute = '';
    }
}
