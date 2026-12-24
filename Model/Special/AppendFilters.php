<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\Special;

use KramKit\LayerNavigation\Model\Config;
use Magento\Catalog\Model\Layer;
use Magento\Catalog\Model\Layer\FilterList;
use Magento\CatalogSearch\Model\ResourceModel\Fulltext\Collection;

final class AppendFilters
{
    public function __construct(
        private readonly FilterFactory $factory,
        private readonly Facets $facets,
        private readonly Config $config
    ) {
    }

    public function afterGetFilters(FilterList $subject, array $filters, Layer $layer): array
    {
        $enabled = $this->facets->enabled();
        if ($enabled === [] || !$layer->getProductCollection() instanceof Collection) {
            return $filters;
        }
        $existing = [];
        foreach ($filters as $filter) {
            $existing[$filter->getRequestVar()] = true;
        }
        foreach ($enabled as $key) {
            if (isset($existing[$key])) {
                continue;
            }
            $filter = $this->factory->create([
                'layer' => $layer,
                'data' => [
                    'facets' => $this->facets,
                    'profile' => $this->config->profile($key),
                    'show_help' => $this->config->showHelp(),
                ],
            ]);
            $filter->setRequestVar($key);
            if ($this->facets->selection($key) !== null) {
                $filter->setItems([]);
            }
            $filters[] = $filter;
        }
        return $filters;
    }
}
