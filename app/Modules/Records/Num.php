<?php

namespace App\Modules\Records;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/** Sums as people do them on paper: exact decimals, and half a paisa goes up. */
final class Num
{
    public static function round(mixed $value, int $places = 2): int|float
    {
        return self::plain(self::of($value)->toScale($places, RoundingMode::HalfUp));
    }

    public static function times(int|float|null $a, int|float|null $b, int $places = 2): int|float
    {
        return self::plain(self::of($a)->multipliedBy(self::of($b))->toScale($places, RoundingMode::HalfUp));
    }

    public static function percent(int|float|null $of, int|float|null $rate): int|float
    {
        return self::plain(self::of($of)->multipliedBy(self::of($rate))->dividedBy(100, 2, RoundingMode::HalfUp));
    }

    public static function share(int|float|null $a, int|float|null $b, int $places = 4): int|float|null
    {
        return (float) $b === 0.0 ? null : self::plain(self::of($a)->dividedBy(self::of($b), $places, RoundingMode::HalfUp));
    }

    /** @param iterable<int|float|string|null> $values */
    public static function sum(iterable $values, int $places = 2): int|float
    {
        $sum = BigDecimal::zero();
        foreach ($values as $value) {
            $sum = $sum->plus(self::of($value));
        }

        return self::plain($sum->toScale($places, RoundingMode::HalfUp));
    }

    private static function of(mixed $value): BigDecimal
    {
        return BigDecimal::of(is_float($value) ? rtrim(rtrim(number_format($value, 8, '.', ''), '0'), '.') : (string) ($value ?? 0));
    }

    private static function plain(BigDecimal $value): int|float
    {
        $float = $value->toFloat();

        return $float == (int) $float && abs($float) < 1e15 ? (int) $float : $float;
    }
}
