<?php

namespace App\Support;

use InvalidArgumentException;

/**
 * Money is handled as integer nanodollars everywhere ($1 = 1_000_000_000).
 * These helpers convert to and from the dollar strings Pixelforge and the UI use,
 * without ever going through a float.
 */
class Money
{
    public const NANODOLLARS_PER_DOLLAR = 1_000_000_000;

    /**
     * "12.50" -> 12_500_000_000. Accepts up to 9 decimal places, the precision
     * Pixelforge uses, and rejects anything else rather than guessing.
     */
    public static function parseUsd(string $amount): int
    {
        if (! preg_match('/^(\d+)(?:\.(\d{1,9}))?$/', $amount, $matches)) {
            throw new InvalidArgumentException("Not a valid dollar amount: {$amount}");
        }

        $dollars = (int) $matches[1];
        $fraction = str_pad($matches[2] ?? '', 9, '0'); // ".5" means 500000000 nanodollars

        return $dollars * self::NANODOLLARS_PER_DOLLAR + (int) $fraction;
    }

    /**
     * 57_656_250 -> "$0.0577". Rounds half up, for display only; stored values stay exact.
     */
    public static function formatUsd(int $nanodollars, int $decimals = 4): string
    {
        $sign = $nanodollars < 0 ? '-' : '';
        $nanodollars = abs($nanodollars);

        $step = 10 ** (9 - $decimals);
        $rounded = intdiv($nanodollars + intdiv($step, 2), $step);

        $unitsPerDollar = 10 ** $decimals;
        $dollars = intdiv($rounded, $unitsPerDollar);
        $fraction = str_pad((string) ($rounded % $unitsPerDollar), $decimals, '0', STR_PAD_LEFT);

        return $decimals > 0
            ? "{$sign}\${$dollars}.{$fraction}"
            : "{$sign}\${$dollars}";
    }

    /**
     * Exact decimal string with all 9 places, e.g. "0.046125000", the format
     * GET /v1/usage uses. Handy for comparing our totals with theirs.
     */
    public static function toExactUsd(int $nanodollars): string
    {
        $sign = $nanodollars < 0 ? '-' : '';
        $nanodollars = abs($nanodollars);

        $dollars = intdiv($nanodollars, self::NANODOLLARS_PER_DOLLAR);
        $fraction = str_pad((string) ($nanodollars % self::NANODOLLARS_PER_DOLLAR), 9, '0', STR_PAD_LEFT);

        return "{$sign}{$dollars}.{$fraction}";
    }
}
