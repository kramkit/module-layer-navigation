<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\Resolver;

use KramKit\LayerNavigation\Model\Brand\Catalog;
use KramKit\LayerNavigation\Model\Brand\Settings;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Exception\StateException;
use Magento\Framework\GraphQl\Config\Element\Field;
use Magento\Framework\GraphQl\Exception\GraphQlInputException;
use Magento\Framework\GraphQl\Query\ResolverInterface;
use Magento\Framework\GraphQl\Schema\Type\ResolveInfo;

class BrandRelated implements ResolverInterface
{
    public function __construct(
        private readonly Catalog $catalog,
        private readonly Settings $settings,
        private readonly RelatedSource $source,
        private readonly ContextStore $scope
    ) {
    }

    public function resolve(
        Field $field,
        $context,
        ResolveInfo $info,
        ?array $value = null,
        ?array $args = null
    ): ?array {
        $store = $this->scope->get($context);
        $id = (int) ($args['productId'] ?? 0);
        $limit = $args['limit'] ?? $this->source->limit();
        if ($id < 1 || $limit < 1 || $limit > 12) {
            throw new GraphQlInputException(__('Use a positive product ID and item limit from 1 to 12.'));
        }
        $attribute = $this->source->attributeCode();
        if (!$attribute) {
            return null;
        }
        try {
            $product = $this->source->visibleProduct($id, $attribute, $store);
            $brand = $product ? $this->catalog->brand((int) $product->getData($attribute)) : null;
        } catch (NoSuchEntityException | StateException) {
            return null;
        }
        if (!$brand) {
            return null;
        }
        $limit = min($limit, $this->source->limit());
        $candidates = $this->source->candidates($attribute, $brand['id'], $limit);
        unset($candidates[$id]);
        return [
            'title' => $this->settings->relatedTitle($brand),
            'items' => array_slice(array_values($candidates), 0, $limit),
        ];
    }
}
