<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Plugin\Facet;

use KramKit\LayerNavigation\Model\Facet\FacetCounts;
use Magento\CatalogSearch\Model\ResourceModel\Fulltext\Collection as FulltextCollection;

final class Collection
{
    public function __construct(private readonly FacetCounts $facetCounts)
    {
    }

    public function afterGetFacetedData(FulltextCollection $subject, array $result, string $field): array
    {
        return $this->facetCounts->get($subject, $field) ?? $result;
    }
}
