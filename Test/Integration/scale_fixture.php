<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Test\Integration\Scale;

use CurlHandle;
use Generator;
use KramKit\LayerNavigation\Model\Variant\Mapping;
use KramKit\LayerNavigation\Model\Variant\Query;
use Random\Engine\Mt19937;
use Random\Randomizer;
use RuntimeException;
use stdClass;
use Throwable;

const AXES = ['color' => 71, 'fit' => 72, 'finish' => 73];
const BATCH_SIZE = 500;
const HIT_LIMIT = 12;
const SEED = 24521;

function check(bool $passed, string $message): void
{
    if (!$passed) {
        throw new RuntimeException($message);
    }
}

function json(mixed $value): string
{
    return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
}

final class LocalSearch
{
    private CurlHandle $handle;
    private readonly string $origin;

    public function __construct(string $origin)
    {
        check((bool) preg_match('~\Ahttps?://(?:127\.0\.0\.1|\[::1\]):([1-9][0-9]{0,4})\z~', $origin, $parts)
            && (int) $parts[1] <= 65535, 'Use an explicit loopback URL and port.');
        $this->handle = curl_init();
        curl_setopt_array($this->handle, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_PROXY => '',
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_TIMEOUT => 90,
        ]);
        $this->origin = $origin;
    }

    public function request(string $method, string $path, array|string|null $data = null, int $expected = 200): array
    {
        curl_setopt_array($this->handle, [
            CURLOPT_URL => $this->origin . $path,
            CURLOPT_HTTPGET => true,
            CURLOPT_HTTPHEADER => [is_string($data)
                ? 'Content-Type: application/x-ndjson' : 'Content-Type: application/json'],
            CURLOPT_NOBODY => $method === 'HEAD',
            CURLOPT_CUSTOMREQUEST => $method,
        ]);
        if ($data !== null) {
            curl_setopt($this->handle, CURLOPT_POSTFIELDS, is_array($data) ? json($data) : $data);
        }
        $response = curl_exec($this->handle);
        check($response !== false, "$method $path: " . curl_error($this->handle));
        $status = curl_getinfo($this->handle, CURLINFO_RESPONSE_CODE);
        check($status === $expected, "$method $path returned HTTP $status: " . substr($response, 0, 1000));
        return $response === '' ? [] : json_decode($response, true, flags: JSON_THROW_ON_ERROR);
    }
}

/** Each record contains parent-only attributes and its salable child tuples. */
function fixture(int $products): Generator
{
    $templates = [
        [[], [71, 72], [['color' => 1, 'fit' => 10], ['color' => 2, 'fit' => 20]]],
        [[], [71, 72, 73], [
            ['color' => 2, 'fit' => 10, 'finish' => 101], ['color' => 2, 'fit' => 10, 'finish' => 102],
            ['color' => 3, 'fit' => 10, 'finish' => 101], ['color' => 3, 'fit' => 30, 'finish' => 101],
        ]],
        [['color' => [2], 'fit' => [20]], [], []],
        [['color' => [3], 'fit' => [10]], [], []],
        [[], [71, 72], []],
        [['fit' => [20]], [71], [['color' => 2], ['color' => 3]]],
        [['color' => [3]], [72], [['fit' => 10], ['fit' => 20]]],
        [['color' => [1], 'fit' => [10]], [], []],
    ];
    $random = new Randomizer(new Mt19937(SEED));
    for ($id = 1; $id <= $products; $id++) {
        $template = $id <= count($templates) ? $id - 1 : $random->getInt(0, count($templates) - 1);
        [$regular, $axes, $children] = $templates[$template];
        $category = $id <= count($templates) ? 1 : $random->getInt(1, 8);
        yield $id => ['category' => $category, 'regular' => $regular, 'axes' => $axes, 'children' => $children];
    }
}

function document(int $id, array $record): array
{
    $doc = ['product_id' => $id, 'category_id' => $record['category']] + $record['regular'];
    if ($record['axes'] !== []) {
        $doc[Mapping::ATTRIBUTES] = $record['axes'];
        $doc[Mapping::VARIANTS] = $record['children'];
        // These flat fields can contain options from different children or unavailable children.
        foreach (array_intersect(AXES, $record['axes']) as $field => $axis) {
            $doc[$field] = match ($field) {
                'color' => [1, 2, 3],
                'fit' => [10, 20, 30],
                'finish' => [101, 102],
            };
        }
    }
    return $doc;
}

function scenarios(): array
{
    $requests = [];
    $cases = [
        'unfiltered' => [0, []],
        'real_pair' => [0, ['color' => [2], 'fit' => [20]]],
        'phantom_pair' => [0, ['color' => [1], 'fit' => [20]]],
        'category_multiselect' => [1, ['color' => [2, 3], 'fit' => [10]]],
    ];
    foreach ($cases as $name => [$category, $selection]) {
        $requests[$name . '/listing'] = [$category, $selection, null];
        foreach (['color', 'fit'] as $field) {
            $requests[$name . '/' . $field . '_facet'] = [
                $category, array_diff_key($selection, [$field => true]), $field,
            ];
        }
    }
    return $requests;
}

function queryBody(Query $query, int $category, array $selection, ?string $facet): array
{
    $filters = $category ? [['term' => ['category_id' => $category]]] : [];
    foreach ($selection as $field => $values) {
        $filters[] = ['terms' => [$field => $values]];
    }
    $body = [
        'query' => $filters === [] ? ['match_all' => new stdClass()] : ['bool' => ['filter' => $filters]],
        'size' => $facet === null ? HIT_LIMIT : 0,
        'track_total_hits' => true,
        '_source' => false,
    ];
    if ($facet === null) {
        $body['sort'] = [['product_id' => 'asc']];
    } else {
        $body['aggregations']['options'] = ['terms' => ['field' => $facet, 'size' => 32]];
    }
    return $query->apply($body, AXES, $selection, []);
}

/** Brute-force the fixture tuples, independently of the indexed flat fields and Query DSL. */
function expected(array $requests, int $products): array
{
    $results = array_fill_keys(array_keys($requests), ['total' => 0, 'first_ids' => [], 'options' => []]);
    foreach (fixture($products) as $id => $record) {
        foreach ($requests as $name => [$category, $selection, $facet]) {
            if ($category && $record['category'] !== $category) {
                continue;
            }
            $childSelection = [];
            foreach ($selection as $field => $options) {
                if (isset($record['regular'][$field])) {
                    if (!array_intersect($record['regular'][$field], $options)) {
                        continue 2;
                    }
                } else {
                    $childSelection[$field] = $options;
                }
            }
            $options = [];
            $anyMatch = false;
            foreach ($record['children'] as $child) {
                foreach ($childSelection as $field => $allowed) {
                    if (!in_array($child[$field] ?? null, $allowed, true)) {
                        continue 2;
                    }
                }
                $anyMatch = true;
                if ($facet !== null && isset($child[$facet])) {
                    $options[$child[$facet]] = true;
                }
            }
            if ($childSelection !== [] && !$anyMatch) {
                continue;
            }
            $results[$name]['total']++;
            if ($facet === null && count($results[$name]['first_ids']) < HIT_LIMIT) {
                $results[$name]['first_ids'][] = $id;
            }
            foreach ($record['regular'][$facet ?? ''] ?? [] as $option) {
                $options[$option] = true;
            }
            foreach ($options as $option => $_) {
                $results[$name]['options'][$option] = ($results[$name]['options'][$option] ?? 0) + 1;
            }
        }
    }
    foreach ($results as &$result) {
        ksort($result['options']);
    }
    return $results;
}

function verify(array $response, array $expected): void
{
    check(
        ($response['timed_out'] ?? true) === false && ($response['_shards']['failed'] ?? 1) === 0,
        'Search timed out or has failed shards.'
    );
    $total = $response['hits']['total'];
    $options = array_column($response['aggregations']['options']['buckets'] ?? [], 'doc_count', 'key');
    ksort($options);
    $actual = [
        'total' => $total['value'],
        'first_ids' => array_map('intval', array_column($response['hits']['hits'], '_id')),
        'options' => $options,
    ];
    check(
        $total['relation'] === 'eq' && $actual === $expected,
        'Expected ' . json($expected) . ', got ' . json($actual)
    );
}

function cleanup(LocalSearch $search, string $index, string $owner): void
{
    $mapping = $search->request('GET', "/$index/_mapping?ignore_unavailable=true");
    if ($mapping !== []) {
        check(
            array_keys($mapping) === [$index] && ($mapping[$index]['mappings']['_meta']['owner'] ?? '') === $owner,
            "Scratch index ownership could not be verified for $index."
        );
        $removed = $search->request('DELETE', "/$index");
        check(($removed['acknowledged'] ?? false) === true, "OpenSearch did not acknowledge deletion of $index.");
    }
    $search->request('HEAD', "/$index", expected: 404);
}

function positiveInt(string $value, int $min, int $max): int
{
    $number = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => $min, 'max_range' => $max]]);
    check($number !== false, "Expected an integer between $min and $max.");
    return $number;
}

function benchmark(array $args): void
{
    $interface = ($args[1] ?? '') . '/vendor/magento/module-elasticsearch/Model/Adapter/'
        . 'FieldMapper/Product/FieldProviderInterface.php';
    check(
        PHP_SAPI === 'cli' && is_file($interface) && isset($args[2]) && count($args) <= 5,
        'Usage: php scale.php MAGENTO_ROOT LOOPBACK_URL_OR_--offline [products=100000] [iterations=20]'
    );
    require_once $interface;
    require_once __DIR__ . '/../../Model/Variant/Mapping.php';
    require_once __DIR__ . '/../../Model/Variant/Query.php';
    $mapping = new Mapping();
    $query = new Query();
    $requests = scenarios();
    $small = expected($requests, 8);
    check(
        $small['real_pair/listing']['first_ids'] === [1, 3, 6] && $small['phantom_pair/listing']['first_ids'] === []
        && $small['category_multiselect/listing']['first_ids'] === [2, 4, 7]
        && $small['unfiltered/color_facet']['options'] === [1 => 2, 2 => 4, 3 => 4]
        && $small['category_multiselect/fit_facet']['options'] === [10 => 3, 20 => 4, 30 => 1],
        'Independent eight-product witness failed.'
    );
    if ($args[2] === '--offline') {
        check(count($args) === 3, 'Offline mode uses the fixed eight-product witness.');
        echo json([
            'seed' => SEED, 'products' => 8, 'mapping' => $mapping->getFields(), 'fixtures' => $small,
        ]) . PHP_EOL;
        return;
    }
    $products = positiveInt($args[3] ?? '100000', 8, 200000);
    $iterations = positiveInt($args[4] ?? '20', 1, 50);
    check(extension_loaded('curl') && extension_loaded('pcntl'), 'PHP CLI requires curl and pcntl.');
    $search = new LocalSearch($args[2]);
    $version = $search->request('GET', '/')['version'] ?? [];
    check(($version['distribution'] ?? '') === 'opensearch', 'The loopback service must be OpenSearch.');
    $counts = expected($requests, $products);
    $index = 'kramkit-scale-' . bin2hex(random_bytes(12));
    $owner = bin2hex(random_bytes(16));
    $search->request('HEAD', "/$index", expected: 404);
    $signal = 0;
    pcntl_async_signals(true);
    foreach ([SIGINT, SIGTERM, SIGHUP] as $handled) {
        pcntl_signal($handled, static function (int $received) use (&$signal): void {
            $signal = $received;
        });
    }
    $failure = null;
    try {
        fwrite(STDERR, "Scratch index: $index\n");
        $started = hrtime(true);
        $created = $search->request('PUT', "/$index", [
            'settings' => ['number_of_shards' => 1, 'number_of_replicas' => 0, 'refresh_interval' => '-1'],
            'mappings' => ['_meta' => ['owner' => $owner], 'properties' => $mapping->getFields() + array_fill_keys(
                ['product_id', 'category_id', ...array_keys(AXES)],
                ['type' => 'integer']
            )],
        ]);
        check(($created['acknowledged'] ?? false) === true, 'OpenSearch did not acknowledge index creation.');
        $body = '';
        $children = 0;
        foreach (fixture($products) as $id => $record) {
            $children += count($record['children']);
            $body .= json(['create' => ['_id' => (string) $id]]) . "\n" . json(document($id, $record)) . "\n";
            if ($id % BATCH_SIZE === 0 || $id === $products) {
                check($signal === 0, "Interrupted by signal $signal.");
                $bulk = $search->request('POST', "/$index/_bulk", $body);
                check(
                    ($bulk['errors'] ?? true) === false
                    && count($bulk['items'] ?? []) === ($id % BATCH_SIZE ?: BATCH_SIZE),
                    "Bulk creation failed through product $id."
                );
                $body = '';
            }
        }
        $search->request('POST', "/$index/_refresh");
        echo json([
            'index' => $index, 'opensearch' => $version['number'] ?? null, 'seed' => SEED, 'products' => $products,
            'nested_children' => $children, 'index_seconds' => round((hrtime(true) - $started) / 1e9, 3),
            'iterations_per_request' => $iterations, 'warmups_per_request' => 2,
        ]) . PHP_EOL;
        foreach ($requests as $name => $request) {
            $samples = [];
            for ($iteration = -2; $iteration < $iterations; $iteration++) {
                check($signal === 0, "Interrupted by signal $signal.");
                $started = hrtime(true);
                $response = $search->request(
                    'POST',
                    "/$index/_search?request_cache=false&allow_partial_search_results=false",
                    queryBody($query, ...$request)
                );
                $response = $query->merge($response);
                $elapsed = (hrtime(true) - $started) / 1e6;
                verify($response, $counts[$name]);
                if ($iteration >= 0) {
                    $samples[] = $elapsed;
                }
            }
            sort($samples);
            $median = ($samples[intdiv($iterations - 1, 2)] + $samples[intdiv($iterations, 2)]) / 2;
            echo json(['request' => $name, 'median_ms' => round($median, 3),
                'p95_ms' => round($samples[(int) ceil(0.95 * $iterations) - 1], 3)] + $counts[$name]) . PHP_EOL;
        }
        check($signal === 0, "Interrupted by signal $signal.");
    } catch (Throwable $error) {
        $failure = $error;
    } finally {
        for ($attempt = 1; $attempt <= 3; $attempt++) {
            try {
                cleanup($search, $index, $owner);
                echo json(['verified_deleted' => $index]) . PHP_EOL;
                break;
            } catch (Throwable $error) {
                if ($attempt === 3) {
                    $reason = $failure === null ? '' : $failure->getMessage() . PHP_EOL;
                    throw new RuntimeException($reason . "Cleanup failed for $index: " . $error->getMessage());
                }
                usleep(200_000);
            }
        }
    }
    if ($failure !== null) {
        throw $failure;
    }
}
