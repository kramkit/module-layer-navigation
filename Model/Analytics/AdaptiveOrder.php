<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\Analytics;

use DateTimeImmutable;
use KramKit\LayerNavigation\Model\Cache\ListingPurge;
use KramKit\LayerNavigation\Model\RequestResetInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\FlagManager;
use Magento\Framework\Lock\LockManagerInterface;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\Store\Model\StoreManagerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

class AdaptiveOrder implements RequestResetInterface
{
    private const SNAPSHOTS = 'kramkit_navigation_adaptive_order';
    private const MAX_DAYS = 14;
    private array $scores = [];

    public function __construct(
        private readonly Settings $settings,
        private readonly AdaptiveUsage $usage,
        private readonly ResourceConnection $resource,
        private readonly StoreManagerInterface $stores,
        private readonly LockManagerInterface $locks,
        private readonly FlagManager $flags,
        private readonly ListingPurge $purge,
        private readonly Json $json,
        private readonly LoggerInterface $logger
    ) {
    }

    /** @return array<string, int> */
    public function scores(?int $category): array
    {
        $store = (int) $this->stores->getStore()->getId();
        $category ??= 0;
        if ($category < 0 || !$this->settings->adaptive($store)) {
            return [];
        }
        if (!array_key_exists($category, $this->scores[$store] ?? [])) {
            $this->scores[$store][$category] = $this->read($store, $category);
        }
        return $this->scores[$store][$category];
    }

    // phpcs:ignore PSR2.Methods.MethodDeclaration.Underscore -- Magento defines the request reset method.
    public function _resetState(): void
    {
        $this->scores = [];
    }

    private function read(int $store, int $category): array
    {
        try {
            $connection = $this->resource->getConnection();
            $query = $connection->select()->from($this->resource->getTableName(self::SNAPSHOTS))
                ->where('store_id = ?', $store)->where('category_id = ?', $category);
            $data = $connection->fetchRow($query);
            $today = Usage::today();
            if (!$data || !$this->matchesWindow($data, $this->window($store, $today), $today)) {
                return [];
            }
            $scores = $this->json->unserialize($data['scores']);
            if (!is_array($scores) || count($scores) < 2) {
                return [];
            }
            foreach ($scores as $code => $score) {
                if (
                    !is_string($code) || !preg_match('/^[a-z][a-z0-9_]{0,59}$/D', $code)
                    || !is_int($score) || $score < 1
                ) {
                    return [];
                }
            }
            return $scores;
        } catch (Throwable $exception) {
            $this->logger->warning('Unable to read adaptive filter order.', [
                'store_id' => $store, 'category_id' => $category, 'exception' => $exception,
            ]);
            return [];
        }
    }

    public function refresh(int $storeId): void
    {
        $key = 'kk_navigation_adaptive_' . $storeId;
        if ($storeId < 1 || !$this->locks->lock($key, 0)) {
            return;
        }
        try {
            $today = Usage::today();
            $window = $this->window($storeId, $today);
            $snapshots = [];
            if ($this->settings->adaptive($storeId)) {
                $priorities = $this->usage->priorities(
                    $storeId,
                    $today->modify('-' . $window['window_days'] . ' days')->format('Y-m-d'),
                    $window['as_of'],
                    $window['minimum_uses']
                );
                $snapshots = array_map($this->json->serialize(...), $priorities);
            }
            if ($this->replace($storeId, $snapshots, $window, $today, $key) || $this->flags->getFlagData($key)) {
                $this->purge->forStore($storeId);
                $this->flags->deleteFlag($key);
            }
        } finally {
            $this->locks->unlock($key);
        }
    }

    private function window(int $store, DateTimeImmutable $today): array
    {
        return [
            'as_of' => $today->format('Y-m-d'),
            'window_days' => min(self::MAX_DAYS, $this->settings->retention($store) - 1),
            'minimum_uses' => $this->settings->minimumUses($store),
        ];
    }

    private function matchesWindow(array $data, array $window, DateTimeImmutable $today): bool
    {
        return $data['as_of'] >= $today->modify('-1 day')->format('Y-m-d')
            && $data['as_of'] <= $window['as_of']
            && (int) $data['window_days'] === $window['window_days']
            && (int) $data['minimum_uses'] === $window['minimum_uses'];
    }

    private function replace(int $store, array $snapshots, array $window, DateTimeImmutable $today, string $key): bool
    {
        $connection = $this->resource->getConnection();
        $table = $this->resource->getTableName(self::SNAPSHOTS);
        $query = $connection->select()
            ->from($table, ['category_id', 'scores', 'as_of', 'window_days', 'minimum_uses'])
            ->where('store_id = ?', $store);
        $previous = $connection->fetchAssoc($query);
        if (array_column($previous, 'scores', 'category_id') == $snapshots) {
            $previousWindow = reset($previous);
            if (!$previousWindow || $this->matchesWindow($previousWindow, $window, $today)) {
                if ($previousWindow && $previousWindow['as_of'] !== $window['as_of']) {
                    $connection->update($table, $window, ['store_id = ?' => $store]);
                    unset($this->scores[$store]);
                }
                return false;
            }
        }
        // Keep the invalidation pending if a worker stops after commit or a purge fails.
        $this->flags->saveFlag($key, true);
        $connection->beginTransaction();
        try {
            $connection->delete($table, ['store_id = ?' => $store]);
            $rows = [];
            foreach ($snapshots as $category => $scores) {
                $rows[] = ['store_id' => $store, 'category_id' => $category, 'scores' => $scores] + $window;
            }
            foreach (array_chunk($rows, 200) as $batch) {
                $connection->insertMultiple($table, $batch);
            }
            $connection->commit();
        } catch (Throwable $exception) {
            $connection->rollBack();
            throw $exception;
        }
        unset($this->scores[$store]);
        return true;
    }
}
