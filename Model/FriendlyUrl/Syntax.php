<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\FriendlyUrl;

use InvalidArgumentException;
use JsonException;
use Normalizer;
use stdClass;

final class Syntax
{
    public const PATH = 'kramkit_navigation/friendly/';

    public static function config(string $json): array
    {
        if (strlen($json) > 16000) {
            throw new InvalidArgumentException('settings');
        }
        try {
            $settings = json_decode($json === '' ? '{}' : $json, false, 5, JSON_THROW_ON_ERROR);
        } catch (JsonException $error) {
            throw new InvalidArgumentException('Invalid JSON.', 0, $error);
        }
        if (!$settings instanceof stdClass) {
            throw new InvalidArgumentException('settings');
        }
        $data = get_object_vars($settings);
        $fields = [
            'key', 'suffix', 'join', 'attributes', 'exclude', 'attribute_default', 'include_attribute',
            'slug_replacement', 'option_aliases',
        ];
        $unknown = array_diff(array_keys($data), $fields);
        if ($unknown !== []) {
            throw new InvalidArgumentException((string) reset($unknown));
        }
        $data += [
            'key' => 'f', 'suffix' => '', 'join' => '+', 'attributes' => new stdClass(), 'exclude' => [],
            'attribute_default' => 'query', 'include_attribute' => true, 'slug_replacement' => null,
            'option_aliases' => new stdClass(),
        ];
        if (
            !is_string($data['key']) || !preg_match('/^[a-z][a-z0-9-]{0,31}$/D', $data['key'])
            || !in_array($data['suffix'], ['', '.html', '.htm'], true)
            || !in_array($data['join'], ['+', ','], true)
            || !in_array($data['attribute_default'], ['query', 'friendly'], true)
            || !is_bool($data['include_attribute'])
            || !in_array($data['slug_replacement'], [null, '-', '_'], true)
            || !$data['attributes'] instanceof stdClass || !$data['option_aliases'] instanceof stdClass
            || !is_array($data['exclude'])
        ) {
            throw new InvalidArgumentException('settings');
        }
        $attributes = $disabled = [];
        foreach (get_object_vars($data['attributes']) as $code => $alias) {
            if (!self::attribute($code)) {
                throw new InvalidArgumentException('attributes.' . $code);
            }
            if ($alias === false) {
                $disabled[] = $code;
                continue;
            }
            $attributes[$code] = self::slug($alias === true ? $code : $alias, $data['slug_replacement'])
                ?? throw new InvalidArgumentException('attributes.' . $code);
        }
        if (count(array_unique($attributes)) !== count($attributes)) {
            throw new InvalidArgumentException('Duplicate attribute alias.');
        }
        foreach ($data['exclude'] as $path) {
            if (!is_string($path) || !self::base($path)) {
                throw new InvalidArgumentException('exclude');
            }
        }
        $data['exclude'] = array_map('rawurldecode', $data['exclude']);
        $data['attributes'] = $attributes;
        $data['disabled_attributes'] = $disabled;
        $data['option_aliases'] = self::optionAliases($data['option_aliases'], $data['slug_replacement']);
        return $data;
    }

    private static function optionAliases(stdClass $input, ?string $replacement): array
    {
        $aliases = [];
        foreach (get_object_vars($input) as $code => $options) {
            if (!self::attribute($code) || !$options instanceof stdClass) {
                throw new InvalidArgumentException('option_aliases.' . $code);
            }
            foreach (get_object_vars($options) as $id => $value) {
                $alias = self::slug($value, $replacement);
                if (
                    !preg_match('/^(?:0|[1-9][0-9]{0,9})$/D', (string) $id) || $alias === null
                    || preg_match('/^o[0-9]+$/D', $alias)
                ) {
                    throw new InvalidArgumentException("option_aliases.$code.$id");
                }
                $aliases[$code][$id] = $alias;
            }
            if (count(array_unique($aliases[$code] ?? [])) !== count($aliases[$code] ?? [])) {
                throw new InvalidArgumentException("Duplicate option alias in $code.");
            }
        }
        return $aliases;
    }

    public static function attribute(mixed $code): bool
    {
        return is_string($code) && preg_match('/^[a-z][a-z0-9_]{0,59}$/D', $code) === 1
            && !in_array($code, [
                'p', 'q', 'id', 'cat', 'price', 'form_key', 'product_list_order', 'product_list_dir',
                'product_list_mode', 'product_list_limit', 'kk_format', 'kk_categories', 'kk_stock', 'kk_new',
                'kk_sale', 'kk_rating',
            ], true);
    }

    public static function alias(mixed $value): bool
    {
        return is_string($value) && preg_match('/^[\p{L}\p{N}_-][\p{L}\p{M}\p{N}_-]{0,59}$/uD', $value) === 1;
    }

    public static function slug(mixed $value, ?string $replacement): ?string
    {
        if (!is_string($value) || strlen($value) > 512) {
            return null;
        }
        if ($replacement !== null) {
            $normalized = Normalizer::normalize($value, Normalizer::FORM_C);
            if ($normalized === false) {
                return null;
            }
            $value = trim(
                preg_replace('/[^\p{L}\p{M}\p{N}]+/u', $replacement, mb_strtolower($normalized, 'UTF-8')) ?? '',
                $replacement
            );
        }
        return self::alias($value) ? $value : null;
    }

    public static function base(string $base): bool
    {
        $decoded = rawurldecode($base);
        return strlen($base) <= 700
            && preg_match('~^(?:[\p{L}\p{N}][\p{L}\p{N}_.-]*/)*[\p{L}\p{N}][\p{L}\p{N}_.-]*$~uD', $decoded) === 1
            && substr_count($base, '/') === substr_count($decoded, '/');
    }

    public static function ids(mixed $value): ?array
    {
        if (!is_int($value) && !is_string($value)) {
            return null;
        }
        if (strlen((string) $value) > 512) {
            return null;
        }
        $ids = explode(',', (string) $value);
        foreach ($ids as &$id) {
            if (!ctype_digit($id) || strlen($id) > 10) {
                return null;
            }
            $id = ltrim($id, '0') ?: '0';
        }
        unset($id);
        $ids = array_values(array_unique($ids));
        sort($ids, SORT_NUMERIC);
        return count($ids) <= 32 ? $ids : null;
    }
}
