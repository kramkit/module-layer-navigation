<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Test\Unit;

use KramKit\LayerNavigation\Model\Analytics\AdaptiveOrder;
use KramKit\LayerNavigation\Model\Analytics\AdaptiveUsage;
use KramKit\LayerNavigation\Model\Analytics\Settings;
use KramKit\LayerNavigation\Model\Analytics\Usage;
use KramKit\LayerNavigation\Model\Cache\ListingPurge;
use Magento\Catalog\Model\ResourceModel\Eav\Attribute;
use Magento\Eav\Model\Config;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;
use Magento\Framework\Event\ManagerInterface;
use Magento\Framework\FlagManager;
use Magento\Framework\Lock\LockManagerInterface;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;

final class AdaptiveOrderTest extends TestCase
{
    public function testQualifiedPrioritiesUseVerifiedSelectionsWithinTheirCategory(): void
    {
        $selection = [
            ['category_id' => 0, 'selection' => '12:1,12:2,23:3', 'verified_uses' => '20'],
            ['category_id' => 0, 'selection' => '24:4', 'verified_uses' => '17'],
            ['category_id' => 0, 'selection' => '25:5,27:7', 'verified_uses' => '24'],
            ['category_id' => 6, 'selection' => '12:1,12:2,23:3', 'verified_uses' => '19'],
            ['category_id' => 6, 'selection' => '23:3', 'verified_uses' => '3'],
            ['category_id' => 9, 'selection' => '12:1,23:3', 'verified_uses' => '20'],
            ['category_id' => 9, 'selection' => '12:1', 'verified_uses' => '40'],
        ];
        $connection = $this->createMock(AdapterInterface::class);
        $predicates = $limits = $sources = [];
        $query = $this->query($predicates, $limits, $sources);
        $connection->method('select')->willReturn($query);
        $connection->expects($this->once())->method('fetchAll')->willReturn($selection);
        $usage = new AdaptiveUsage($this->resource($connection), $this->eav());
        self::assertSame([
            0 => ['color' => 1, 'length' => 2, 'size' => 1],
            9 => ['color' => 1, 'size' => 2],
        ], $usage->priorities(2, '2026-11-11', '2026-11-25', 20));
        self::assertSame([
            ['store_id = ?', 2], ['day >= ?', '2026-11-11'], ['day < ?', '2026-11-25'],
            ['verified_uses > ?', 0],
        ], $predicates);
        self::assertSame([[
            Usage::SETS,
            ['category_id', 'selection', 'verified_uses' => 'SUM(verified_uses)'],
        ]], $sources);
        self::assertSame([10001], $limits);
    }

    public function testOverflowingVerifiedAggregateFallsBackWithoutRankingAPartialStore(): void
    {
        $selection = ['category_id' => 0, 'selection' => '12:1,23:3', 'verified_uses' => '40'];
        $connection = $this->createMock(AdapterInterface::class);
        $predicates = [];
        $connection->method('select')->willReturn($this->query($predicates));
        $connection->expects($this->once())->method('fetchAll')->willReturn(array_fill(0, 10001, $selection));
        $eav = $this->createMock(Config::class);
        $eav->expects($this->never())->method('getAttribute');
        $usage = new AdaptiveUsage($this->resource($connection), $eav);
        self::assertSame([], $usage->priorities(2, '2026-11-11', '2026-11-25', 20));
    }

    public function testStorefrontReadsOnlyTheRequestedSnapshotAndCachesMissesAndFailures(): void
    {
        $connection = $this->createMock(AdapterInterface::class);
        $predicates = [];
        $connection->method('select')->willReturn($this->query($predicates));
        $connection->expects($this->never())->method('fetchAll');
        $window = [
            'as_of' => Usage::today()->format('Y-m-d'), 'window_days' => '14', 'minimum_uses' => '20',
        ];
        $connection->expects($this->exactly(8))->method('fetchRow')->willReturnOnConsecutiveCalls(
            ['scores' => '{"color":2,"size":1}'] + $window,
            false,
            ['scores' => '{"color":1,"size":2}'] + $window,
            $this->throwException(new RuntimeException('Snapshot unavailable')),
            ['scores' => '{"color":4,"size":2}', 'as_of' => Usage::today()->modify('-2 days')->format('Y-m-d')]
                + $window,
            ['scores' => '{"color":3,"size":2}', 'minimum_uses' => '10'] + $window,
            ['scores' => '{"color":"2","size":1}'] + $window,
            ['scores' => '{"color":1,"size":1}'] + $window
        );
        $enabled = true;
        $store = 2;
        $order = $this->order($connection, $enabled, $store);
        self::assertSame(['color' => 2, 'size' => 1], $order->scores(null));
        self::assertSame(['color' => 2, 'size' => 1], $order->scores(0));
        self::assertSame([], $order->scores(10));
        self::assertSame([], $order->scores(10));
        $store = 3;
        self::assertSame(['color' => 1, 'size' => 2], $order->scores(null));
        self::assertSame([], $order->scores(10));
        self::assertSame([], $order->scores(10));
        self::assertSame([], $order->scores(11));
        self::assertSame([], $order->scores(12));
        self::assertSame([], $order->scores(13));
        $order->_resetState();
        self::assertSame(['color' => 1, 'size' => 1], $order->scores(null));
        $enabled = false;
        self::assertSame([], $order->scores(null));
        self::assertSame([
            ['store_id = ?', 2], ['category_id = ?', 0],
            ['store_id = ?', 2], ['category_id = ?', 10],
            ['store_id = ?', 3], ['category_id = ?', 0],
            ['store_id = ?', 3], ['category_id = ?', 10],
            ['store_id = ?', 3], ['category_id = ?', 11],
            ['store_id = ?', 3], ['category_id = ?', 12],
            ['store_id = ?', 3], ['category_id = ?', 13],
            ['store_id = ?', 3], ['category_id = ?', 0],
        ], $predicates);
    }

    public function testRefreshRetriesInvalidationAndRemovesSnapshotsThatBecomeEmptyOrDisabled(): void
    {
        $connection = $this->createMock(AdapterInterface::class);
        $predicates = [];
        $connection->method('select')->willReturn($this->query($predicates));
        $selection = [
            ['category_id' => 0, 'selection' => '12:1,23:3', 'verified_uses' => '40'],
            ['category_id' => 0, 'selection' => '23:3', 'verified_uses' => '20'],
        ];
        $moreSelections = [
            ['category_id' => 0, 'selection' => '12:1,23:3', 'verified_uses' => '42'],
            ['category_id' => 0, 'selection' => '23:3', 'verified_uses' => '22'],
        ];
        $connection->expects($this->exactly(4))->method('fetchAll')->willReturnOnConsecutiveCalls(
            $selection,
            $moreSelections,
            [],
            $selection
        );
        $saved = [];
        $connection->method('fetchAssoc')->willReturnCallback(static function () use (&$saved): array {
            return $saved;
        });
        $table = 'kramkit_navigation_adaptive_order';
        $connection->expects($this->exactly(4))->method('beginTransaction')->willReturnSelf();
        $connection->expects($this->exactly(4))->method('commit')->willReturnSelf();
        $connection->expects($this->never())->method('rollBack');
        $connection->expects($this->exactly(4))->method('delete')->with($table, ['store_id = ?' => 2])
            ->willReturnCallback(static function () use (&$saved): int {
                $saved = [];
                return 1;
            });
        $row = [
            'store_id' => 2, 'category_id' => 0, 'scores' => '{"color":2,"size":1}',
            'as_of' => Usage::today()->format('Y-m-d'), 'window_days' => 14, 'minimum_uses' => 20,
        ];
        $connection->expects($this->exactly(2))->method('insertMultiple')->with($table, [$row])
            ->willReturnCallback(static function (string $table, array $rows) use (&$saved): int {
                $saved = array_column($rows, null, 'category_id');
                return 1;
            });

        $enabled = true;
        $store = 2;
        $events = $this->createMock(ManagerInterface::class);
        $purges = 0;
        $events->expects($this->exactly(5))->method('dispatch')->with('clean_cache_by_tags', $this->callback(
            static fn (array $data): bool => $data['object']->getIdentities() === ['kk_navigation_list_s_2']
        ))->willReturnCallback(static function () use (&$purges): void {
            if (++$purges === 1) {
                throw new RuntimeException('Purge failed');
            }
        });
        $flags = $this->createMock(FlagManager::class);
        $pending = false;
        $key = 'kk_navigation_adaptive_2';
        $flags->expects($this->exactly(4))->method('saveFlag')->with($key, true)
            ->willReturnCallback(static function () use (&$pending): bool {
                return $pending = true;
            });
        $flags->expects($this->once())->method('getFlagData')->with($key)
            ->willReturnCallback(static function () use (&$pending): bool {
                return $pending;
            });
        $flags->expects($this->exactly(4))->method('deleteFlag')->with($key)
            ->willReturnCallback(static function () use (&$pending): bool {
                $pending = false;
                return true;
            });
        $order = $this->order($connection, $enabled, $store, $events, $flags);
        try {
            $order->refresh(2);
            self::fail('The failed purge should be reported to the caller.');
        } catch (RuntimeException $exception) {
            self::assertSame('Purge failed', $exception->getMessage());
        }
        self::assertSame([0 => $row], $saved);
        self::assertTrue($pending);
        $order->refresh(2);
        self::assertFalse($pending);
        $order->refresh(2);
        self::assertSame([], $saved);
        $order->refresh(2);
        self::assertSame([0 => $row], $saved);
        $enabled = false;
        $order->refresh(2);
        self::assertSame([], $saved);
        $today = Usage::today();
        self::assertSame([
            ['store_id = ?', 2],
            ['day >= ?', $today->modify('-14 days')->format('Y-m-d')],
            ['day < ?', $today->format('Y-m-d')],
        ], array_slice($predicates, 0, 3));
    }

    private function order(
        AdapterInterface $connection,
        bool &$enabled,
        int &$store,
        ?ManagerInterface $events = null,
        ?FlagManager $flags = null
    ): AdaptiveOrder {
        $config = $this->createStub(ScopeConfigInterface::class);
        $config->method('isSetFlag')->willReturnCallback(
            static function (string $path) use (&$enabled): bool {
                return $path !== 'kramkit_navigation/analytics/adaptive_order' || $enabled;
            }
        );
        $current = $this->createStub(Store::class);
        $current->method('getId')->willReturnCallback(static function () use (&$store): int {
            return $store;
        });
        $stores = $this->createStub(StoreManagerInterface::class);
        $stores->method('getStore')->willReturn($current);
        $locks = $this->createStub(LockManagerInterface::class);
        $locks->method('lock')->willReturn(true);
        $resource = $this->resource($connection);
        return new AdaptiveOrder(
            new Settings($config),
            new AdaptiveUsage($resource, $this->eav()),
            $resource,
            $stores,
            $locks,
            $flags ?? $this->createStub(FlagManager::class),
            new ListingPurge($events ?? $this->createStub(ManagerInterface::class)),
            new Json(),
            new NullLogger()
        );
    }

    private function query(array &$predicates, array &$limits = [], array &$sources = []): Select
    {
        $query = $this->createStub(Select::class);
        $query->method('from')->willReturnCallback(
            static function (string $table, array|string $columns = '*') use ($query, &$sources): Select {
                $sources[] = [$table, is_array($columns) ? array_map('strval', $columns) : $columns];
                return $query;
            }
        );
        $query->method('group')->willReturnSelf();
        $query->method('limit')->willReturnCallback(static function (int $limit) use ($query, &$limits): Select {
            $limits[] = $limit;
            return $query;
        });
        $query->method('where')->willReturnCallback(
            static function (string $clause, mixed $value) use ($query, &$predicates): Select {
                $predicates[] = [$clause, $value];
                return $query;
            }
        );
        return $query;
    }

    private function resource(AdapterInterface $connection): ResourceConnection
    {
        $resource = $this->createStub(ResourceConnection::class);
        $resource->method('getConnection')->willReturn($connection);
        $resource->method('getTableName')->willReturnArgument(0);
        return $resource;
    }

    private function eav(): Config
    {
        $attributes = [];
        foreach ([12 => 'size', 23 => 'color', 24 => 'width', 25 => 'length', 27 => 'weight'] as $id => $code) {
            $attribute = $this->createStub(Attribute::class);
            $attribute->method('getId')->willReturn($id);
            $attribute->method('getAttributeCode')->willReturn($code);
            $attribute->method('getFrontendInput')->willReturn($id === 27 ? 'text' : 'select');
            $attribute->method('getIsFilterable')->willReturn(1);
            $attributes[] = ['catalog_product', $id, $attribute];
        }
        $eav = $this->createStub(Config::class);
        $eav->method('getAttribute')->willReturnMap($attributes);
        return $eav;
    }
}
