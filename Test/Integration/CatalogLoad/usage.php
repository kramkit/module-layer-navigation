<?php

// phpcs:disable PSR1.Files.SideEffects.FoundWithSymbols -- The standalone check includes its fixture assertions.

declare(strict_types=1);

namespace KramKit\LayerNavigation\Test\Integration\CatalogLoad;

use KramKit\LayerNavigation\Model\Analytics\Attributes;
use KramKit\LayerNavigation\Model\Analytics\Collector;
use KramKit\LayerNavigation\Model\Analytics\Report;
use KramKit\LayerNavigation\Model\Analytics\Settings;
use KramKit\LayerNavigation\Model\Analytics\Usage;
use KramKit\LayerNavigation\Model\Config as NavigationConfig;
use Magento\Catalog\Api\CategoryRepositoryInterface;
use Magento\Eav\Model\Config as EavConfig;
use Magento\Framework\App\Bootstrap;
use Magento\Framework\App\Config\MutableScopeConfigInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\App\State;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\StoreManagerInterface;
use RuntimeException;
use Throwable;
use Zend_Db_Expr;

// php usage.php --offline
// php usage.php MAGENTO_ROOT --disposable-socket /absolute/path/to/mysql.sock

const EMPTY_TABLE = 'kramkit_navigation_usage_empty';
const RECEIPT_TABLE = 'kramkit_navigation_usage_receipt';
const ENABLED = 'kramkit_navigation/analytics/enabled';
const CATEGORY = 3;

function verify(bool $condition, string $description): void
{
    if (!$condition) {
        throw new RuntimeException($description);
    }
}

function isolatedConfig(array $env, string $socket): bool
{
    $connections = $env['db']['connection'] ?? [];
    if (!isset($connections['default']) || ($env['db']['table_prefix'] ?? '') !== '') {
        return false;
    }
    foreach ($connections as $connection) {
        if (
            ($connection['host'] ?? '') !== $socket || ($connection['dbname'] ?? '') !== 'nav100'
            || isset($connection['port']) || ($connection['unix_socket'] ?? $socket) !== $socket
        ) {
            return false;
        }
    }
    return true;
}

function verifyGuardOffline(): void
{
    $socket = '/private/tmp/nav100/mysql.sock';
    $database = ['host' => $socket, 'dbname' => 'nav100'];
    verify(
        isolatedConfig(['db' => ['connection' => ['default' => $database]]], $socket),
        'Rejects the fixture configuration.'
    );
    $unsafeOverrides = [
        ['host' => '127.0.0.1'], ['dbname' => 'magento'], ['port' => 3306], ['unix_socket' => '/tmp/other.sock'],
    ];
    foreach ($unsafeOverrides as $unsafe) {
        verify(
            !isolatedConfig(['db' => ['connection' => ['default' => $unsafe + $database]]], $socket),
            'Accepts an unexpected database configuration.'
        );
    }
    $connections = ['default' => $database, 'indexer' => ['host' => 'localhost']];
    verify(!isolatedConfig(['db' => ['connection' => $connections]], $socket), 'Accepts another database connection.');
}

function totalsSnapshot(ResourceConnection $resources): array
{
    $db = $resources->getConnection();
    $snapshot = [];
    $tables = [Usage::TOTALS, 'kramkit_navigation_usage_category', 'kramkit_navigation_usage_selection', EMPTY_TABLE];
    foreach ($tables as $table) {
        $snapshot[$table] = $db->fetchRow($db->select()->from($resources->getTableName($table), [
            'rows' => new Zend_Db_Expr('COUNT(*)'), 'uses' => new Zend_Db_Expr('COALESCE(SUM(uses), 0)'),
        ]));
    }
    $snapshot[RECEIPT_TABLE] = $db->fetchOne($db->select()->from(
        $resources->getTableName(RECEIPT_TABLE),
        new Zend_Db_Expr('COUNT(*)')
    ));
    return $snapshot;
}

function reportCounts(Report $report, int $store, string $from, string $to, int $category): array
{
    $counts = [];
    foreach ($report->read($store, $from, $to, $category)['empty_results'] as $row) {
        $counts[$row['code']] = [$row['store_uses'], $row['website_uses']];
    }
    ksort($counts);
    return $counts;
}

function expectIncrease(array $before, array $after, array $changes, string $description): void
{
    foreach ($changes as $code => $increase) {
        [$store, $website] = $before[$code] ?? [0, 0];
        $before[$code] = [$store + $increase, $website + $increase];
    }
    ksort($before);
    verify($before === $after, $description);
}

function verifyFixtureAndUsage(string $root, string $socket): void
{
    verify(
        is_file($root . '/app/etc/env.php') && is_file($root . '/app/bootstrap.php'),
        'Pass the disposable Magento root.'
    );
    verify(
        isolatedConfig(require $root . '/app/etc/env.php', $socket),
        'Expected only the disposable nav100 database socket.'
    );

    require $root . '/app/bootstrap.php';
    $om = Bootstrap::create($root, $_SERVER)->getObjectManager();
    $resources = $om->get(ResourceConnection::class);
    $db = $resources->getConnection();
    $server = $db->fetchRow('SELECT DATABASE() AS name, @@socket AS socket, @@port AS port');
    verify(
        $server['name'] === 'nav100' && $server['socket'] === $socket && (int) $server['port'] === 0,
        'Wrong database server.'
    );
    verify(
        (int) $db->fetchOne('SELECT COUNT(*) FROM catalog_category_product WHERE category_id = 3') === 100000,
        'Wrong catalog fixture.'
    );
    $pairs = 'SELECT COUNT(*) FROM catalog_category_product AS cp'
        . ' JOIN catalog_product_entity_int AS tone ON tone.entity_id = cp.product_id'
        . ' AND tone.attribute_id = 137 AND tone.store_id = 0 AND tone.value = ?'
        . ' JOIN catalog_product_entity_int AS fit ON fit.entity_id = cp.product_id'
        . ' AND fit.attribute_id = 138 AND fit.store_id = 0 AND fit.value = 15 WHERE cp.category_id = 3';
    verify(
        (int) $db->fetchOne($pairs, [6]) === 0 && (int) $db->fetchOne($pairs, [4]) > 0,
        'Wrong empty or nonempty option pair.'
    );

    $om->get(State::class)->setAreaCode('adminhtml');
    $stores = $om->get(StoreManagerInterface::class);
    $storeIds = array_keys($stores->getStores());
    sort($storeIds);
    verify($storeIds === [1, 2], 'Expected two fixture store views.');
    verify(
        (int) $stores->getStore(1)->getWebsiteId() === 1 && (int) $stores->getStore(2)->getWebsiteId() === 2,
        'Fixture store views belong to the wrong websites.'
    );
    $usage = new Usage($resources);
    /** @var MutableScopeConfigInterface $config */
    $config = $om->create(MutableScopeConfigInterface::class);
    $settings = new Settings($config);
    $collector = new Collector(
        $stores,
        $om->get(CategoryRepositoryInterface::class),
        $om->get(Attributes::class),
        $usage,
        $settings
    );
    $report = new Report(
        $usage,
        $settings,
        $om->get(EavConfig::class),
        $stores,
        new NavigationConfig($config),
        $config
    );
    foreach ([1, 2] as $store) {
        $config->setValue('kramkit_navigation/general/enabled', '1', ScopeInterface::SCOPE_STORE, $store);
        $config->setValue('kramkit_navigation/analytics/sessions', '0', ScopeInterface::SCOPE_STORE, $store);
        $config->setValue('kramkit_navigation/analytics/retention_days', '7', ScopeInterface::SCOPE_STORE, $store);
        $config->setValue(ENABLED, '0', ScopeInterface::SCOPE_STORE, $store);
    }

    $today = Usage::today();
    $day = $today->format('Y-m-d');
    $boundary = $today->modify('-6 days')->format('Y-m-d');
    $expired = $today->modify('-7 days')->format('Y-m-d');
    $coral = ['attribute' => 'kk_tone', 'option' => 6];
    $amber = ['attribute' => 'kk_tone', 'option' => 4];
    $wide = ['attribute' => 'kk_fit', 'option' => 15];
    $selection = [$coral, $wide];
    $receipt = bin2hex(random_bytes(16));
    $baseline = totalsSnapshot($resources);
    $originalStore = (int) $stores->getStore()->getId();
    verify($db->getTransactionLevel() === 0, 'Expected a fresh database transaction.');
    $db->beginTransaction();
    try {
        $stores->setCurrentStore(1);
        verify(
            !$collector->collect($receipt, [$wide], $selection, CATEGORY, emptyResult: true),
            'Disabled store accepted a use.'
        );
        verify($baseline === totalsSnapshot($resources), 'Disabled collection changed analytics tables.');
        $config->setValue(ENABLED, '1', ScopeInterface::SCOPE_STORE, 1);
        $initial = reportCounts($report, 1, $day, $day, CATEGORY);
        $allListings = reportCounts($report, 1, $day, $day, 0);
        $websiteTwo = reportCounts($report, 2, $day, $day, CATEGORY);

        verify(
            !$collector->collect($receipt, [$amber], $selection, CATEGORY, emptyResult: true),
            'Accepted an added option missing from the full selection.'
        );
        $wrongAttribute = [['attribute' => 'kk_fit', 'option' => 6]];
        verify(
            !$collector->collect($receipt, $wrongAttribute, null, CATEGORY, emptyResult: true),
            'Accepted an option belonging to another attribute.'
        );
        verify($baseline === totalsSnapshot($resources), 'Invalid selections changed analytics tables.');
        verify(
            $collector->collect(bin2hex(random_bytes(16)), [$wide], [$amber, $wide], CATEGORY),
            'Rejected a valid nonempty use.'
        );
        verify(
            $initial === reportCounts($report, 1, $day, $day, CATEGORY),
            'Nonempty use changed empty-result totals.'
        );
        verify(
            $collector->collect($receipt, [$wide], $selection, CATEGORY, emptyResult: true),
            'Rejected the empty result.'
        );
        $counts = reportCounts($report, 1, $day, $day, CATEGORY);
        expectIncrease(
            $initial,
            $counts,
            ['kk_fit' => 1, 'kk_tone' => 1],
            'The empty result did not increment both attributes.'
        );
        verify(
            $collector->collect(bin2hex(random_bytes(16)), [$wide], $selection, 0, emptyResult: true),
            'Rejected a result outside of categories.'
        );
        expectIncrease(
            $allListings,
            reportCounts($report, 1, $day, $day, 0),
            ['kk_fit' => 2, 'kk_tone' => 2],
            'All listings omitted a use.'
        );
        verify(
            $counts === reportCounts($report, 1, $day, $day, CATEGORY),
            'The category report included another listing.'
        );

        $stores->setCurrentStore(2);
        verify(
            !$collector->collect($receipt, [$wide], $selection, CATEGORY, emptyResult: true),
            'Enabling site one enabled site two.'
        );
        verify($websiteTwo === reportCounts($report, 2, $day, $day, CATEGORY), 'Site one leaked into site two.');
        $config->setValue(ENABLED, '1', ScopeInterface::SCOPE_STORE, 2);
        verify(
            $collector->collect($receipt, [$wide], $selection, CATEGORY, emptyResult: true),
            'Another website could not use the same receipt.'
        );
        expectIncrease(
            $websiteTwo,
            reportCounts($report, 2, $day, $day, CATEGORY),
            ['kk_fit' => 1, 'kk_tone' => 1],
            'Site two did not record its own totals.'
        );
        verify($counts === reportCounts($report, 1, $day, $day, CATEGORY), 'Site two leaked into site one.');

        $beforeBoundary = reportCounts($report, 1, $boundary, $boundary, CATEGORY);
        $beforeExpired = (int) ($usage->emptyResults(1, 1, $expired, $expired, CATEGORY)[137] ?? 0);
        foreach ([$expired, $boundary] as $testDay) {
            $db->insertOnDuplicate($resources->getTableName(EMPTY_TABLE), [
                'website_id' => 1, 'store_id' => 1, 'day' => $testDay, 'category_id' => CATEGORY,
                'attribute_id' => 137, 'uses' => 1,
            ], ['uses' => new Zend_Db_Expr('uses + 1')]);
        }
        verify(
            (int) $usage->emptyResults(1, 1, $expired, $expired, CATEGORY)[137] === $beforeExpired + 1,
            'Failed to seed the expired day.'
        );
        verify(reportCounts($report, 1, $expired, $expired, CATEGORY) === [], 'Reported a date outside of retention.');
        $usage->purgeTotals(1, $settings->retention(1));
        verify($usage->emptyResults(1, 1, $expired, $expired, CATEGORY) === [], 'Expired counts survived cleanup.');
        expectIncrease(
            $beforeBoundary,
            reportCounts($report, 1, $boundary, $boundary, CATEGORY),
            ['kk_tone' => 1],
            'Cleanup removed the earliest retained day.'
        );

        // A duplicate rolls back the inner write and marks the outer transaction for rollback in Magento.
        $stores->setCurrentStore(1);
        $beforeDuplicate = totalsSnapshot($resources);
        verify(
            $collector->collect($receipt, [$wide], $selection, CATEGORY, emptyResult: true),
            'The duplicate was not handled as an idempotent submission.'
        );
        verify($beforeDuplicate === totalsSnapshot($resources), 'A repeated receipt changed analytics totals.');
    } finally {
        $db->rollBack();
        $stores->setCurrentStore($originalStore);
        verify(
            $db->getTransactionLevel() === 0 && totalsSnapshot($resources) === $baseline,
            'Analytics data did not return to its initial state.'
        );
    }
}

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

try {
    verifyGuardOffline();
    if ($argc === 2 && $argv[1] === '--offline') {
        fwrite(STDOUT, "Disposable analytics fixture guards passed offline.\n");
        exit;
    }
    verify(
        $argc === 4 && $argv[2] === '--disposable-socket',
        'Usage: php usage.php MAGENTO_ROOT --disposable-socket /absolute/path/to/mysql.sock'
    );
    $root = realpath($argv[1]);
    $socket = $argv[3];
    verify(
        $root !== false && str_starts_with($socket, '/') && file_exists($socket) && filetype($socket) === 'socket',
        'Pass an absolute disposable MySQL socket.'
    );
    verifyFixtureAndUsage($root, $socket);
    fwrite(STDOUT, "Empty results, receipt deduplication and retention passed. All writes rolled back.\n");
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage() . PHP_EOL);
    exit(1);
}
