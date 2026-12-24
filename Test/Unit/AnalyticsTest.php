<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Test\Unit;

use KramKit\LayerNavigation\Model\Analytics\Attributes;
use KramKit\LayerNavigation\Model\Analytics\Collector;
use KramKit\LayerNavigation\Model\Analytics\OptionOrder;
use KramKit\LayerNavigation\Model\Analytics\Proposal;
use KramKit\LayerNavigation\Model\Analytics\Report;
use KramKit\LayerNavigation\Model\Analytics\Settings;
use KramKit\LayerNavigation\Model\Analytics\Usage;
use KramKit\LayerNavigation\Model\Config as NavigationConfig;
use Magento\Catalog\Api\CategoryRepositoryInterface;
use Magento\Catalog\Api\ProductAttributeRepositoryInterface;
use Magento\Catalog\Model\ResourceModel\Eav\Attribute;
use Magento\Eav\Api\Data\AttributeOptionInterface;
use Magento\Eav\Model\Config;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Adapter\DuplicateException;
use Magento\Framework\DB\Select;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\TestCase;

final class AnalyticsTest extends TestCase
{
    public function testOnlySelectedOptionSlotsMove(): void
    {
        $rows = array_map(static fn (int $value): array => ['value' => (string) $value], [1, 2, 3, 4, 5]);
        $result = OptionOrder::apply($rows, [5, 2, 4]);
        self::assertSame(['1', '5', '3', '2', '4'], array_column($result, 'value'));
        self::assertSame([5, 8, 9, 2, 4], OptionOrder::merge([2, 8, 9, 4], [5, 2, 4]));
    }

    public function testRankedFiltersGetDistinctPositionsWithMinimalSlotChanges(): void
    {
        self::assertSame([4, 8, 20], Proposal::orderedSlots([4, 8, 20]));
        self::assertSame([0, 1, 2, 20], Proposal::orderedSlots([0, 0, 1, 20]));
        self::assertSame([0, 1], Proposal::orderedSlots([PHP_INT_MAX, PHP_INT_MAX]));
    }

    public function testReportRanksBlocksAcrossAllOptionsAndLabelsSetsWithinTheCategory(): void
    {
        $query = $this->createStub(Select::class);
        foreach (['from', 'where', 'group', 'order', 'limit'] as $method) {
            $query->method($method)->willReturnSelf();
        }
        $emptyQuery = $this->createStub(Select::class);
        foreach (['from', 'group'] as $method) {
            $emptyQuery->method($method)->willReturnSelf();
        }
        $filters = [];
        $emptyQuery->method('where')->willReturnCallback(
            static function (string $clause, mixed $value) use ($emptyQuery, &$filters): Select {
                $filters[] = [$clause, $value];
                return $emptyQuery;
            }
        );
        $connection = $this->createMock(AdapterInterface::class);
        $connection->method('select')->willReturnOnConsecutiveCalls($query, $query, $emptyQuery, $emptyQuery);
        $connection->method('fetchAll')->willReturnOnConsecutiveCalls([
            ['attribute_id' => 12, 'option_id' => 7, 'uses' => 8],
            ['attribute_id' => 23, 'option_id' => 9, 'uses' => 5],
            ['attribute_id' => 23, 'option_id' => 11, 'uses' => 4],
            ['attribute_id' => 23, 'option_id' => 10, 'uses' => 3],
        ], [
            ['selection' => '12:7,23:10', 'uses' => 4],
            ['selection' => '12:99', 'uses' => 3],
        ]);
        $connection->expects($this->exactly(2))->method('fetchPairs')->with($emptyQuery)
            ->willReturnOnConsecutiveCalls([23 => '1'], [12 => '2', 23 => '4']);
        $resource = $this->createStub(ResourceConnection::class);
        $resource->method('getConnection')->willReturn($connection);
        $resource->method('getTableName')->willReturnArgument(0);
        $scope = $this->createStub(ScopeConfigInterface::class);
        $scope->method('getValue')->willReturnCallback(
            static fn (string $path, string $type, int $id): ?string => match ($path) {
                'kramkit_navigation/presentation/placement' => 'both',
                'kramkit_navigation/analytics/report_option_limit' => '2',
                'kramkit_navigation/analytics/retention_days' => $id === 3 ? '7' : '30',
                'kramkit_navigation/profiles/attributes' => '{"color":{"placement":"top","top_position":4}}',
                default => null,
            }
        );
        $eav = $this->createStub(Config::class);
        $eav->method('getAttribute')->willReturnMap([
            ['catalog_product', 12, $this->attribute(12, 'size', 'Größe', [7 => 'Small'])],
            ['catalog_product', 23, $this->attribute(23, 'color', 'Color', [9 => 'Blue', 10 => 'Red', 11 => 'Black'])],
        ]);
        $store = $this->store(2, 1);
        $stores = $this->createStub(StoreManagerInterface::class);
        $stores->method('getStore')->willReturn($store);
        $stores->method('getStores')->willReturn([$store, $this->store(3, 1), $this->store(4, 2)]);
        $report = new Report(
            new Usage($resource),
            new Settings($scope),
            $eav,
            $stores,
            new NavigationConfig($scope),
            $scope
        );

        $today = Usage::today();
        $from = $today->modify('-10 days')->format('Y-m-d');
        $to = $today->format('Y-m-d');
        $result = $report->read(2, $from, $to, 6);
        self::assertSame(6, $result['category']);
        self::assertSame([23, 12], array_keys($result['groups']));
        self::assertSame(12, $result['groups'][23]['uses']);
        self::assertSame([9, 11], array_keys($result['groups'][23]['options']));
        self::assertSame(['top' => 4], $result['groups'][23]['panels']);
        self::assertSame([[
            'options' => [['attribute' => 'Größe', 'option' => 'Small'], ['attribute' => 'Color', 'option' => 'Red']],
            'uses' => 4,
        ]], $result['sets']);
        self::assertSame([
            ['code' => 'color', 'label' => 'Color', 'store_uses' => 1, 'website_uses' => 5],
            ['code' => 'size', 'label' => 'Größe', 'store_uses' => 0, 'website_uses' => 2],
        ], $result['empty_results']);
        self::assertSame([
            ['website_id = ?', 1], ['store_id = ?', 2], ['day >= ?', $from], ['day <= ?', $to], ['category_id = ?', 6],
            ['website_id = ?', 1], ['store_id = ?', 3], ['day >= ?', $today->modify('-6 days')->format('Y-m-d')],
            ['day <= ?', $to], ['category_id = ?', 6],
        ], $filters);
    }

    private function store(int $id, int $website): Store
    {
        $store = $this->createStub(Store::class);
        $store->method('getId')->willReturn($id);
        $store->method('getWebsiteId')->willReturn($website);
        $store->method('getCode')->willReturn('storefront_' . $id);
        return $store;
    }

    private function attribute(int $id, string $code, string $label, array $options): Attribute
    {
        $attribute = $this->createStub(Attribute::class);
        $attribute->method('getId')->willReturn($id);
        $attribute->method('getFrontendInput')->willReturn('select');
        $attribute->method('getIsFilterable')->willReturn(1);
        $attribute->method('getAttributeCode')->willReturn($code);
        $attribute->method('getStoreLabel')->willReturn($label);
        $values = [];
        foreach ($options as $value => $optionLabel) {
            $option = $this->createStub(AttributeOptionInterface::class);
            $option->method('getValue')->willReturn((string) $value);
            $option->method('getLabel')->willReturn($optionLabel);
            $values[] = $option;
        }
        $attribute->method('getOptions')->willReturn($values);
        return $attribute;
    }

    public function testCollectionRequiresBothStoreScopedFlagsAndDefaultsRetention(): void
    {
        $config = $this->createStub(ScopeConfigInterface::class);
        $config->method('isSetFlag')->willReturnCallback(
            static fn (string $path, string $scope, int $store): bool =>
                $scope === 'store' && ($store === 2 || $path === 'kramkit_navigation/general/enabled')
        );
        $settings = new Settings($config);
        self::assertFalse($settings->enabled(0));
        self::assertFalse($settings->enabled(1));
        self::assertTrue($settings->enabled(2));
        self::assertSame(30, $settings->retention(2));
    }

    public function testAdaptiveOrderRequiresExplicitOptInAndBoundsTheStoreThreshold(): void
    {
        $config = $this->createStub(ScopeConfigInterface::class);
        $config->method('isSetFlag')->willReturnCallback(
            static fn (string $path, string $scope, int $store): bool => match ($path) {
                'kramkit_navigation/general/enabled' => $store !== 1,
                'kramkit_navigation/analytics/enabled' => $store !== 2,
                'kramkit_navigation/analytics/adaptive_order' => $store !== 3,
                default => false,
            }
        );
        $config->method('getValue')->willReturnCallback(
            static fn (string $path, string $scope, int $store): ?string =>
                $path === 'kramkit_navigation/analytics/minimum_uses'
                    ? ([1 => '4', 2 => '5', 3 => '10000', 4 => '10001', 5 => '2e3'][$store] ?? null)
                    : null
        );
        $settings = new Settings($config);
        foreach ([0, 1, 2, 3] as $disabled) {
            self::assertFalse($settings->adaptive($disabled));
        }
        self::assertTrue($settings->adaptive(4));
        self::assertSame([20, 5, 10000, 20, 20, 20], array_map($settings->minimumUses(...), range(1, 6)));
    }

    public function testDuplicateReceiptDoesNotIncrementAggregates(): void
    {
        $resource = $this->createStub(ResourceConnection::class);
        $resource->method('getTableName')->willReturnArgument(0);
        $connection = $this->createMock(AdapterInterface::class);
        $resource->method('getConnection')->willReturn($connection);
        $connection->expects($this->once())->method('beginTransaction')->willReturnSelf();
        $connection->expects($this->once())->method('insert')
            ->willThrowException(new DuplicateException('Duplicate receipt'));
        $connection->expects($this->once())->method('rollBack')->willReturnSelf();
        $connection->expects($this->never())->method('insertOnDuplicate');
        $connection->expects($this->never())->method('commit');
        (new Usage($resource))->record(
            2,
            str_repeat('a', 32),
            [['attribute_id' => 36, 'option_id' => 7]],
            verifiedSuccess: true
        );
    }

    public function testEmptyResultsCountEachSelectedAttributeOnceAndFollowRetention(): void
    {
        $resource = $this->createStub(ResourceConnection::class);
        $resource->method('getTableName')->willReturnArgument(0);
        $connection = $this->createMock(AdapterInterface::class);
        $resource->method('getConnection')->willReturn($connection);
        $connection->expects($this->exactly(3))->method('beginTransaction')->willReturnSelf();
        $connection->expects($this->exactly(3))->method('commit')->willReturnSelf();
        $connection->expects($this->never())->method('rollBack');
        $inserts = $updates = [];
        $connection->expects($this->exactly(10))->method('insertOnDuplicate')->willReturnCallback(
            static function (string $table, array $rows, array $fields) use (&$inserts, &$updates): int {
                $inserts[$table][] = $rows;
                $updates[$table][] = array_map(static fn ($expression): string => (string) $expression, $fields);
                return 1;
            }
        );
        $usage = new Usage($resource);
        $added = [['attribute_id' => 12, 'option_id' => 7]];
        $selection = [...$added, ['attribute_id' => 12, 'option_id' => 3], ['attribute_id' => 24, 'option_id' => 14]];
        $usage->record(2, str_repeat('a', 32), $added, 6, $selection);
        $usage->record(2, str_repeat('b', 32), $added, 6, $selection, emptyResultWebsite: 1, verifiedSuccess: true);
        $usage->record(2, str_repeat('c', 32), $added, 6, $selection, verifiedSuccess: true);
        $today = Usage::today();
        $base = ['store_id' => 2, 'day' => $today->format('Y-m-d'), 'uses' => 1, 'category_id' => 6];
        $empty = $base + ['website_id' => 1];
        $set = $base + ['selection' => '12:3,12:7,24:14'];
        self::assertSame([
            [$empty + ['attribute_id' => 12], $empty + ['attribute_id' => 24]],
        ], $inserts['kramkit_navigation_usage_empty']);
        self::assertSame([
            $set + ['verified_uses' => 0],
            $set + ['verified_uses' => 0],
            $set + ['verified_uses' => 1],
        ], $inserts[Usage::SETS]);
        self::assertSame([
            ['uses' => 'uses + 1'],
            ['uses' => 'uses + 1'],
            ['uses' => 'uses + 1', 'verified_uses' => 'verified_uses + 1'],
        ], $updates[Usage::SETS]);

        $deleted = [];
        $connection->expects($this->exactly(4))->method('delete')->willReturnCallback(
            static function (string $table, array $where) use (&$deleted): int {
                $deleted[$table] = $where;
                return 1;
            }
        );
        $usage->purgeTotals(2, 7);
        self::assertSame([
            'store_id = ?' => 2, 'day < ?' => $today->modify('-6 days')->format('Y-m-d'),
        ], $deleted['kramkit_navigation_usage_empty']);
    }

    public function testDisabledStoreDoesNotResolveOrRecordAnEmptyResult(): void
    {
        $config = $this->createStub(ScopeConfigInterface::class);
        $config->method('isSetFlag')->willReturn(false);
        $stores = $this->createStub(StoreManagerInterface::class);
        $stores->method('getStore')->willReturn($this->store(2, 1));
        $attributes = $this->createMock(ProductAttributeRepositoryInterface::class);
        $attributes->expects($this->never())->method('get');
        $resource = $this->createMock(ResourceConnection::class);
        $resource->expects($this->never())->method('getConnection');
        $collector = new Collector(
            $stores,
            $this->createStub(CategoryRepositoryInterface::class),
            new Attributes($attributes),
            new Usage($resource),
            new Settings($config)
        );
        self::assertFalse($collector->collect(
            str_repeat('a', 32),
            [['attribute' => 'size', 'option' => 7]],
            null,
            0,
            emptyResult: true
        ));
    }
}
