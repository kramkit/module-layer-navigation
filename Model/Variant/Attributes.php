<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\Variant;

use KramKit\LayerNavigation\Model\RequestResetInterface;
use Magento\Catalog\Api\Data\ProductInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\EntityManager\MetadataPool;

final class Attributes implements RequestResetInterface
{
    private ?array $codes = null;
    private array $lastBatch = [];
    private array $lastLinks = [];

    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly MetadataPool $metadata
    ) {
    }

    public function codes(): array
    {
        if ($this->codes === null) {
            $db = $this->resource->getConnection();
            $query = $db->select()->distinct()
                ->from(['a' => $this->resource->getTableName('catalog_product_super_attribute')], [])
                ->join(['e' => $this->resource->getTableName('eav_attribute')], 'e.attribute_id = a.attribute_id', [
                    'attribute_code', 'attribute_id',
                ]);
            $this->codes = array_map('intval', $db->fetchPairs($query));
        }
        return $this->codes;
    }

    /** Read only links for the current index batch. Parent and child identifiers differ on staged catalogs. */
    public function links(array $productIds): array
    {
        if ($productIds === $this->lastBatch) {
            return $this->lastLinks;
        }
        $db = $this->resource->getConnection();
        $link = $this->metadata->getMetadata(ProductInterface::class)->getLinkField();
        $links = $this->resource->getTableName('catalog_product_super_link');
        $attributes = $this->resource->getTableName('catalog_product_super_attribute');
        $query = $db->select()
            ->from(['p' => $this->resource->getTableName('catalog_product_entity')], ['parent' => 'entity_id'])
            ->join(['l' => $links], 'p.' . $link . ' = l.parent_id', [
                'child' => 'product_id',
            ])
            ->join(['a' => $attributes], 'a.product_id = l.parent_id', [])
            ->join(['e' => $this->resource->getTableName('eav_attribute')], 'e.attribute_id = a.attribute_id', [
                'code' => 'attribute_code', 'attr_id' => 'attribute_id',
            ])
            ->where('p.entity_id IN (?)', $productIds);
        $this->lastBatch = $productIds;
        return $this->lastLinks = $db->fetchAll($query);
    }

    // phpcs:ignore PSR2.Methods.MethodDeclaration.Underscore -- Magento lifecycle contract.
    public function _resetState(): void
    {
        $this->codes = null;
        $this->lastBatch = $this->lastLinks = [];
    }
}
