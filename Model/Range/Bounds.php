<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\Range;

final class Bounds
{
    private const NUMBER = '-?[0-9]{1,12}(?:\.[0-9]{1,4})?';

    public function __construct(public readonly ?string $from, public readonly ?string $to)
    {
    }

    public static function parse(mixed $value, bool $signed): ?self
    {
        if (!is_string($value) || strlen($value) > 37) {
            return null;
        }

        $number = $signed ? self::NUMBER : substr(self::NUMBER, 2);
        if (!preg_match('/^(' . $number . ')?-(' . $number . ')?$/D', $value, $parts, PREG_UNMATCHED_AS_NULL)) {
            return null;
        }

        $from = self::number($parts[1]);
        $to = self::number($parts[2]);
        if ($from === null && $to === null) {
            return null;
        }
        if ($from !== null && $to !== null && self::scaled($from) > self::scaled($to)) {
            [$from, $to] = [$to, $from];
        }

        return new self($from, $to);
    }

    public static function number(mixed $value): ?string
    {
        if (!is_scalar($value) || is_bool($value)) {
            return null;
        }
        $value = (string) $value;
        if (!preg_match('/^' . self::NUMBER . '$/D', $value)) {
            return null;
        }

        $negative = str_starts_with($value, '-');
        [$integer, $fraction] = array_pad(explode('.', ltrim($value, '-'), 2), 2, '');
        $integer = ltrim($integer, '0') ?: '0';
        $fraction = rtrim($fraction, '0');
        $number = $integer . ($fraction !== '' ? '.' . $fraction : '');
        return $negative && $number !== '0' ? '-' . $number : $number;
    }

    private static function scaled(string $value): int
    {
        [$integer, $fraction] = array_pad(explode('.', ltrim($value, '-'), 2), 2, '');
        $scaled = (int) ($integer . str_pad($fraction, 4, '0'));
        return str_starts_with($value, '-') ? -$scaled : $scaled;
    }

    public static function format(float $value): string
    {
        return $value == 0.0 ? '0' : rtrim(rtrim(number_format($value, 4, '.', ''), '0'), '.');
    }

    public function value(): string
    {
        return $this->from . '-' . $this->to;
    }
}
