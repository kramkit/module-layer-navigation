<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\Content;

use InvalidArgumentException;
use JsonException;
use stdClass;

final class Rules
{
    public const PATH = 'kramkit_navigation/content/';
    private const ROBOTS = ['inherit', 'INDEX,FOLLOW', 'INDEX,NOFOLLOW', 'NOINDEX,FOLLOW', 'NOINDEX,NOFOLLOW'];
    private const CANONICAL = ['inherit', 'current', 'pure', 'first', 'first_value', 'brand', 'path'];
    private const PLACEMENT = ['before', 'after', 'replace'];

    public static function decode(string $field, string $json): array
    {
        if ($json === '') {
            return [];
        }
        if (strlen($json) > 60000) {
            throw new InvalidArgumentException($field);
        }
        try {
            $object = json_decode($json, false, 9, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new InvalidArgumentException($exception->getMessage(), 0, $exception);
        }
        if (!$object instanceof stdClass) {
            throw new InvalidArgumentException($field);
        }
        if ($field === 'seo') {
            return self::record($object, [
                'single' => 'robots', 'multiple' => 'robots', 'paged' => 'robots',
                'prefer_listing_rules' => 'flag',
                'canonical' => 'canonical', 'canonical_on_noindex' => 'flag',
                'nofollow' => 'nofollow', 'pagination_links' => 'flag',
                'attributes' => 'robots_map', 'separator' => 'text', 'canonical_by_context' => 'canonical_map',
                'title_page_number' => 'flag', 'description_page_number' => 'flag',
            ], $field);
        }
        if ($field === 'composition') {
            return self::record($object, [
                'source_attributes' => 'source_attributes',
                'title_placement' => 'placement_policy', 'title_joiner' => 'joiner',
                'description_placement' => 'placement_policy', 'description_joiner' => 'joiner',
                'image_policy' => 'asset_policy', 'top_block_policy' => 'asset_policy',
                'use_category_description' => 'flag', 'metadata' => 'metadata_composition',
            ], $field);
        }
        $schema = [
            'title' => 'text', 'description' => 'text', 'meta_title' => 'text',
            'meta_description' => 'text', 'meta_keywords' => 'text',
            'top' => 'text', 'bottom' => 'text', 'top_block' => 'identifier', 'bottom_block' => 'identifier',
            'placement' => 'placement', 'image' => 'image', 'image_alt' => 'text', 'priority' => 'integer',
        ];
        $schema += $field === 'options'
            ? ['attribute' => 'attribute', 'option' => 'integer', 'alias' => 'alias',
                'featured' => 'flag', 'pdp' => 'flag']
            : ['category' => 'id', 'categories' => 'ids', 'stores' => 'ids',
                'conditions' => 'conditions', 'strict' => 'flag', 'robots' => 'robots',
                'canonical' => 'canonical', 'canonical_path' => 'path', 'inherit_empty' => 'flag',
                'inherit_category_description' => 'flag', 'mixed_display' => 'flag', 'sitemap' => 'flag'];
        $required = $field === 'options' ? ['attribute', 'option'] : [];
        $records = [];
        $options = [];
        $aliases = [];
        foreach (get_object_vars($object) as $id => $record) {
            if (!is_string($id) || !self::matches($id, '/^[a-z][a-z0-9_-]{0,63}$/D')) {
                throw new InvalidArgumentException($field);
            }
            $data = self::record($record, $schema, $id);
            foreach ($required as $key) {
                if (!isset($data[$key])) {
                    throw new InvalidArgumentException("$id.$key");
                }
            }
            if ($field === 'landings' && empty($data['categories']) && !isset($data['category'])) {
                throw new InvalidArgumentException("$id.categories");
            }
            if ($field === 'options') {
                $key = $data['attribute'] . ':' . $data['option'];
                if (isset($options[$key])) {
                    throw new InvalidArgumentException("$id.option");
                }
                $options[$key] = true;
                if (isset($data['alias'])) {
                    $key = $data['attribute'] . ':' . $data['alias'];
                    if (isset($aliases[$key])) {
                        throw new InvalidArgumentException("$id.alias");
                    }
                    $aliases[$key] = true;
                }
            }
            $records[$id] = $data;
        }
        return $records;
    }

    private static function record(mixed $object, array $schema, string $path): array
    {
        if (!$object instanceof stdClass) {
            throw new InvalidArgumentException($path);
        }
        $record = [];
        foreach (get_object_vars($object) as $key => $value) {
            $keyPath = "$path.$key";
            $record[$key] = match ($schema[$key] ?? '') {
                'text' => is_string($value) && mb_strlen($value) <= 6000
                    ? trim($value)
                    : throw new InvalidArgumentException($keyPath),
                'joiner' => is_string($value) && mb_strlen($value) <= 40 && !preg_match('/[\p{Cc}\p{Cf}]/u', $value)
                    ? $value
                    : throw new InvalidArgumentException($keyPath),
                'flag' => is_bool($value) ? $value : throw new InvalidArgumentException($keyPath),
                'nofollow' => ($value === 'auto' || is_bool($value))
                    ? $value : throw new InvalidArgumentException($keyPath),
                'ids' => self::ids($value, $keyPath),
                'integer' => is_int($value) && $value >= 0 ? $value : throw new InvalidArgumentException($keyPath),
                'id' => is_int($value) && $value > 0 ? $value : throw new InvalidArgumentException($keyPath),
                'identifier' => self::pattern($value, '/^[a-zA-Z0-9][a-zA-Z0-9_-]{0,254}$/D', $keyPath),
                'alias' => self::pattern($value, '/^(?!o[0-9]+$)[\p{L}\p{N}_-]{1,60}$/uD', $keyPath),
                'attribute' => self::pattern($value, '/^[a-zA-Z][a-zA-Z0-9_]{0,59}$/D', $keyPath),
                'path' => self::path($value, $keyPath),
                'image' => self::pattern(
                    $value,
                    '~^wysiwyg/(?:[a-zA-Z0-9_-]+/)*[a-zA-Z0-9_.-]+\.(?:png|jpe?g|webp|gif|avif)$~iD',
                    $keyPath
                ),
                'placement' => self::choice($value, self::PLACEMENT, $keyPath),
                'placement_policy' => self::choice($value, ['inherit', 'off', ...self::PLACEMENT], $keyPath),
                'asset_policy' => self::choice($value, ['inherit', 'add', 'replace', 'off'], $keyPath),
                'robots' => self::choice($value, self::ROBOTS, $keyPath),
                'canonical' => self::choice($value, self::CANONICAL, $keyPath),
                'canonical_map' => self::record($value, array_fill_keys(ListingLinks::CONTEXTS, 'canonical'), $keyPath),
                'conditions' => self::conditions($value, $keyPath),
                'robots_map' => self::attributeRobots($value, $keyPath),
                'source_attributes' => self::sourceAttributes($value, $keyPath),
                'metadata_composition' => self::record($value, [
                    'source_attributes' => 'source_attributes',
                    'title_placement' => 'placement_policy', 'title_joiner' => 'joiner',
                    'description_placement' => 'placement_policy', 'description_joiner' => 'joiner',
                    'keywords_placement' => 'placement_policy', 'keywords_joiner' => 'joiner',
                ], $keyPath),
                default => throw new InvalidArgumentException($keyPath),
            };
        }
        return $record;
    }

    private static function sourceAttributes(mixed $value, string $path): array
    {
        if (!is_array($value) || count($value) > 100) {
            throw new InvalidArgumentException($path);
        }
        foreach ($value as $code) {
            self::pattern($code, '/^[a-zA-Z][a-zA-Z0-9_]{0,59}$/D', $path);
        }
        return array_values(array_unique($value));
    }

    private static function path(mixed $value, string $path): string
    {
        $parts = is_string($value) ? ListingLinks::relative($value) : null;
        if ($parts === null) {
            throw new InvalidArgumentException($path);
        }
        return ListingLinks::target($parts['path'], $parts['query']);
    }

    private static function ids(mixed $value, string $path): array
    {
        if (!is_array($value) || count($value) > 100) {
            throw new InvalidArgumentException($path);
        }
        foreach ($value as $id) {
            if (!is_int($id) || $id <= 0) {
                throw new InvalidArgumentException($path);
            }
        }
        return array_values(array_unique($value));
    }

    private static function pattern(mixed $value, string $pattern, string $path): string
    {
        if (!is_string($value) || strlen($value) > 512 || !self::matches($value, $pattern)) {
            throw new InvalidArgumentException($path);
        }
        return $value;
    }

    private static function matches(string $value, string $pattern): bool
    {
        return preg_match($pattern, $value) === 1;
    }

    private static function choice(mixed $value, array $choices, string $path): string
    {
        if (!in_array($value, $choices, true)) {
            throw new InvalidArgumentException($path);
        }
        return $value;
    }

    private static function conditions(mixed $object, string $path): array
    {
        if (!$object instanceof stdClass) {
            throw new InvalidArgumentException($path);
        }
        $conditions = [];
        foreach (get_object_vars($object) as $code => $values) {
            self::pattern((string) $code, '/^[a-zA-Z][a-zA-Z0-9_]{0,59}$/D', $path);
            if (!is_array($values) || $values === []) {
                throw new InvalidArgumentException("$path.$code");
            }
            foreach ($values as $value) {
                if (
                    (is_int($value) && $value >= 0)
                    || ($code === 'kk_stock' && in_array($value, ['in', 'out'], true))
                    || ($code === 'price' && is_string($value)
                        && self::matches($value, '/^(?:[0-9]+(?:\.[0-9]+)?)-(?:[0-9]+(?:\.[0-9]+)?)?$/D'))
                ) {
                    continue;
                }
                throw new InvalidArgumentException("$path.$code");
            }
            $conditions[$code] = array_values(array_unique(array_map('strval', $values)));
        }
        return $conditions;
    }

    private static function attributeRobots(mixed $object, string $path): array
    {
        if (!$object instanceof stdClass) {
            throw new InvalidArgumentException($path);
        }
        $result = [];
        foreach (get_object_vars($object) as $code => $rules) {
            self::pattern((string) $code, '/^[a-zA-Z][a-zA-Z0-9_]{0,59}$/D', $path);
            $result[$code] = self::record(
                $rules,
                ['single' => 'robots', 'multiple' => 'robots', 'nofollow' => 'nofollow'],
                "$path.$code"
            );
        }
        return $result;
    }
}
