<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Test\Unit;

use KramKit\LayerNavigation\Model\Config;
use KramKit\LayerNavigation\Plugin\Content\ListingScript;
use Magento\Csp\Helper\CspNonceProvider;
use Magento\Csp\Helper\InlineUtil;
use Magento\Csp\Model\Collector\DynamicCollector;
use Magento\Csp\Model\Collector\FetchPolicyMerger;
use Magento\Csp\Model\Policy\FetchPolicy;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Escaper;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\View\Helper\SecureHtmlRender\TagData;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ListingScriptTest extends TestCase
{
    private const NONCE = 'dGVzdC1yZXF1ZXN0LW5vbmNl';
    private const LISTING = 'catalog_category_view';

    #[DataProvider('listingScripts')]
    public function testReplacesMagentoNonceWithHashOfRenderedScript(
        string $action,
        string $content,
        bool $isTextContent,
        string $browserContent
    ): void {
        if (!class_exists(CspNonceProvider::class)) {
            self::markTestSkipped('This Magento version does not generate script nonces.');
        }
        $collector = new DynamicCollector(new FetchPolicyMerger());
        $plugin = $this->plugin($action, $collector);
        $subject = $this->createStub(InlineUtil::class);
        $attributes = ['type' => 'text/javascript', 'data-component' => 'listing'];
        $original = new TagData('script', $attributes, $content, $isTextContent);
        $processed = new TagData('script', $attributes + ['nonce' => self::NONCE], $content, $isTextContent);

        $result = $plugin->afterProcessTag($subject, $processed, $original);

        self::assertSame('script', $result->getTag());
        self::assertSame($attributes, $result->getAttributes());
        self::assertSame($content, $result->getContent());
        self::assertSame($isTextContent, $result->isTextContent());
        $policies = $collector->collect();
        self::assertCount(1, $policies);
        self::assertInstanceOf(FetchPolicy::class, $policies[0]);
        self::assertSame('script-src', $policies[0]->getId());
        $hash = base64_encode(hash('sha256', $browserContent, true));
        self::assertSame([$hash => 'sha256'], $policies[0]->getHashes());
        self::assertSame("'sha256-$hash'", $policies[0]->getValue());
    }

    public static function listingScripts(): array
    {
        return [
            'category HTML with mixed newlines' => [
                self::LISTING,
                "\r\nconst message = \"<item>&\";\rconsume(message);\r\n",
                false,
                "\nconst message = \"<item>&\";\nconsume(message);\n",
            ],
            'search with escaped text content' => [
                'catalogsearch_result_index',
                "\r\nconst label = \"<item>&\";\rconsume(label);\r\n",
                true,
                "\nconst label = &quot;&lt;item&gt;&amp;&quot;;\nconsume(label);\n",
            ],
            'brand directory' => ['brands_brand_index', 'prepareBrands();', false, 'prepareBrands();'],
        ];
    }

    #[DataProvider('unmodifiedTags')]
    public function testKeepsOtherResultsWithoutAddingAPolicy(
        string $action,
        TagData $original,
        TagData $processed
    ): void {
        $collector = new DynamicCollector(new FetchPolicyMerger());
        $plugin = $this->plugin($action, $collector);
        $subject = $this->createStub(InlineUtil::class);

        self::assertSame($processed, $plugin->afterProcessTag($subject, $processed, $original));
        self::assertSame([], $collector->collect());
    }

    public static function unmodifiedTags(): array
    {
        $script = 'prepareListing();';
        $inline = new TagData('script', [], $script, false);
        $nonce = ['nonce' => self::NONCE];
        $processed = new TagData('script', $nonce, $script, false);
        return [
            'product page' => ['catalog_product_view', $inline, $processed],
            'case-sensitive action name' => ['Catalog_category_view', $inline, $processed],
            'non-script tag' => [
                self::LISTING,
                new TagData('style', [], 'body { color: black; }', false),
                new TagData('style', $nonce, 'body { color: black; }', false),
            ],
            'null content' => [
                self::LISTING,
                new TagData('script', [], null, false),
                new TagData('script', $nonce, null, false),
            ],
            'empty content' => [
                self::LISTING,
                new TagData('script', [], '', false),
                new TagData('script', $nonce, '', false),
            ],
            'external source' => [
                self::LISTING,
                new TagData('script', ['src' => '/listing.js'], $script, false),
                new TagData('script', $nonce + ['src' => '/listing.js'], $script, false),
            ],
            'empty uppercase source attribute' => [
                self::LISTING,
                new TagData('script', ['SRC' => ''], $script, false),
                new TagData('script', $nonce + ['SRC' => ''], $script, false),
            ],
            'no generated nonce' => [self::LISTING, $inline, new TagData('script', [], $script, false)],
            'different generated nonce' => [
                self::LISTING,
                $inline,
                new TagData('script', ['nonce' => 'another-nonce'], $script, false),
            ],
            'caller nonce' => [self::LISTING, new TagData('script', $nonce, $script, false), $processed],
            'caller uppercase nonce' => [
                self::LISTING,
                new TagData('script', ['NONCE' => 'caller-nonce'], $script, false),
                new TagData('script', ['NONCE' => 'caller-nonce'] + $nonce, $script, false),
            ],
        ];
    }

    public function testDisabledNavigationPreservesTheOriginalNonce(): void
    {
        $collector = new DynamicCollector(new FetchPolicyMerger());
        $plugin = $this->plugin(self::LISTING, $collector, false);
        $original = new TagData('script', [], 'run();', false);
        $processed = new TagData('script', ['nonce' => self::NONCE], 'run();', false);
        $result = $plugin->afterProcessTag($this->createStub(InlineUtil::class), $processed, $original);
        self::assertSame($processed, $result);
        self::assertSame([], $collector->collect());
    }

    public function testWithoutMagentoNonceProviderKeepsTheOriginalPolicy(): void
    {
        if (class_exists(CspNonceProvider::class)) {
            self::markTestSkipped('This check requires Magento without a nonce provider.');
        }
        $collector = new DynamicCollector(new FetchPolicyMerger());
        $objectManager = $this->createMock(ObjectManagerInterface::class);
        $objectManager->expects($this->never())->method('get');
        $plugin = $this->plugin(self::LISTING, $collector, objectManager: $objectManager);
        $original = new TagData('script', [], 'run();', false);
        $processed = new TagData('script', ['nonce' => self::NONCE], 'run();', false);

        $result = $plugin->afterProcessTag($this->createStub(InlineUtil::class), $processed, $original);

        self::assertSame($processed, $result);
        self::assertSame([], $collector->collect());
    }

    private function plugin(
        string $action,
        DynamicCollector $collector,
        bool $enabled = true,
        ?ObjectManagerInterface $objectManager = null
    ): ListingScript {
        $request = $this->createStub(Http::class);
        $request->method('getFullActionName')->willReturn($action);
        if ($objectManager === null) {
            $objectManager = $this->createStub(ObjectManagerInterface::class);
            if (class_exists(CspNonceProvider::class)) {
                $nonceProvider = $this->createStub(CspNonceProvider::class);
                $nonceProvider->method('generateNonce')->willReturn(self::NONCE);
                $objectManager->method('get')->willReturnMap([[CspNonceProvider::class, $nonceProvider]]);
            }
        }
        $settings = $this->createStub(ScopeConfigInterface::class);
        $settings->method('isSetFlag')->willReturn($enabled);
        return new ListingScript($request, $collector, $objectManager, new Escaper(), new Config($settings));
    }
}
