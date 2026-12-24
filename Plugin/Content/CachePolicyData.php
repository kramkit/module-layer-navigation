<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Plugin\Content;

use Magento\Csp\Model\Collector\DynamicCollector;
use Magento\Csp\Model\Policy\FetchPolicy;
use Magento\Framework\App\Response\Http as Response;
use Magento\Framework\Serialize\SerializerInterface;
use Magento\PageCache\Model\Cache\Type;

final class CachePolicyData
{
    private const FIELD = 'kramkit_csp_script_hashes';
    private const DIRECTIVE = 'script-src';
    private const HASH_SIZES = ['sha256' => 32, 'sha384' => 48, 'sha512' => 64];

    private ?Response $responseToSave = null;
    private bool $loading = false;
    private ?array $loadedEntry = null;

    public function __construct(
        private readonly DynamicCollector $collector,
        private readonly SerializerInterface $serializer
    ) {
    }

    public function process(callable $proceed, Response $response, bool $saveHashes): void
    {
        $previousResponse = $this->responseToSave;
        $this->responseToSave = $saveHashes ? $response : null;
        try {
            $proceed($response);
        } finally {
            $this->responseToSave = $previousResponse;
        }
    }

    public function load(callable $proceed): Response|false
    {
        $previousLoading = $this->loading;
        $previousEntry = $this->loadedEntry;
        $this->loading = true;
        $this->loadedEntry = null;
        try {
            $response = $proceed();
            $entry = $this->loadedEntry;
        } finally {
            $this->loading = $previousLoading;
            $this->loadedEntry = $previousEntry;
        }

        if ($entry !== null && $response instanceof Response && $this->matchesResponse($entry, $response)) {
            $hashes = $this->validateHashes($entry[self::FIELD]);
            if ($hashes !== []) {
                $this->collector->add(new FetchPolicy(self::DIRECTIVE, noneAllowed: false, hashValues: $hashes));
            }
        }

        return $response;
    }

    public function beforeSave(Type $subject, $data, $identifier, array $tags = [], $lifeTime = null): ?array
    {
        if ($this->responseToSave === null || !is_string($data)) {
            return null;
        }

        $hashes = $this->collectHashes();
        if ($hashes === []) {
            return null;
        }

        $entry = $this->decodeEntry($data);
        if ($entry === null || !$this->matchesResponse($entry, $this->responseToSave)) {
            return null;
        }

        // Keep the hashes in the same cache record as the body and its native vary context.
        $entry[self::FIELD] = $hashes;
        return [$this->serializer->serialize($entry), $identifier, $tags, $lifeTime];
    }

    public function afterLoad(Type $subject, $result)
    {
        if (!$this->loading) {
            return $result;
        }

        $this->loadedEntry = null;
        if (is_string($result) && str_contains($result, '"' . self::FIELD . '"')) {
            $entry = $this->decodeEntry($result);
            if ($entry !== null && is_array($entry[self::FIELD] ?? null)) {
                $this->loadedEntry = $entry;
            }
        }

        return $result;
    }

    private function decodeEntry(string $data): ?array
    {
        try {
            $entry = $this->serializer->unserialize($data);
        } catch (\InvalidArgumentException) {
            return null;
        }

        return is_array($entry) && is_string($entry['content'] ?? null) && ($entry['status_code'] ?? null) === 200
            && is_array($entry['headers'] ?? null) && is_array($entry['context'] ?? null) ? $entry : null;
    }

    private function matchesResponse(array $entry, Response $response): bool
    {
        return $entry['status_code'] === $response->getStatusCode() && $entry['content'] === $response->getContent();
    }

    private function collectHashes(): array
    {
        foreach ($this->collector->collect() as $policy) {
            if (
                $policy instanceof FetchPolicy && $policy->getId() === self::DIRECTIVE
                && !$policy->isNoneAllowed() && !$policy->isInlineAllowed()
            ) {
                return $this->validateHashes($policy->getHashes());
            }
        }

        return [];
    }

    private function validateHashes(array $hashes): array
    {
        $valid = [];
        foreach ($hashes as $hash => $algorithm) {
            if (!is_string($hash) || !is_string($algorithm) || !isset(self::HASH_SIZES[$algorithm])) {
                continue;
            }

            $decoded = base64_decode($hash, true);
            if (
                $decoded !== false && strlen($decoded) === self::HASH_SIZES[$algorithm]
                && base64_encode($decoded) === $hash
            ) {
                $valid[$hash] = $algorithm;
            }
        }

        return $valid;
    }
}
