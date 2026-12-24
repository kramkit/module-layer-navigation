<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\Management;

use InvalidArgumentException;
use JsonException;
use KramKit\LayerNavigation\Model\Content\Rules;
use KramKit\LayerNavigation\Model\Profile\Definition;
use Magento\Framework\Exception\InputException;
use stdClass;

final class Schema
{
    public const PATHS = [
        'profiles' => Definition::PATH,
        'options' => Rules::PATH . 'options',
        'landings' => Rules::PATH . 'landings',
    ];

    public function path(string $resource): string
    {
        return self::PATHS[$resource] ?? throw new InputException(__('Unknown navigation resource.'));
    }

    public function key(string $key): string
    {
        if (!preg_match('/^[a-z][a-z0-9_-]{0,63}$/D', $key)) {
            throw new InputException(__('Invalid navigation record key.'));
        }

        return $key;
    }

    public function object(string $json, int $limit = 60000): stdClass
    {
        if (strlen($json) > $limit) {
            throw new InputException(__('The JSON document exceeds the size limit.'));
        }
        try {
            $object = json_decode($json, false, 12, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new InputException(__('Invalid JSON document. %1', $exception->getMessage()));
        }
        if (!$object instanceof stdClass) {
            throw new InputException(__('Expected a JSON object.'));
        }

        return $object;
    }

    /** @return array<string, array> Validated typed values for reference checks. */
    public function validate(string $resource, stdClass $map): array
    {
        $this->path($resource);
        $json = $this->encode($map);
        try {
            return $resource === 'profiles' ? Definition::decode($json) : Rules::decode($resource, $json);
        } catch (InvalidArgumentException $exception) {
            throw new InputException(__('Invalid %1 record configuration. %2', $resource, $exception->getMessage()));
        }
    }

    public function encode(stdClass $value): string
    {
        return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
