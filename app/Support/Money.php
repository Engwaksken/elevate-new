<?php

namespace App\Support;

use InvalidArgumentException;

/** Amounts as whole minor units (cents), so adding and comparing them is exact. */
final class Money
{
    /** "1,250.50" -> 125050. More than two decimals is refused rather than rounded. */
    public static function minor(string|int|float|null $amount): int
    {
        if ($amount === null || $amount === '') {
            return 0;
        }
        if (is_float($amount)) {
            $amount = number_format($amount, 2, '.', '');
        }
        $clean = str_replace([',', ' '], '', trim((string) $amount));
        if (! preg_match('/^(-?)(\d{1,15})(?:\.(\d{1,2})0*)?$/', $clean, $m)) {
            throw new InvalidArgumentException('Not an amount.');
        }
        $minor = (int) $m[2] * 100 + (int) str_pad($m[3] ?? '', 2, '0');

        return $m[1] === '-' ? -$minor : $minor;
    }

    /** 125050 -> "1250.50", ready for a decimal column. */
    public static function decimal(int $minor): string
    {
        return ($minor < 0 ? '-' : '').intdiv(abs($minor), 100).'.'.str_pad((string) (abs($minor) % 100), 2, '0', STR_PAD_LEFT);
    }

    public static function show(string|int|float|null $amount, ?string $currency = null): string
    {
        return trim(($currency ? $currency.' ' : '').number_format((float) $amount, 2));
    }
}
