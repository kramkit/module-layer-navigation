<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\Brand;

use Magento\Sitemap\Model\ItemProvider\ItemProviderInterface;
use Magento\Sitemap\Model\SitemapItemInterfaceFactory;
use Magento\Store\Model\StoreManagerInterface;

final class Sitemap implements ItemProviderInterface
{
    public function __construct(
        private readonly Settings $settings,
        private readonly Catalog $catalog,
        private readonly StoreManagerInterface $stores,
        private readonly SitemapItemInterfaceFactory $items
    ) {
    }

    public function getItems($storeId): array
    {
        $previous = $this->stores->getStore()->getId();
        $this->stores->setCurrentStore((int) $storeId);
        try {
            if (!$this->settings->enabled() || !$this->settings->flag('sitemap')) {
                return [];
            }
            return array_map(fn (array $brand) => $this->items->create([
                'url' => $this->settings->landingPath($brand['slug']),
                'priority' => 0.5,
                'changeFrequency' => 'weekly',
            ]), $this->catalog->items(placement: 'sitemap', showEmpty: !$this->settings->excludeEmptySitemap()));
        } finally {
            $this->stores->setCurrentStore($previous);
        }
    }
}
