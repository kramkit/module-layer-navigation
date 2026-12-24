<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\Analytics;

use Magento\Catalog\Api\CategoryRepositoryInterface;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Store\Model\StoreManagerInterface;

final class Collector
{
    public function __construct(
        private readonly StoreManagerInterface $stores,
        private readonly CategoryRepositoryInterface $categories,
        private readonly Attributes $attributes,
        private readonly Usage $usage,
        private readonly Settings $settings
    ) {
    }

    public function collect(
        string $receipt,
        mixed $added,
        mixed $selection,
        int $category,
        mixed $session = null,
        bool $emptyResult = false,
        bool $verifiedSuccess = false
    ): bool {
        $store = $this->stores->getStore();
        $id = (int) $store->getId();
        if (!$this->settings->enabled($id) || !preg_match('/^[0-9a-f]{32}$/D', $receipt) || $category < 0) {
            return false;
        }
        if ($category > 0) {
            try {
                $model = $this->categories->get($category, $id);
                $path = explode('/', (string) $model->getPath());
                if (!$model->getIsActive() || ($path[1] ?? '') !== (string) $store->getRootCategoryId()) {
                    return false;
                }
            } catch (NoSuchEntityException) {
                return false;
            }
        }
        $options = $this->attributes->resolve($added, $id);
        $all = $selection === null ? $options : $this->attributes->resolve($selection, $id);
        if (!$options || !$all) {
            return false;
        }
        foreach ($options as $option) {
            if (!in_array($option, $all, true)) {
                return false;
            }
        }
        $token = $this->settings->sessions($id) && is_string($session) && preg_match('/^[0-9a-f]{32}$/D', $session)
            ? $session : null;
        $this->usage->record(
            $id,
            $receipt,
            $options,
            $category,
            $all,
            $token,
            $emptyResult ? (int) $store->getWebsiteId() : null,
            $verifiedSuccess && !$emptyResult && $this->settings->adaptive($id)
        );
        return true;
    }
}
