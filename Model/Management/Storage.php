<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\Management;

use KramKit\LayerNavigation\Model\Cache\ListingIdentity;
use Magento\Config\Model\Config\Reader\Source\Deployed\SettingChecker;
use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\App\Config\ReinitableConfigInterface;
use Magento\Framework\App\Config\Storage\WriterInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Event\ManagerInterface;
use Magento\Framework\Exception\CouldNotSaveException;
use Magento\Framework\Lock\LockManagerInterface;
use stdClass;
use Throwable;

final class Storage
{
    private const LOCK = 'kramkit_navigation_config';

    public function __construct(
        private readonly Schema $schema,
        private readonly ReinitableConfigInterface $config,
        private readonly WriterInterface $writer,
        private readonly ResourceConnection $database,
        private readonly SettingChecker $deployed,
        private readonly LockManagerInterface $locks,
        private readonly TypeListInterface $cache,
        private readonly ManagerInterface $events
    ) {
    }

    public function read(string $resource, Scope $scope): stdClass
    {
        $code = $scope->id === 0 ? null : $scope->code;
        $value = (string) $this->config->getValue($this->schema->path($resource), $scope->type, $code);
        return $this->schema->object(trim($value) === '' ? '{}' : $value);
    }

    public function assertWritable(string $resource, Scope $scope): void
    {
        $code = $scope->id === 0 ? null : $scope->code;
        if ($this->deployed->isReadOnly($this->schema->path($resource), $scope->type, $code)) {
            throw new CouldNotSaveException(__('The %1 configuration is locked by deployment.', $resource));
        }
    }

    /**
     * Serialize service writes and commit every prepared map in one native database transaction.
     * @param callable(): array<string, stdClass> $prepare
     */
    public function write(Scope $scope, callable $prepare): void
    {
        if (!$this->locks->lock(self::LOCK, 5)) {
            throw new CouldNotSaveException(__('Navigation settings are being updated. Try again.'));
        }
        try {
            $this->config->reinit();
            $maps = $prepare();
            $data = [];
            foreach ($maps as $resource => $map) {
                $this->assertWritable($resource, $scope);
                $data[$this->schema->path($resource)] = $this->schema->encode($map);
            }
            $connection = $this->database->getConnection();
            $connection->beginTransaction();
            try {
                foreach ($data as $path => $json) {
                    $this->writer->save($path, $json, $scope->type, $scope->id);
                }
                $connection->commit();
            } catch (Throwable $exception) {
                $connection->rollBack();
                throw $exception;
            }

            $this->cache->cleanType('config');
            $this->config->reinit();
            $identity = new ListingIdentity($scope->websiteId, $scope->type === 'stores' ? $scope->id : 0);
            $this->events->dispatch('clean_cache_by_tags', ['object' => $identity]);
        } finally {
            $this->locks->unlock(self::LOCK);
        }
    }
}
