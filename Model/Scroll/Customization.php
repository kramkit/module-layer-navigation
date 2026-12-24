<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\Scroll;

final class Customization
{
    public const FIELDS = [
        'page_limit', 'automatic_limit', 'background', 'text_color', 'border_color',
        'loader_path', 'list_selector', 'footer_selector',
    ];

    public static function valid(string $key, string $value): bool
    {
        if (!in_array($key, self::FIELDS, true) || strlen($value) > 200) {
            return false;
        }
        if ($value === '') {
            return true;
        }
        return match ($key) {
            'page_limit', 'automatic_limit' => ctype_digit($value)
                && (int) $value >= ($key === 'page_limit' ? 2 : 1) && (int) $value <= 50,
            'background', 'text_color', 'border_color' => (bool) preg_match('/^#[a-f0-9]{6}$/iD', $value),
            'loader_path' => (bool) preg_match('~^(?:[a-z0-9_-]+/)*[a-z0-9_-]+\.(?:gif|png|webp)$~iD', $value),
            default => (bool) preg_match(
                '/^[.#]?[a-z_][a-z0-9_-]*(?:(?:[ ]+>[ ]+|[ ]+|[.#])[.#]?[a-z_][a-z0-9_-]*)*$/iD',
                $value
            ) && !preg_match('/[.#]{2}/', $value),
        };
    }
}
