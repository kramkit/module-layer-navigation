<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\Brand;

use InvalidArgumentException;
use JsonException;

final class Metadata
{
    public const TEXT = [
        'title' => 255, 'alias' => 100, 'description' => 10000, 'short_description' => 2000,
        'image' => 255, 'small_image' => 255, 'alt' => 255, 'small_alt' => 255,
        'meta_title' => 255, 'meta_description' => 1000, 'meta_keywords' => 1000,
        'cms_block' => 100, 'cms_block_bottom' => 100,
    ];
    public const POSITIONS = ['position', 'slider_position'];
    public const FLAGS = ['show_directory', 'show_slider', 'allow_empty'];

    public static function decode(string $value): array
    {
        if ($value === '') {
            return [];
        }
        try {
            $data = json_decode($value, false, 16, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new InvalidArgumentException('Brand metadata must be a JSON object.', 0, $exception);
        }
        if (!$data instanceof \stdClass) {
            throw new InvalidArgumentException('Brand metadata must be keyed by option ID.');
        }
        $brands = [];
        foreach ($data as $id => $entry) {
            if (!ctype_digit((string) $id) || (int) $id < 1 || !$entry instanceof \stdClass) {
                throw new InvalidArgumentException('Use a positive option ID and an object for each brand.');
            }
            foreach ($entry as $field => $value) {
                if (in_array($field, self::POSITIONS, true) && ($value === null || (is_int($value) && $value >= 0))) {
                    $brands[(int) $id][$field] = $value;
                    continue;
                }
                if (in_array($field, self::FLAGS, true) && is_bool($value)) {
                    $brands[(int) $id][$field] = $value;
                    continue;
                }
                if (in_array($field, ['empty_stores', 'product_positions'], true)) {
                    $limit = $field === 'empty_stores' ? 100 : 250;
                    $brands[(int) $id][$field] = self::ids($value, $limit);
                    continue;
                }
                if (!is_string($value) || !isset(self::TEXT[$field])) {
                    throw new InvalidArgumentException('Unknown brand metadata field or value type.');
                }
                $value = trim($value);
                if ($field === 'alias' && $value !== '' && !preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $value)) {
                    throw new InvalidArgumentException('Use lowercase letters, numbers and hyphens for brand aliases.');
                }
                if (in_array($field, ['image', 'small_image'], true) && $value !== '' && !self::isImagePath($value)) {
                    throw new InvalidArgumentException('Brand images must use a relative media path.');
                }
                if (
                    in_array($field, ['cms_block', 'cms_block_bottom'], true)
                    && $value !== '' && !preg_match('/^[a-zA-Z0-9_-]{1,100}$/D', $value)
                ) {
                    throw new InvalidArgumentException('Use a valid Magento CMS block identifier.');
                }
                $brands[(int) $id][$field] = $value;
            }
        }
        return $brands;
    }

    public static function isImagePath(string $path): bool
    {
        return preg_match('~^[a-z0-9_-]+(?:/[a-z0-9_-]+)*/?[a-z0-9._-]*\.(?:png|jpe?g|gif|webp|avif)$~iD', $path)
            && !str_contains($path, '..');
    }

    private static function ids(mixed $value, int $limit): array
    {
        if (!is_array($value) || !array_is_list($value) || count($value) > $limit) {
            throw new InvalidArgumentException('Use a bounded list of positive IDs.');
        }
        foreach ($value as $id) {
            if (!is_int($id) || $id < 1 || $id > 2147483647) {
                throw new InvalidArgumentException('Use positive integer IDs in the brand metadata list.');
            }
        }
        return array_values(array_unique($value));
    }
}
