<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\Content;

use Magento\Framework\App\RequestInterface;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Store\Model\StoreManagerInterface;

final class AdminScope
{
    public function __construct(private readonly StoreManagerInterface $stores)
    {
    }

    /** @return array{store: int, roots: list<int>, views: array} */
    public function resolve(RequestInterface $request): array
    {
        $storeCode = $request->getParam('scope_store');
        $websiteCode = $request->getParam('scope_website');
        if (is_string($storeCode) && $storeCode !== '') {
            $store = $this->stores->getStore($storeCode);
            if ((int) $store->getId() <= 0) {
                throw new NoSuchEntityException(__('Select a storefront.'));
            }
            return [
                'store' => (int) $store->getId(),
                'roots' => [(int) $store->getRootCategoryId()],
                'views' => [$store],
            ];
        }
        if (is_string($websiteCode) && $websiteCode !== '') {
            $website = $this->stores->getWebsite($websiteCode);
            $default = $website->getDefaultStore();
            if (!$default || !(int) $default->getId()) {
                throw new NoSuchEntityException(__('Select a website with a storefront.'));
            }
            return [
                'store' => (int) $default->getId(),
                'roots' => array_values(array_unique(array_map(
                    static fn ($group): int => (int) $group->getRootCategoryId(),
                    $website->getGroups()
                ))),
                'views' => $website->getStores(),
            ];
        }
        return ['store' => 0, 'roots' => [], 'views' => $this->stores->getStores()];
    }
}
