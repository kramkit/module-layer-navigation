<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\Resolver;

use Magento\Catalog\Model\Product;
use Magento\Framework\GraphQl\Config\Element\Field;
use Magento\Framework\GraphQl\Exception\GraphQlInputException;
use Magento\Framework\GraphQl\Query\Resolver\BatchResolverInterface;
use Magento\Framework\GraphQl\Query\Resolver\BatchResponse;
use Magento\Framework\GraphQl\Query\Resolver\ContextInterface;
use WeakMap;

class MoreFromBrand implements BatchResolverInterface
{
    private const MAX_REQUESTS = 100;
    private const MAX_BRANDS = 12;
    private const MAX_LIMIT = 12;

    /** @var WeakMap<ContextInterface, array> */
    private WeakMap $candidates;

    public function __construct(private readonly RelatedSource $source, private readonly ContextStore $scope)
    {
        $this->candidates = new WeakMap();
    }

    public function resolve(ContextInterface $context, Field $field, array $requests): BatchResponse
    {
        $store = $this->scope->get($context);
        if (count($requests) > self::MAX_REQUESTS) {
            throw new GraphQlInputException(__('Request More from Brand for at most %1 products.', self::MAX_REQUESTS));
        }
        $configuredLimit = $this->source->limit();
        $parents = [];
        $queries = [];
        foreach ($requests as $request) {
            $limit = $request->getArgs()['limit'] ?? $configuredLimit;
            if ($limit < 1 || $limit > self::MAX_LIMIT) {
                throw new GraphQlInputException(__('Use a related product limit from 1 to %1.', self::MAX_LIMIT));
            }
            $product = $request->getValue()['model'] ?? null;
            $id = $product instanceof Product ? (int) $product->getId() : 0;
            if ($id > 0) {
                $parents[$id] = $product;
            }
            $queries[] = [$request, $id, min($configuredLimit, $limit)];
        }

        $attribute = $this->source->attributeCode();
        $brands = $attribute && $parents ? $this->source->parentBrands($parents, $attribute, $store) : [];
        $candidates = $this->candidates[$context] ?? [];
        $needed = array_diff(array_unique($brands), array_keys($candidates));
        if (count($candidates) + count($needed) > self::MAX_BRANDS) {
            throw new GraphQlInputException(__('Request More from Brand for at most %1 brands.', self::MAX_BRANDS));
        }
        foreach ($needed as $brand) {
            $candidates[$brand] = $this->source->candidates($attribute, $brand, $configuredLimit);
        }
        $this->candidates[$context] = $candidates;

        $response = new BatchResponse();
        foreach ($queries as [$request, $id, $limit]) {
            $rows = $candidates[$brands[$id] ?? 0] ?? [];
            unset($rows[$id]);
            $response->addResponse($request, array_slice(array_values($rows), 0, $limit));
        }

        return $response;
    }
}
