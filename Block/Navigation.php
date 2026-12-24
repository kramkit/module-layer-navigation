<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Block;

use KramKit\LayerNavigation\Model\Cache\ListingIdentity;
use KramKit\LayerNavigation\Model\FriendlyUrl\Settings as FriendlySettings;
use Magento\Catalog\Model\Layer\Resolver;
use Magento\Framework\DataObject\IdentityInterface;
use Magento\Framework\View\Element\Template;
use Magento\Store\Model\ScopeInterface;

class Navigation extends Template implements IdentityInterface
{
    public function __construct(
        Template\Context $context,
        private readonly FriendlySettings $friendly,
        private readonly Resolver $layer,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    public function getIdentities(): array
    {
        $store = $this->_storeManager->getStore();
        $id = (int) $store->getId();
        $tags = ListingIdentity::tags((int) $store->getWebsiteId(), $id);
        if ($this->getRequest()->getFullActionName() !== 'catalog_product_view') {
            $tags[] = ListingIdentity::TAG . '_list';
            $tags[] = ListingIdentity::TAG . '_list_s_' . $id;
        }
        return $tags;
    }

    public function getMode(bool $mobile): string
    {
        $mode = $this->setting($mobile ? 'mobile' : 'desktop');
        return in_array($mode, ['instant', 'apply'], true) ? $mode : 'off';
    }

    public function contextKey(): string
    {
        return implode('|', [
            $this->_storeManager->getStore()->getId(),
            $this->getRequest()->getFullActionName(),
            (int) $this->layer->get()->getCurrentCategory()->getId(),
        ]);
    }

    public function friendlyKey(): string
    {
        $request = $this->getRequest();
        $base = $request->getAlias(\Magento\Framework\UrlInterface::REWRITE_REQUEST_PATH_ALIAS);
        if ($request->getFullActionName() !== 'catalog_category_view' || !is_string($base)) {
            return '';
        }
        $codec = $this->friendly->codec();
        return $codec?->accepts($base) ? $codec->key() : '';
    }

    public function listingPath(): string
    {
        if (!$this->showShortcuts() || $this->friendlyKey() === '') {
            return '';
        }
        $store = $this->_storeManager->getStore();
        $base = $store->getBaseUrl(\Magento\Framework\UrlInterface::URL_TYPE_LINK);
        $alias = $this->getRequest()->getAlias(\Magento\Framework\UrlInterface::REWRITE_REQUEST_PATH_ALIAS);
        return (string) parse_url(rtrim($base, '/') . '/' . ltrim((string) $alias, '/'), PHP_URL_PATH);
    }

    public function showShortcuts(): bool
    {
        return $this->setting('shortcuts') === '1';
    }

    /** Only applied layer filters may contribute query keys to a saved view. */
    public function selectionJson(): string
    {
        $filters = [];
        foreach ($this->layer->get()->getState()->getFilters() as $item) {
            $code = (string) $item->getFilter()->getRequestVar();
            $label = trim((string) $this->stripTags($item->getLabel()));
            if ($label !== '' && preg_match('/^[a-zA-Z][a-zA-Z0-9_]{0,63}$/D', $code)) {
                $filters[$code][] = $label;
            }
        }

        return (string) json_encode($filters, JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_UNICODE);
    }

    public function scrollTarget(): string
    {
        $value = $this->setting('scroll');
        return in_array($value, ['1', 'page'], true) ? $value : '0';
    }

    public function getResultCount(): int
    {
        return (int) $this->layer->get()->getProductCollection()->getSize();
    }

    private function setting(string $name): string
    {
        return (string) $this->_scopeConfig->getValue(
            'kramkit_navigation/interaction/' . $name,
            ScopeInterface::SCOPE_STORE
        );
    }
}
