<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Block\Adminhtml\Analytics;

use KramKit\LayerNavigation\Model\Analytics\Report as UsageReport;
use Magento\Backend\Block\Template;
use Magento\Backend\Block\Template\Context;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Store\Model\StoreManagerInterface;

class Report extends Template
{
    public function __construct(
        Context $context,
        private readonly UsageReport $usage,
        private readonly StoreManagerInterface $stores,
        private readonly AuthorizationInterface $authorization,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    public function stores(): array
    {
        return $this->stores->getStores();
    }

    public function selectedStore(): int
    {
        $value = $this->getRequest()->getParam('store_id');
        if (is_scalar($value) && ctype_digit((string) $value)) {
            return (int) $value;
        }
        $stores = $this->stores();
        $store = reset($stores);
        return $store ? (int) $store->getId() : 0;
    }

    public function report(): array
    {
        try {
            $from = $this->getRequest()->getParam('from', '');
            $to = $this->getRequest()->getParam('to', '');
            return $this->usage->read(
                $this->selectedStore(),
                is_string($from) ? $from : 'invalid',
                is_string($to) ? $to : 'invalid',
                $this->selectedCategory()
            );
        } catch (LocalizedException $exception) {
            return ['error' => $exception->getMessage()];
        }
    }

    public function selectedCategory(): int
    {
        $value = filter_var($this->getRequest()->getParam('category_id', '0'), FILTER_VALIDATE_INT);
        return $value === false ? -1 : $value;
    }

    public function canApply(): bool
    {
        return $this->authorization->isAllowed('KramKit_LayerNavigation::analytics_apply');
    }
}
