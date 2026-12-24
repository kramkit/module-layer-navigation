<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\Profile;

use InvalidArgumentException;
use JsonException;
use KramKit\LayerNavigation\Model\Special\Definitions;
use Magento\Eav\Model\Entity\Attribute;
use Magento\Eav\Model\Validator\Attribute\Code;
use stdClass;

final class Definition
{
    public const PATH = 'kramkit_navigation/profiles/attributes';
    public const LIST_SIZES = ['unrestricted', 'compact', 'regular', 'tall'];
    public const OPTION_INPUTS = ['select', 'multiselect', 'boolean'];
    public const DISPLAY_MODES = ['inherit', 'labels', 'images', 'images_labels', 'text_swatches'];

    /** @return array<string, array<string, mixed>> */
    public static function decode(string $json): array
    {
        if (trim($json) === '') {
            return [];
        }
        if (strlen($json) > 60000) {
            throw new InvalidArgumentException('attributes');
        }
        try {
            $map = json_decode($json, false, 8, JSON_THROW_ON_ERROR);
        } catch (JsonException $error) {
            throw new InvalidArgumentException($error->getMessage(), 0, $error);
        }
        if (!$map instanceof stdClass) {
            throw new InvalidArgumentException('attributes');
        }
        $profiles = [];
        foreach (get_object_vars($map) as $code => $profile) {
            if (!self::isCode((string) $code) || !$profile instanceof stdClass) {
                throw new InvalidArgumentException((string) $code);
            }
            $profiles[$code] = [];
            $special = in_array($code, Definitions::KEYS, true);
            foreach (get_object_vars($profile) as $key => $value) {
                $profiles[$code][$key] = $special ? self::specialSetting($key, $value, "$code.$key")
                    : self::setting($key, $value, "$code.$key");
            }
        }
        return $profiles;
    }

    private static function setting(string $key, mixed $value, string $path): mixed
    {
        return match ($key) {
            'mode' => self::oneOf($value, ['inherit', 'single', 'any', 'all'], $path),
            'counts' => self::oneOf($value, ['inherit', 'yes', 'no'], $path),
            'swatches' => self::oneOf($value, ['inherit', 'yes', 'no'], $path),
            'display' => self::oneOf($value, self::DISPLAY_MODES, $path),
            'placement' => self::oneOf($value, ['inherit', 'sidebar', 'top', 'both'], $path),
            'expansion' => self::oneOf($value, ['auto', 'desktop', 'always'], $path),
            'sort' => self::oneOf($value, ['inherit', 'position', 'name', 'count'], $path),
            'list_height' => is_int($value) && $value >= 80 && $value <= 1200
                ? $value : throw new InvalidArgumentException($path),
            'list_size' => self::oneOf($value, ['inherit', ...self::LIST_SIZES], $path),
            'visibility' => self::oneOf($value, ['show', 'hide', 'hide_single', 'hide_redundant'], $path),
            'limit', 'search_threshold', 'position', 'top_position', 'side_position' => self::number($value, 0, $path),
            'help_text' => self::plainText($value, 1000, $path),
            'featured', 'option_order', 'include_categories', 'exclude_categories' => self::ids($value, $path),
            'dependencies' => self::dependencies($value, $path),
            default => throw new InvalidArgumentException($path),
        };
    }

    private static function specialSetting(string $key, mixed $value, string $path): mixed
    {
        return match ($key) {
            'enabled' => self::oneOf($value, ['inherit', 'yes', 'no'], $path),
            'label' => self::plainText($value, 255, $path),
            default => self::setting($key, $value, $path),
        };
    }

    private static function isCode(string $code): bool
    {
        return strlen($code) <= Attribute::ATTRIBUTE_CODE_MAX_LENGTH
            && preg_match(Code::VALIDATION_RULE_PATTERN, $code) === 1;
    }

    private static function oneOf(mixed $value, array $choices, string $path): string
    {
        if (!in_array($value, $choices, true)) {
            throw new InvalidArgumentException($path);
        }
        return $value;
    }

    private static function number(mixed $value, int $minimum, string $path): int
    {
        if (!is_int($value) || $value < $minimum) {
            throw new InvalidArgumentException($path);
        }
        return $value;
    }

    private static function plainText(mixed $value, int $limit, string $path): string
    {
        if (!is_string($value) || mb_strlen($value) > $limit) {
            throw new InvalidArgumentException($path);
        }
        return trim($value);
    }

    private static function ids(mixed $value, string $path, int $minimum = 1): array
    {
        if (!is_array($value)) {
            throw new InvalidArgumentException($path);
        }
        foreach ($value as $id) {
            self::number($id, $minimum, $path);
        }
        return array_values(array_unique($value));
    }

    /** @return list<array<string, list<int>>> */
    private static function dependencies(mixed $value, string $path): array
    {
        if (!is_array($value)) {
            throw new InvalidArgumentException($path);
        }
        $groups = [];
        foreach ($value as $index => $group) {
            if (!$group instanceof stdClass || get_object_vars($group) === []) {
                throw new InvalidArgumentException("$path.$index");
            }
            $conditions = [];
            foreach (get_object_vars($group) as $code => $options) {
                if (!self::isCode((string) $code)) {
                    throw new InvalidArgumentException("$path.$index.$code");
                }
                $conditions[$code] = self::ids($options, "$path.$index.$code", 0);
            }
            $groups[] = $conditions;
        }
        return $groups;
    }
}
