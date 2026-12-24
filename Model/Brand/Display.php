<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\Brand;

final class Display
{
    public static function options(array $input, bool $slider): array
    {
        return [
            'title' => mb_substr(trim((string) ($input['title'] ?? '')), 0, 255),
            'columns' => self::number($input, 'columns', $slider ? 4 : 0, 8),
            'width' => self::number($input, 'width', 0, 2400),
            'image_width' => max(1, self::number($input, 'image_width', 120, 800)),
            'image_height' => max(1, self::number($input, 'image_height', 80, 800)),
            'background' => self::color($input['background'] ?? ''),
            'color' => self::color($input['color'] ?? ''),
            'logos' => self::flag($input, 'logos', true),
            'labels' => self::flag($input, 'labels', true),
            'counts' => self::flag($input, 'counts', !$slider),
            'search' => self::flag($input, 'search', !$slider),
            'alphabet' => self::flag($input, 'alphabet', !$slider),
            'empty_letters' => self::flag($input, 'empty_letters', false),
            'arrows' => self::flag($input, 'arrows', true),
            'pagination' => self::flag($input, 'pagination', true),
            'drag' => self::flag($input, 'drag', false),
            'loop' => self::flag($input, 'loop', false),
            'autoplay_seconds' => self::number($input, 'autoplay_seconds', 0, 120),
            'sort' => ($input['sort'] ?? '') === 'name' ? 'name' : 'position',
        ];
    }

    private static function number(array $input, string $key, int $default, int $max): int
    {
        $value = (string) ($input[$key] ?? '');
        return ctype_digit($value) ? min((int) $value, $max) : $default;
    }

    private static function flag(array $input, string $key, bool $default): bool
    {
        return isset($input[$key]) ? (string) $input[$key] === '1' : $default;
    }

    private static function color(string $value): ?string
    {
        return preg_match('/^#[0-9a-f]{6}$/iD', $value) ? $value : null;
    }
}
