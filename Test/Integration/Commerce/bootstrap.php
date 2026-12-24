<?php

declare(strict_types=1);

use Magento\Framework\App\Bootstrap;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\App\State;
use Magento\Framework\ObjectManager\ConfigLoaderInterface;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\StoreManagerInterface;

const COMMERCE_CODE = 'kk_commerce';
const COMMERCE_SKU = 'kk-commerce-';

function same(mixed $expected, mixed $actual, string $description): void
{
    if ($actual !== $expected) {
        throw new RuntimeException(
            $description . ' expected ' . var_export($expected, true) . ', got ' . var_export($actual, true)
        );
    }
}

function commerceBootstrap(string $area): array
{
    $name = getenv('TEST_DB');
    $password = getenv('TEST_PW');
    $searchPort = getenv('TEST_SEARCH_PORT') ?: '19214';
    if (!in_array($searchPort, ['19214', '19215'], true)) {
        throw new RuntimeException('Expected a local test OpenSearch port.');
    }
    if (
        PHP_SAPI !== 'cli' || !is_string($name) || !preg_match('/^kkfresh[0-9a-f]{12}$/D', $name)
        || !is_string($password) || !preg_match('/^[0-9a-f]{42}$/D', $password)
    ) {
        throw new RuntimeException('Run from the disposable Magento root with the archive harness environment.');
    }

    $root = getcwd();
    if (!is_file($root . '/app/etc/env.php') || !is_file($root . '/app/bootstrap.php')) {
        throw new RuntimeException('Run from the disposable Magento root.');
    }
    $env = require $root . '/app/etc/env.php';
    $dbConfig = $env['db']['connection']['default'] ?? [];
    $host = $dbConfig['host'] ?? '';
    $port = (string) ($dbConfig['port'] ?? '');
    if (
        !(($host === '127.0.0.1:13384' && in_array($port, ['', '13384'], true))
        || ($host === '127.0.0.1' && $port === '13384'))
        || ($dbConfig['dbname'] ?? '') !== $name || ($dbConfig['username'] ?? '') !== $name
        || ($dbConfig['password'] ?? '') !== $password || ($env['db']['table_prefix'] ?? '') !== ''
        || isset($env['db']['connection']['indexer'])
    ) {
        throw new RuntimeException('Expected the isolated loopback Magento database and its scoped user.');
    }

    require $root . '/app/bootstrap.php';
    $om = Bootstrap::create(BP, $_SERVER)->getObjectManager();
    $db = $om->get(ResourceConnection::class)->getConnection();
    same($name, $db->fetchOne('SELECT DATABASE()'), 'Connected database');
    same(13384, (int) $db->fetchOne('SELECT @@port'), 'Connected database port');
    $om->get(State::class)->setAreaCode($area);
    $om->configure($om->get(ConfigLoaderInterface::class)->load($area));

    $config = $om->get(ScopeConfigInterface::class);
    $stores = $om->get(StoreManagerInterface::class);
    foreach ($stores->getStores() as $store) {
        same('local.magento2', parse_url($store->getBaseUrl(), PHP_URL_HOST), 'Store host');
        $search = 'catalog/search/';
        $storeId = $store->getId();
        $engine = $config->getValue($search . 'engine', ScopeInterface::SCOPE_STORE, $storeId);
        same('opensearch', $engine, 'Search engine');
        same(
            $name,
            $config->getValue($search . 'opensearch_index_prefix', ScopeInterface::SCOPE_STORE, $storeId),
            'Search index prefix'
        );
        same(
            '127.0.0.1',
            $config->getValue($search . 'opensearch_server_hostname', ScopeInterface::SCOPE_STORE, $storeId),
            'Search host'
        );
        same(
            (int) $searchPort,
            (int) $config->getValue($search . 'opensearch_server_port', ScopeInterface::SCOPE_STORE, $storeId),
            'Search port'
        );
    }

    return [$om, $db];
}
