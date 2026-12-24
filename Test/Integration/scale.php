<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Test\Integration\Scale;

use Throwable;

// Usage: php scale.php MAGENTO_ROOT http://127.0.0.1:PORT [products=100000] [iterations=20]
// Replay a small fixture and verify the oracle without contacting OpenSearch: php scale.php MAGENTO_ROOT --offline
// Measured wall time includes apply(), JSON, local HTTP, and merge(), after two warmups per request.
// This single-shard synthetic benchmark covers search and facets with the request cache disabled.

require_once __DIR__ . '/scale_fixture.php';

if (isset($argv[0]) && realpath($argv[0]) === __FILE__) {
    try {
        benchmark($argv);
    } catch (Throwable $error) {
        fwrite(STDERR, $error->getMessage() . PHP_EOL);
        exit(1);
    }
}
