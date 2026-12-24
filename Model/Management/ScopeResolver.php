<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\Management;

use Magento\Framework\Exception\InputException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\StoreManagerInterface;

final class ScopeResolver
{
    public function __construct(private readonly StoreManagerInterface $stores)
    {
    }

    public function resolve(string $scope, string $code): Scope
    {
        if ($scope === 'default' && $code === 'default') {
            return new Scope('default', $code, 0, 0, $this->roots());
        }
        if (
            !in_array($scope, [ScopeInterface::SCOPE_WEBSITES, ScopeInterface::SCOPE_STORES], true)
            || !preg_match('/^[a-z][a-z0-9_]{0,31}$/D', $code)
        ) {
            throw new InputException(__('Use default/default, websites/<code> or stores/<code>.'));
        }
        if ($scope === ScopeInterface::SCOPE_STORES) {
            $store = $this->stores->getStore($code);
            $id = (int) $store->getId();
            if ($id === 0 || $store->getCode() !== $code) {
                throw new NoSuchEntityException(__('Unknown store scope.'));
            }

            $roots = [$id => (int) $store->getRootCategoryId()];
            return new Scope($scope, $code, $id, (int) $store->getWebsiteId(), $roots);
        }
        $website = $this->stores->getWebsite($code);
        $id = (int) $website->getId();
        if ($id === 0 || $website->getCode() !== $code) {
            throw new NoSuchEntityException(__('Unknown website scope.'));
        }

        return new Scope($scope, $code, $id, $id, $this->roots($id));
    }

    private function roots(?int $websiteId = null): array
    {
        $roots = [];
        foreach ($this->stores->getStores() as $store) {
            if ($websiteId === null || (int) $store->getWebsiteId() === $websiteId) {
                $roots[(int) $store->getId()] = (int) $store->getRootCategoryId();
            }
        }

        return $roots;
    }
}
