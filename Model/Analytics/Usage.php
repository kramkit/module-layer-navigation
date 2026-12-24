<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\Analytics;

use DateTimeImmutable;
use DateTimeZone;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\DuplicateException;
use Throwable;
use Zend_Db_Expr;

final class Usage
{
    public const TOTALS = 'kramkit_navigation_usage_day';
    public const SETS = 'kramkit_navigation_usage_selection';
    private const CATEGORIES = 'kramkit_navigation_usage_category';
    private const RECEIPTS = 'kramkit_navigation_usage_receipt';
    private const EMPTY_RESULTS = 'kramkit_navigation_usage_empty';

    public function __construct(private readonly ResourceConnection $resource)
    {
    }

    public static function today(): DateTimeImmutable
    {
        return new DateTimeImmutable('today', new DateTimeZone('UTC'));
    }

    /** @param list<array{attribute_id: int, option_id: int}> $options */
    public function record(
        int $store,
        string $receipt,
        array $options,
        int $category = 0,
        array $selection = [],
        ?string $sessionToken = null,
        ?int $emptyResultWebsite = null,
        bool $verifiedSuccess = false
    ): void {
        $connection = $this->resource->getConnection();
        $day = self::today()->format('Y-m-d');
        $connection->beginTransaction();
        try {
            try {
                $connection->insert($this->resource->getTableName(self::RECEIPTS), [
                    'category_id' => $category, 'session_token' => $sessionToken,
                    'store_id' => $store, 'receipt' => $receipt, 'day' => $day,
                ]);
            } catch (DuplicateException $exception) {
                $connection->rollBack();
                return;
            }
            $base = ['store_id' => $store, 'day' => $day, 'uses' => 1];
            $connection->insertOnDuplicate(
                $this->resource->getTableName(self::TOTALS),
                array_map(static fn (array $option): array => $base + $option, $options),
                ['uses' => new Zend_Db_Expr('uses + 1')]
            );
            $base['category_id'] = $category;
            $increment = ['uses' => new Zend_Db_Expr('uses + 1')];
            if ($category > 0) {
                $connection->insertOnDuplicate(
                    $this->resource->getTableName(self::CATEGORIES),
                    array_map(static fn (array $option): array => $base + $option, $options),
                    $increment
                );
            }
            $selection = $selection ?: $options;
            $pairs = array_unique(array_map(
                static fn (array $row): string => $row['attribute_id'] . ':' . $row['option_id'],
                $selection
            ));
            sort($pairs, SORT_STRING);
            $verified = $verifiedSuccess && $emptyResultWebsite === null;
            $connection->insertOnDuplicate(
                $this->resource->getTableName(self::SETS),
                $base + ['selection' => implode(',', $pairs), 'verified_uses' => (int) $verified],
                $verified ? $increment + ['verified_uses' => new Zend_Db_Expr('verified_uses + 1')] : $increment
            );
            if ($emptyResultWebsite !== null) {
                $base['website_id'] = $emptyResultWebsite;
                $connection->insertOnDuplicate(
                    $this->resource->getTableName(self::EMPTY_RESULTS),
                    array_map(
                        static fn (int $attribute): array => $base + ['attribute_id' => $attribute],
                        array_values(array_unique(array_column($selection, 'attribute_id')))
                    ),
                    $increment
                );
            }
            $connection->commit();
        } catch (Throwable $exception) {
            $connection->rollBack();
            throw $exception;
        }
    }

    public function purgeTotals(int $store, int $retention): void
    {
        $cutoff = self::today()->modify('-' . ($retention - 1) . ' days')->format('Y-m-d');
        foreach ([self::TOTALS, self::CATEGORIES, self::SETS, self::EMPTY_RESULTS] as $table) {
            $this->resource->getConnection()->delete(
                $this->resource->getTableName($table),
                ['store_id = ?' => $store, 'day < ?' => $cutoff]
            );
        }
    }

    public function purgeReceipts(): void
    {
        $this->resource->getConnection()->delete(
            $this->resource->getTableName(self::RECEIPTS),
            ['day < ?' => self::today()->modify('-1 day')->format('Y-m-d')]
        );
    }

    public function report(int $store, string $from, string $to, int $category = 0): array
    {
        $connection = $this->resource->getConnection();
        $name = $category > 0 ? self::CATEGORIES : self::TOTALS;
        $query = $connection->select()->from($this->resource->getTableName($name), [
            'attribute_id', 'option_id', 'uses' => new Zend_Db_Expr('SUM(uses)'),
        ])->where('store_id = ?', $store)->where('day >= ?', $from)->where('day <= ?', $to)
            ->group(['attribute_id', 'option_id'])->order(['attribute_id ASC', 'uses DESC', 'option_id ASC']);
        if ($category > 0) {
            $query->where('category_id = ?', $category);
        }
        return $connection->fetchAll($query);
    }

    public function sessions(int $store, int $category): int
    {
        $connection = $this->resource->getConnection();
        $query = $connection->select()->from(
            $this->resource->getTableName(self::RECEIPTS),
            new Zend_Db_Expr('COUNT(DISTINCT session_token)')
        )->where('store_id = ?', $store)->where('day = ?', self::today()->format('Y-m-d'));
        if ($category > 0) {
            $query->where('category_id = ?', $category);
        }
        return (int) $connection->fetchOne($query);
    }

    public function sets(int $store, string $from, string $to, int $category = 0): array
    {
        $connection = $this->resource->getConnection();
        $query = $connection->select()->from($this->resource->getTableName(self::SETS), [
            'selection', 'uses' => new Zend_Db_Expr('SUM(uses)'),
        ])->where('store_id = ?', $store)->where('day >= ?', $from)->where('day <= ?', $to)
            ->group('selection')->order(['uses DESC', 'selection ASC'])->limit(50);
        if ($category > 0) {
            $query->where('category_id = ?', $category);
        }
        return $connection->fetchAll($query);
    }

    public function emptyResults(int $website, int $store, string $from, string $to, int $category): array
    {
        $connection = $this->resource->getConnection();
        $query = $connection->select()->from($this->resource->getTableName(self::EMPTY_RESULTS), [
            'attribute_id', 'uses' => new Zend_Db_Expr('SUM(uses)'),
        ])->where('website_id = ?', $website)->where('store_id = ?', $store)
            ->where('day >= ?', $from)->where('day <= ?', $to)->group('attribute_id');
        if ($category > 0) {
            $query->where('category_id = ?', $category);
        }
        return $connection->fetchPairs($query);
    }
}
