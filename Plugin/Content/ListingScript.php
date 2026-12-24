<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Plugin\Content;

use KramKit\LayerNavigation\Model\Config;
use Magento\Csp\Helper\CspNonceProvider;
use Magento\Csp\Helper\InlineUtil;
use Magento\Csp\Model\Collector\DynamicCollector;
use Magento\Csp\Model\Policy\FetchPolicy;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Escaper;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\View\Helper\SecureHtmlRender\TagData;

/**
 * A cached page cannot reuse Magento's per-request nonce. Register the exact
 * script approved by the secure renderer before the HTML enters page cache.
 */
final class ListingScript
{
    public function __construct(
        private readonly Http $request,
        private readonly DynamicCollector $collector,
        private readonly ObjectManagerInterface $objectManager,
        private readonly Escaper $escaper,
        private readonly Config $config
    ) {
    }

    public function afterProcessTag(InlineUtil $subject, TagData $result, TagData $tagData): TagData
    {
        $attributes = $result->getAttributes();
        $content = $result->getContent();
        if (
            $result->getTag() !== 'script' || $content === null || $content === ''
            || array_key_exists('src', array_change_key_case($attributes))
            || array_key_exists('nonce', array_change_key_case($tagData->getAttributes()))
            || !is_string($attributes['nonce'] ?? null) || $attributes['nonce'] === ''
            || !in_array($this->request->getFullActionName(), CachedPolicies::LISTINGS, true)
            || !$this->config->isEnabled()
            || !class_exists(CspNonceProvider::class)
            || !hash_equals($this->objectManager->get(CspNonceProvider::class)->generateNonce(), $attributes['nonce'])
        ) {
            return $result;
        }

        $source = $result->isTextContent() ? $this->escaper->escapeHtml($content) : $content;
        $hash = base64_encode(hash('sha256', str_replace(["\r\n", "\r"], "\n", $source), true));
        $this->collector->add(new FetchPolicy('script-src', noneAllowed: false, hashValues: [$hash => 'sha256']));
        unset($attributes['nonce']);
        return new TagData('script', $attributes, $content, $result->isTextContent());
    }
}
