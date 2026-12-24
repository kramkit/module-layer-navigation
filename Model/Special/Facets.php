<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\Special;

use KramKit\LayerNavigation\Model\Config;
use KramKit\LayerNavigation\Model\RequestResetInterface;
use Magento\Customer\Model\Context;
use Magento\Framework\App\Http\Context as HttpContext;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;

final class Facets implements RequestResetInterface
{
    public const FIELD_PREFIX = 'kramkit_special.';
    public const UNSELECTED = 'none';
    private array $counts = [];

    public function __construct(
        private readonly Config $config,
        private readonly RequestInterface $request,
        private readonly HttpContext $context,
        private readonly TimezoneInterface $time
    ) {
    }

    public function enabled(): array
    {
        if (
            !$this->request instanceof Http
            || !$this->config->isEnabled()
            || !in_array(
                $this->request->getFullActionName(),
                ['catalog_category_view', 'catalogsearch_result_index'],
                true
            )
        ) {
            return [];
        }
        return array_filter(Definitions::KEYS, fn (string $key): bool => $this->config->specialEnabled($key));
    }

    public function selection(string $code): ?string
    {
        $value = $this->request->getParam($code);
        return is_string($value) && isset(Definitions::choices($code)[$value]) ? $value : null;
    }

    /** @param array<string, ?string> $selections Enabled facets present in this listing's criteria */
    public function apply(array $body, bool $collect, array $selections): array
    {
        if ($selections === []) {
            return $body;
        }
        $today = (int) $this->time->scopeDate()->format('Ymd');
        $group = (int) $this->context->getValue(Context::CONTEXT_GROUP);
        $quantity = $this->config->requiresPositiveQuantity();
        $filters = [];
        foreach ($selections as $code => $selected) {
            if ($selected !== null) {
                $filters[] = Definitions::condition($code, $selected, $today, $group, $quantity);
            } elseif ($collect) {
                foreach (array_keys(Definitions::choices($code)) as $value) {
                    $body['aggregations']['kramkit_' . $code . '_' . $value] = [
                        'filter' => Definitions::condition($code, (string) $value, $today, $group, $quantity),
                    ];
                }
            }
        }
        if ($filters) {
            $body['query'] = ['bool' => ['must' => [$body['query']], 'filter' => $filters]];
        }
        return $body;
    }

    public function capture(array $response): void
    {
        $counts = [];
        foreach ($response['aggregations'] ?? [] as $name => $bucket) {
            if (str_starts_with($name, 'kramkit_kk_')) {
                $counts[$name] = (int) ($bucket['doc_count'] ?? 0);
            }
        }
        if ($counts !== []) {
            $this->counts = $counts;
        }
    }

    public function items(string $code): array
    {
        $rows = [];
        foreach (Definitions::choices($code) as $value => $label) {
            $count = $this->counts['kramkit_' . $code . '_' . $value] ?? 0;
            if ($count > 0) {
                $rows[] = ['label' => (string) $label, 'value' => $value, 'count' => $count];
            }
        }
        return $rows;
    }

    // phpcs:ignore PSR2.Methods.MethodDeclaration.Underscore -- Magento lifecycle contract.
    public function _resetState(): void
    {
        $this->counts = [];
    }
}
