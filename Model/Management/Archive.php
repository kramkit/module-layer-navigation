<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\Management;

use Magento\Framework\Exception\InputException;
use stdClass;

final class Archive
{
    public const MAX_BYTES = 185000;

    public function __construct(
        private readonly ScopeResolver $scopes,
        private readonly Storage $storage,
        private readonly Schema $schema,
        private readonly References $references
    ) {
    }

    public function export(string $scope, string $code): string
    {
        $scope = $this->scopes->resolve($scope, $code);
        $maps = new stdClass();
        foreach (array_keys(Schema::PATHS) as $resource) {
            $map = $this->storage->read($resource, $scope);
            $this->schema->validate($resource, $map);
            $maps->{$resource} = $map;
        }

        return $this->schema->encode((object) [
            'version' => 1,
            'scope' => (object) ['type' => $scope->type, 'code' => $scope->code],
            'records' => $maps,
        ]);
    }

    /** @return array<string, int> Record counts for the validated import. */
    public function import(string $json, string $scope, string $code, bool $dryRun): array
    {
        $document = $this->schema->object($json, self::MAX_BYTES);
        $scope = $this->scopes->resolve($scope, $code);
        if (
            !self::hasKeys($document, ['version', 'scope', 'records']) || $document->version !== 1
            || !self::hasKeys($document->scope, ['type', 'code'])
            || $document->scope->type !== $scope->type || $document->scope->code !== $scope->code
            || !self::hasKeys($document->records, array_keys(Schema::PATHS))
        ) {
            throw new InputException(__('Expected a version 1 archive for the explicitly selected scope.'));
        }
        $maps = get_object_vars($document->records);
        $counts = [];
        foreach ($maps as $resource => $map) {
            if (!$map instanceof stdClass) {
                throw new InputException(__('Expected a JSON object for %1 records.', $resource));
            }
            $this->storage->assertWritable($resource, $scope);
            $rows = $this->schema->validate($resource, $map);
            foreach ($rows as $key => $row) {
                $this->references->validate($resource, $key, $row, $scope);
            }
            $counts[$resource] = count($rows);
        }
        if (!$dryRun) {
            $this->storage->write($scope, static fn (): array => $maps);
        }

        return $counts;
    }

    private static function hasKeys(mixed $object, array $keys): bool
    {
        if (!$object instanceof stdClass) {
            return false;
        }
        $actual = array_keys(get_object_vars($object));
        sort($actual);
        sort($keys);
        return $actual === $keys;
    }
}
