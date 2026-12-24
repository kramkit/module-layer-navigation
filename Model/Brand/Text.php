<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\Brand;

final class Text
{
    private const PLACEHOLDERS = [
        '{brand}', '{brand_name}', '{title}', '{description}', '{short_description}', '{count}',
        '{small_image}', '{image}',
    ];

    public static function valid(string $template): bool
    {
        preg_match_all('/\{[a-z][a-z_0-9]*\}/i', $template, $matches);
        return strlen($template) <= 1000 && array_diff($matches[0], self::PLACEHOLDERS) === [];
    }

    public static function tooltip(string $template, array $brand): array
    {
        $parts = [];
        foreach (preg_split('/(\{image\}|\{small_image\})/', $template, -1, PREG_SPLIT_DELIM_CAPTURE) as $part) {
            $field = trim($part, '{}');
            if ($part === '{image}' || $part === '{small_image}') {
                if (!empty($brand[$field])) {
                    $parts[] = [
                        'image' => $brand[$field],
                        'alt' => $brand[$field === 'image' ? 'alt' : 'small_alt'] ?? '',
                    ];
                }
                continue;
            }
            $text = self::replace($part, $brand);
            if ($text !== '') {
                $parts[] = ['text' => $text];
            }
        }
        return $parts;
    }

    public static function render(string $template, array $brand): string
    {
        return trim(self::replace($template, $brand));
    }

    private static function replace(string $template, array $brand): string
    {
        return strtr($template, [
            '{brand}' => (string) ($brand['label'] ?? ''),
            '{brand_name}' => (string) ($brand['label'] ?? ''),
            '{title}' => (string) ($brand['label'] ?? ''),
            '{short_description}' => (string) ($brand['short_description'] ?? $brand['description'] ?? ''),
            '{small_image}' => (string) ($brand['small_image'] ?? ''),
            '{image}' => (string) ($brand['image'] ?? ''),
            '{description}' => (string) ($brand['description'] ?? ''),
            '{count}' => (string) max(0, (int) ($brand['count'] ?? 0)),
        ]);
    }
}
