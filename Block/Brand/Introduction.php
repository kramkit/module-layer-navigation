<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Block\Brand;

use KramKit\LayerNavigation\Model\Brand\Settings;
use Magento\Cms\Api\GetPageByIdentifierInterface;
use Magento\Cms\Model\Page;
use Magento\Cms\Model\Template\FilterProvider;
use Magento\Framework\DataObject\IdentityInterface;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\View\Element\Template;
use Magento\Framework\View\Element\Template\Context;

class Introduction extends Template implements IdentityInterface
{
    private ?int $pageId = null;

    public function __construct(
        Context $context,
        private readonly Settings $settings,
        private readonly GetPageByIdentifierInterface $pages,
        private readonly FilterProvider $filters,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    // phpcs:ignore PSR2.Methods.MethodDeclaration.Underscore -- Magento rendering hook.
    protected function _toHtml(): string
    {
        $identifier = $this->settings->directoryPage();
        if ($identifier === '' || $this->getRequest()->getParam(Directory::POPUP_PARAM) === '1') {
            return '';
        }
        $store = (int) $this->_storeManager->getStore()->getId();
        try {
            $page = $this->pages->execute($identifier, $store);
        } catch (NoSuchEntityException) {
            return '';
        }
        if (!$page->isActive()) {
            return '';
        }
        $this->pageId = (int) $page->getId();
        return $this->filters->getPageFilter()->setStoreId($store)->filter((string) $page->getContent());
    }

    public function getIdentities(): array
    {
        return $this->pageId === null ? [] : [Page::CACHE_TAG . '_' . $this->pageId];
    }
}
