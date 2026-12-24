<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Block\Adminhtml\Brand;

use KramKit\LayerNavigation\Model\Brand\Editor;
use KramKit\LayerNavigation\Model\Brand\Metadata;
use Magento\Backend\Block\Template;
use Magento\Cms\Model\ResourceModel\Block\CollectionFactory;
use Magento\Framework\App\Request\DataPersistorInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Store\Api\StoreRepositoryInterface;

class Management extends Template
{
    public const PAGE_SIZE = 50;

    public function __construct(
        Template\Context $context,
        private readonly Editor $editor,
        private readonly StoreRepositoryInterface $stores,
        private readonly CollectionFactory $cmsBlocks,
        private readonly DataPersistorInterface $persistor,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    public function stores(): array
    {
        $result = [];
        foreach ($this->stores->getList() as $store) {
            if ((int) $store->getId() > 0) {
                $result[(int) $store->getId()] = $store->getName() . ' (' . $store->getCode() . ')';
            }
        }
        return $result;
    }

    public function data(int $store): array
    {
        $labels = $this->editor->labels($store);
        $details = $this->editor->details($store);
        $rows = [];
        foreach ($labels as $id => $label) {
            $row = $details[$id] ?? [];
            $rows[$id] = array_replace([
                'label' => $label,
                'short_description' => $row['description'] ?? '',
                'small_alt' => $row['alt'] ?? '',
                'slider_position' => $row['position'] ?? null,
                'show_directory' => true,
                'show_slider' => true,
                'allow_empty' => in_array($store, $row['empty_stores'] ?? [], true),
            ], $row);
        }
        return $rows;
    }

    public function displayFields(int $store, int $id, array $row): array
    {
        foreach (Metadata::FLAGS as $field) {
            $row[$field] = empty($row[$field]) ? '0' : '1';
        }
        $row['product_positions'] = implode(', ', $row['product_positions'] ?? []);
        $saved = $this->persistor->get('kramkit_brand_edit');
        if (is_array($saved) && $saved['store'] === $store && $saved['option'] === $id) {
            $this->persistor->clear('kramkit_brand_edit');
            if (is_array($saved['fields'])) {
                $row = array_replace($row, array_filter($saved['fields'], 'is_string'));
            }
        }
        return $row;
    }

    public function cmsBlocks(int $store): array
    {
        $collection = $this->cmsBlocks->create()->addStoreFilter($store)->addFieldToFilter('is_active', 1);
        $blocks = [];
        foreach ($collection as $block) {
            $blocks[(string) $block->getIdentifier()] = (string) $block->getTitle();
        }
        asort($blocks, SORT_NATURAL | SORT_FLAG_CASE);
        return $blocks;
    }

    public function selectedStore(array $stores): int
    {
        $id = (int) $this->getRequest()->getParam('store', array_key_first($stores));
        if (!isset($stores[$id])) {
            throw new LocalizedException(__('Select a store view.'));
        }
        return $id;
    }
}
