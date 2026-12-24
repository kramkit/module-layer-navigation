<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Test\Unit;

use KramKit\LayerNavigation\Model\Config;
use Magento\Framework\App\Config\ScopeConfigInterface;
use KramKit\LayerNavigation\Plugin\Content\CachedPolicies;
use KramKit\LayerNavigation\Plugin\Content\CachePolicyData;
use Laminas\Http\Header\ContentType;
use Magento\Csp\Model\Collector\DynamicCollector;
use Magento\Csp\Model\Collector\FetchPolicyMerger;
use Magento\Csp\Model\Policy\FetchPolicy;
use Magento\Framework\App\PageCache\Kernel;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\Response\Http as Response;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\PageCache\Model\Cache\Type;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CachedPoliciesTest extends TestCase
{
    private const FIELD = 'kramkit_csp_script_hashes';
    private const ALLOWED_SCRIPT = 'window.registered = true;';
    private const UNREGISTERED_SCRIPT = 'window.unregistered = true;';

    public function testCacheRoundTripPreservesOnlyRegisteredScriptHashes(): void
    {
        $serializer = new Json();
        $allowedHash = base64_encode(hash('sha256', self::ALLOWED_SCRIPT, true));
        $body = '<script>' . self::ALLOWED_SCRIPT . '</script><script>' . self::UNREGISTERED_SCRIPT . '</script>';
        $entry = $this->entry($body);
        $response = $this->response($body);
        $kernel = $this->createStub(Kernel::class);
        $cache = $this->createStub(Type::class);
        $collector = new DynamicCollector(new FetchPolicyMerger());
        $collector->add(new FetchPolicy(
            'script-src',
            noneAllowed: false,
            hostSources: ['https://theme.test'],
            evalAllowed: true,
            nonceValues: ['example-nonce'],
            hashValues: [$allowedHash => 'sha256', 'invalid' => 'sha512'],
            dynamicAllowed: true,
            eventHandlersAllowed: true
        ));
        $collector->add(new FetchPolicy('style-src', noneAllowed: false, hashValues: [$allowedHash => 'sha256']));
        $cacheData = new CachePolicyData($collector, $serializer);
        $plugin = new CachedPolicies($this->request('catalog_category_view'), $cacheData, $this->config());

        $payload = null;
        $plugin->aroundProcess($kernel, function (Response $original) use (
            $cacheData,
            $cache,
            $entry,
            $response,
            $serializer,
            &$payload
        ): void {
            self::assertSame($response, $original);
            [$payload, $identifier, $tags, $ttl] = $cacheData->beforeSave(
                $cache,
                $serializer->serialize($entry),
                'store-and-filters',
                ['cat_c_12'],
                3600
            );
            self::assertSame(['store-and-filters', ['cat_c_12'], 3600], [$identifier, $tags, $ttl]);
        }, $response);
        self::assertSame($entry + [self::FIELD => [$allowedHash => 'sha256']], $serializer->unserialize($payload));
        self::assertNull($cacheData->beforeSave($cache, $payload, 'unrelated'));

        $hitCollector = new DynamicCollector(new FetchPolicyMerger());
        $hitCacheData = new CachePolicyData($hitCollector, $serializer);
        $hit = new CachedPolicies($this->request(''), $hitCacheData, $this->config());
        self::assertSame($payload, $hitCacheData->afterLoad($cache, $payload));
        self::assertSame([], $hitCollector->collect());

        $load = static function () use ($cache, $hitCacheData, $payload, $response): Response {
            self::assertSame($payload, $hitCacheData->afterLoad($cache, $payload));
            return $response;
        };
        self::assertSame($response, $hit->aroundLoad($kernel, $load));
        self::assertCount(1, $hitCollector->collect());
        self::assertSame("'sha256-$allowedHash'", $hitCollector->collect()[0]->getValue());
    }

    #[DataProvider('listingResponses')]
    public function testCaptureScope(
        string $action,
        int $status,
        ?string $contentType,
        bool $expected,
        bool $enabled = true
    ): void {
        $serializer = new Json();
        $collector = new DynamicCollector(new FetchPolicyMerger());
        $hash = base64_encode(hash('sha384', self::ALLOWED_SCRIPT, true));
        $collector->add(new FetchPolicy('script-src', noneAllowed: false, hashValues: [$hash => 'sha384']));
        $cacheData = new CachePolicyData($collector, $serializer);
        $plugin = new CachedPolicies($this->request($action), $cacheData, $this->config($enabled));
        $kernel = $this->createStub(Kernel::class);
        $cache = $this->createStub(Type::class);
        $entry = $serializer->serialize($this->entry('body', $status));
        $processed = false;
        $process = static function () use ($cacheData, $cache, $entry, $expected, &$processed): void {
            $processed = true;
            self::assertSame($expected, $cacheData->beforeSave($cache, $entry, 'key') !== null);
        };
        $plugin->aroundProcess($kernel, $process, $this->response('body', $status, $contentType));
        self::assertTrue($processed);
    }

    public static function listingResponses(): array
    {
        return [
            'disabled' => ['catalog_category_view', 200, null, false, false],
            'native category and category forwards' => ['catalog_category_view', 200, null, true],
            'search' => ['catalogsearch_result_index', 200, 'text/html; charset=UTF-8', true],
            'brand directory' => ['brands_brand_index', 200, null, true],
            'product' => ['catalog_product_view', 200, null, false],
            'JSON representation' => ['catalog_category_view', 200, 'application/json; charset=UTF-8', false],
            'not found' => ['catalog_category_view', 404, null, false],
        ];
    }

    public function testMissLegacyMalformedAndMismatchedResponsesCannotAddPolicies(): void
    {
        $serializer = new Json();
        $collector = new DynamicCollector(new FetchPolicyMerger());
        $cacheData = new CachePolicyData($collector, $serializer);
        $plugin = new CachedPolicies($this->request(''), $cacheData, $this->config());
        $kernel = $this->createStub(Kernel::class);
        $cache = $this->createStub(Type::class);
        $response = $this->response('matched body');
        $validHash = base64_encode(hash('sha256', self::ALLOWED_SCRIPT, true));
        $records = [
            [false, false],
            [$this->entry('matched body'), $response],
            [$this->entry('matched body') + [self::FIELD => 'invalid'], $response],
            [$this->entry('matched body') + [self::FIELD => [$validHash => 'sha512', 'x' => 'sha256']], $response],
            [$this->entry('different body') + [self::FIELD => [$validHash => 'sha256']], $response],
            [$this->entry('matched body') + [self::FIELD => [$validHash => 'sha256']], false],
        ];

        foreach ($records as [$record, $result]) {
            $payload = $record === false ? false : $serializer->serialize($record);
            $loaded = $plugin->aroundLoad($kernel, static function () use ($cacheData, $cache, $payload, $result) {
                self::assertSame($payload, $cacheData->afterLoad($cache, $payload));
                return $result;
            });
            self::assertSame($result, $loaded);
            self::assertSame([], $collector->collect());
        }
    }

    private function entry(string $body, int $status = 200): array
    {
        return [
            'content' => $body,
            'status_code' => $status,
            'headers' => ['Content-Type' => 'text/html'],
            'context' => ['data' => ['store' => 'test'], 'default' => ['store' => 'default']],
        ];
    }

    private function config(bool $enabled = true): Config
    {
        $settings = $this->createStub(ScopeConfigInterface::class);
        $settings->method('isSetFlag')->willReturn($enabled);
        return new Config($settings);
    }

    private function request(string $action): Http
    {
        $request = $this->createStub(Http::class);
        $request->method('getFullActionName')->willReturn($action);
        return $request;
    }

    private function response(string $body, int $status = 200, ?string $contentType = null): Response
    {
        $response = $this->createStub(Response::class);
        $response->method('getContent')->willReturn($body);
        $response->method('getStatusCode')->willReturn($status);
        $response->method('getHeader')->willReturn(
            $contentType === null ? false : ContentType::fromString('Content-Type: ' . $contentType)
        );
        return $response;
    }
}
