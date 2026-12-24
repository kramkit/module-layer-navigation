<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\FriendlyUrl;

use KramKit\LayerNavigation\Model\Config;
use Magento\Catalog\Model\Product;
use Magento\Eav\Model\Config as Eav;

final class Filters
{
    private array $ids = [];

    public function __construct(private readonly Eav $eav, private readonly Config $config)
    {
    }

    public function valid(string $code, string $selection): bool
    {
        $parts = Syntax::ids($selection);
        if ($parts === null || (count($parts) > 1 && !$this->config->isMultiselect($code))) {
            return false;
        }
        if (!isset($this->ids[$code])) {
            $attribute = $this->eav->getAttribute(Product::ENTITY, $code);
            if (
                !$attribute->getId() || !$attribute->getIsFilterable()
                || !in_array($attribute->getFrontendInput(), ['select', 'multiselect', 'boolean'], true)
            ) {
                $this->ids[$code] = [];
            } else {
                $this->ids[$code] = array_fill_keys(
                    array_column($attribute->getSource()->getAllOptions(false), 'value'),
                    true
                );
            }
        }
        foreach ($parts as $part) {
            if (!isset($this->ids[$code][$part])) {
                return false;
            }
        }
        return true;
    }
}
