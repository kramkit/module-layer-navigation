<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\Source;

use Magento\Cms\Model\ResourceModel\Page\CollectionFactory;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Data\OptionSourceInterface;
use Magento\Store\Model\StoreManagerInterface;

final class DirectoryPages implements OptionSourceInterface
{
    public function __construct(
        private readonly CollectionFactory $pages,
        private readonly StoreManagerInterface $stores,
        private readonly RequestInterface $request
    ) {
    }

    public function toOptionArray(): array
    {
        $storeId = (int) $this->request->getParam('store');
        $websiteId = (int) $this->request->getParam('website');
        $visible = [];
        foreach ($this->stores->getStores() as $store) {
            $id = (int) $store->getId();
            if ($storeId ? $id !== $storeId : ($websiteId && (int) $store->getWebsiteId() !== $websiteId)) {
                continue;
            }
            $pages = $this->pages->create()->addFieldToFilter('is_active', 1)->addStoreFilter($id);
            $current = [];
            foreach ($pages as $page) {
                $identifier = $page->getIdentifier();
                $current[$identifier] = $page->getTitle() . ' (' . $identifier . ')';
            }
            $visible[] = $current;
        }
        $options = [['value' => '', 'label' => __('No CMS introduction')]];
        if ($visible) {
            $shared = array_intersect_key(...$visible);
            natcasesort($shared);
            foreach ($shared as $identifier => $label) {
                $options[] = ['value' => (string) $identifier, 'label' => $label];
            }
        }
        return $options;
    }
}
