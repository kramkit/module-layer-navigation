<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\Special;

final class Definitions
{
    public const KEYS = ['kk_stock', 'kk_new', 'kk_sale', 'kk_rating'];

    public static function title(string $code): string
    {
        return (string) match ($code) {
            'kk_stock' => __('Availability'),
            'kk_new' => __('New arrivals'),
            'kk_sale' => __('Special offers'),
            'kk_rating' => __('Customer rating'),
        };
    }

    public static function choices(string $code): array
    {
        return match ($code) {
            'kk_stock' => ['in' => __('In stock'), 'out' => __('Out of stock')],
            'kk_new' => [1 => __('New')],
            'kk_sale' => [1 => __('On sale')],
            'kk_rating' => [
                5 => __('5 stars'),
                4 => __('4 stars and up'),
                3 => __('3 stars and up'),
                2 => __('2 stars and up'),
                1 => __('1 star and up'),
            ],
        };
    }

    public static function condition(string $code, string $value, int $day, int $group, bool $quantity = false): array
    {
        if (!isset(self::choices($code)[$value])) {
            throw new \InvalidArgumentException('Unknown filter option');
        }
        if ($code === 'kk_stock' && $quantity) {
            $empty = ['term' => [SalableQuantity::FIELD => true]];
            return $value === 'out'
                ? ['bool' => ['should' => [['term' => ['is_out_of_stock' => 1]], $empty], 'minimum_should_match' => 1]]
                : ['bool' => ['filter' => [['term' => ['is_out_of_stock' => 0]]], 'must_not' => [$empty]]];
        }
        return match ($code) {
            'kk_stock' => ['term' => ['is_out_of_stock' => (int) ($value === 'out')]],
            'kk_sale' => ['term' => ['kramkit_sale_group' => $group]],
            'kk_new' => ['bool' => ['filter' => [
                ['range' => ['kramkit_new_from' => ['lte' => $day]]],
                ['range' => ['kramkit_new_to' => ['gte' => $day]]],
            ]]],
            'kk_rating' => ['range' => ['kramkit_rating' => ['gte' => (int) $value * 20]]],
        };
    }
}
