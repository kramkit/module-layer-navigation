<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Plugin\Facet;

use KramKit\LayerNavigation\Model\Facet\FacetCounts;
use Magento\Framework\Search\Request\Config;

final class RequestConfig
{
    public function __construct(private readonly FacetCounts $counts)
    {
    }

    /** Limit only the secondary count query. Magento uses the original definition for all product requests. */
    public function afterGet(Config $subject, mixed $result, ?string $path = null): mixed
    {
        $bucket = $this->counts->requestedBucket($path);
        if ($bucket !== null && is_array($result) && isset($result['aggregations'][$bucket])) {
            $result['aggregations'] = [$bucket => $result['aggregations'][$bucket]];
        }
        return $result;
    }
}
