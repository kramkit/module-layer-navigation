<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Test\Unit\Management;

use KramKit\LayerNavigation\Model\Management\Archive;
use KramKit\LayerNavigation\Model\Management\Management;
use KramKit\LayerNavigation\Model\Management\References;
use KramKit\LayerNavigation\Model\Management\Schema;
use KramKit\LayerNavigation\Model\Management\Scope;
use KramKit\LayerNavigation\Model\Management\ScopeResolver;
use KramKit\LayerNavigation\Model\Management\Storage;
use Magento\Catalog\Api\CategoryRepositoryInterface;
use Magento\Catalog\Api\Data\ProductAttributeInterface;
use Magento\Catalog\Api\ProductAttributeRepositoryInterface;
use Magento\Cms\Api\GetBlockByIdentifierInterface;
use Magento\Config\Model\Config\Reader\Source\Deployed\SettingChecker;
use Magento\Framework\Api\SearchCriteria;
use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\App\Config\ReinitableConfigInterface;
use Magento\Framework\App\Config\Storage\WriterInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\Event\ManagerInterface;
use Magento\Framework\Exception\InputException;
use Magento\Framework\Lock\LockManagerInterface;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class ManagementTest extends TestCase
{
    public function testListReadsTheExplicitStoreAndPaginatesByKey(): void
    {
        $config = $this->createMock(ReinitableConfigInterface::class);
        $config->expects($this->once())->method('getValue')
            ->with(Schema::PATHS['profiles'], 'stores', 'luma')
            ->willReturn('{"size":{"mode":"any"},"color":{"mode":"single"},"material":{}}');
        $schema = new Schema();
        $storage = $this->storage($schema, $config);
        $management = new Management($this->scopeResolver(), $storage, $schema, $this->references());

        $criteria = (new SearchCriteria())->setCurrentPage(2)->setPageSize(1);
        $result = $management->getList('profiles', 'stores', 'luma', $criteria);
        self::assertSame(3, $result->getTotalCount());
        self::assertSame('material', $result->getItems()[0]->getKey());
        self::assertSame('{}', $result->getItems()[0]->getPayload());
    }

    public function testDryRunValidatesReferencesWithoutWritingOrLocking(): void
    {
        $writer = $this->createMock(WriterInterface::class);
        $writer->expects($this->never())->method('save');
        $locks = $this->createMock(LockManagerInterface::class);
        $locks->expects($this->never())->method('lock');
        $schema = new Schema();
        $storage = $this->storage($schema, null, $writer, locks: $locks);
        $archive = new Archive($this->scopeResolver(), $storage, $schema, $this->references());
        $json = '{"version":1,"scope":{"type":"stores","code":"luma"},'
            . '"records":{"profiles":{"color":{"mode":"any"}},"options":{},"landings":{}}}';

        self::assertSame(
            ['profiles' => 1, 'options' => 0, 'landings' => 0],
            $archive->import($json, 'stores', 'luma', true)
        );
        $this->expectException(InputException::class);
        $archive->import($json, 'default', 'default', true);
    }

    public function testAWriteFailureRollsBackBeforeInvalidating(): void
    {
        $database = $this->createStub(ResourceConnection::class);
        $connection = $this->createMock(AdapterInterface::class);
        $connection->expects($this->once())->method('beginTransaction')->willReturnSelf();
        $connection->expects($this->once())->method('rollBack')->willReturnSelf();
        $connection->expects($this->never())->method('commit');
        $database->method('getConnection')->willReturn($connection);
        $writer = $this->createMock(WriterInterface::class);
        $calls = [];
        $writer->expects($this->exactly(2))->method('save')->willReturnCallback(
            static function ($path, $value, $scope, $id) use (&$calls): void {
                $calls[] = [$path, $value, $scope, $id];
                if (count($calls) === 2) {
                    throw new RuntimeException('Failed write');
                }
            }
        );
        $locks = $this->createMock(LockManagerInterface::class);
        $locks->expects($this->once())->method('lock')->with('kramkit_navigation_config', 5)->willReturn(true);
        $locks->expects($this->once())->method('unlock')->with('kramkit_navigation_config')->willReturn(true);
        $events = $this->createMock(ManagerInterface::class);
        $events->expects($this->never())->method('dispatch');
        $storage = $this->storage(new Schema(), null, $writer, $database, $locks, $events);

        try {
            $storage->write(new Scope('stores', 'luma', 2, 2, [2 => 3]), static fn (): array => [
                'profiles' => (object) [],
                'options' => (object) [],
                'landings' => (object) [],
            ]);
            self::fail('Expected the second write to fail.');
        } catch (RuntimeException $exception) {
            self::assertSame('Failed write', $exception->getMessage());
        }
        self::assertSame([
            [Schema::PATHS['profiles'], '{}', 'stores', 2],
            [Schema::PATHS['options'], '{}', 'stores', 2],
        ], $calls);
    }

    public function testRouteResourceCannotChangeWithCallerInput(): void
    {
        $root = dirname(__DIR__, 3);
        $xml = simplexml_load_file($root . '/etc/webapi.xml');
        $expectedPermissions = ['GET' => 'read', 'POST' => 'write', 'PUT' => 'write', 'DELETE' => 'delete'];
        self::assertCount(15, $xml->route);
        foreach ($xml->route as $route) {
            preg_match('~/(profiles|options|landings)(/|$)~', (string) $route['url'], $matches);
            $resource = $matches[1];
            self::assertSame($resource, (string) $route->data->parameter);
            self::assertSame('resource', (string) $route->data->parameter['name']);
            self::assertSame('true', (string) $route->data->parameter['force']);
            self::assertSame(
                'KramKit_LayerNavigation::' . $resource . '_' . $expectedPermissions[(string) $route['method']],
                (string) $route->resources->resource['ref']
            );
        }
    }

    private function scopeResolver(): ScopeResolver
    {
        $store = $this->createStub(Store::class);
        $store->method('getId')->willReturn(2);
        $store->method('getCode')->willReturn('luma');
        $store->method('getRootCategoryId')->willReturn(3);
        $store->method('getWebsiteId')->willReturn(2);
        $stores = $this->createStub(StoreManagerInterface::class);
        $stores->method('getStore')->willReturn($store);
        $stores->method('getStores')->willReturn([$store]);

        return new ScopeResolver($stores);
    }

    private function references(): References
    {
        $attributes = $this->createStub(ProductAttributeRepositoryInterface::class);
        $attributes->method('get')->willReturn($this->createStub(ProductAttributeInterface::class));

        return new References(
            $attributes,
            $this->createStub(CategoryRepositoryInterface::class),
            $this->createStub(GetBlockByIdentifierInterface::class)
        );
    }

    private function storage(
        Schema $schema,
        ?ReinitableConfigInterface $config = null,
        ?WriterInterface $writer = null,
        ?ResourceConnection $database = null,
        ?LockManagerInterface $locks = null,
        ?ManagerInterface $events = null
    ): Storage {
        return new Storage(
            $schema,
            $config ?? $this->createStub(ReinitableConfigInterface::class),
            $writer ?? $this->createStub(WriterInterface::class),
            $database ?? $this->createStub(ResourceConnection::class),
            $this->createStub(SettingChecker::class),
            $locks ?? $this->createStub(LockManagerInterface::class),
            $this->createStub(TypeListInterface::class),
            $events ?? $this->createStub(ManagerInterface::class)
        );
    }
}
