<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\Resolver;

use Magento\Framework\GraphQl\Exception\GraphQlInputException;

final class Pagination
{
    public const MAX_PAGE_SIZE = 50;
    public const MAX_PAGE = 1000;
    public const MAX_SLIDER_SIZE = 24;

    public static function validate(array $args): void
    {
        if (
            ($args['pageSize'] ?? 20) < 1 || ($args['pageSize'] ?? 20) > self::MAX_PAGE_SIZE
            || ($args['currentPage'] ?? 1) < 1 || ($args['currentPage'] ?? 1) > self::MAX_PAGE
        ) {
            throw new GraphQlInputException(
                __('Use pageSize from 1 to %1 and currentPage from 1 to %2.', self::MAX_PAGE_SIZE, self::MAX_PAGE)
            );
        }
        if (isset($args['search']) && mb_strlen($args['search']) > 100) {
            throw new GraphQlInputException(__('Brand search accepts up to 100 characters.'));
        }
        $letter = trim($args['letter'] ?? '');
        if ($letter !== '' && !preg_match('/^(?:\p{L}|#)$/uD', $letter)) {
            throw new GraphQlInputException(__('Use one letter or # as the brand initial.'));
        }
    }

    public static function letter(string $label): string
    {
        $initial = mb_strtoupper(mb_substr($label, 0, 1));
        return preg_match('/^\p{L}$/uD', $initial) ? $initial : '#';
    }

    public static function page(array $items, array $args): array
    {
        $size = $args['pageSize'] ?? 20;
        $page = $args['currentPage'] ?? 1;
        $letter = trim($args['letter'] ?? '');
        $letter = $letter === '' ? '' : self::letter($letter);
        $search = trim($args['search'] ?? '');
        $matching = [];
        $letters = [];
        foreach ($items as $item) {
            if ($search !== '' && mb_stripos($item['label'], $search) === false) {
                continue;
            }
            $letters[$item['letter']] = true;
            if ($letter === '' || $letter === $item['letter']) {
                $matching[] = $item;
            }
        }

        return [
            'items' => array_slice($matching, ($page - 1) * $size, $size),
            'total_count' => count($matching),
            'available_letters' => array_keys($letters),
            'page_info' => [
                'current_page' => $page,
                'page_size' => $size,
                'total_pages' => (int) ceil(count($matching) / $size),
            ],
        ];
    }
}
