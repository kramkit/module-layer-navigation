<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\Resolver;

use Magento\Framework\GraphQl\Exception\GraphQlInputException;
use Magento\Framework\GraphQl\Query\Resolver\ContextInterface;
use Magento\GraphQl\Model\Query\ContextInterface as GraphQlContext;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;

class ContextStore
{
    public function __construct(private readonly StoreManagerInterface $stores)
    {
    }

    public function get(ContextInterface $context): StoreInterface
    {
        $store = $context instanceof GraphQlContext ? $context->getExtensionAttributes()->getStore() : null;
        $this->assertCurrent($store);
        return $store;
    }

    public function assertCurrent(?StoreInterface $store): void
    {
        $id = (int) $store?->getId();
        if ($id < 1 || $id !== (int) $this->stores->getStore()->getId()) {
            throw new GraphQlInputException(__('Select a storefront for the brand query.'));
        }
    }
}
