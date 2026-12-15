<?php

namespace App\Support;

/** "4,190,000 UGX" -> "Four million one hundred and ninety thousand Uganda Shillings only". */
final class AmountInWords
{
    private const ONES = ['', 'one', 'two', 'three', 'four', 'five', 'six', 'seven', 'eight', 'nine', 'ten', 'eleven', 'twelve', 'thirteen', 'fourteen', 'fifteen', 'sixteen', 'seventeen', 'eighteen', 'nineteen'];
    private const TENS = ['', '', 'twenty', 'thirty', 'forty', 'fifty', 'sixty', 'seventy', 'eighty', 'ninety'];
    private const SCALES = ['', 'thousand', 'million', 'billion', 'trillion'];
    private const CURRENCIES = [
        'UGX' => ['Uganda Shillings', null], 'KES' => ['Kenya Shillings', 'cents'], 'TZS' => ['Tanzania Shillings', null], 'RWF' => ['Rwanda Francs', null],
        'USD' => ['US Dollars', 'cents'], 'EUR' => ['Euros', 'cents'], 'GBP' => ['Pounds Sterling', 'pence'],
    ];

    public static function convert(float|int|string $amount, string $currency = 'UGX'): string
    {
        $amount = round((float) $amount, 2);
        [$name, $minor] = self::CURRENCIES[strtoupper($currency)] ?? [strtoupper($currency), 'cents'];
        $whole = (int) floor($amount);
        $fraction = (int) round(($amount - $whole) * 100);

        $words = self::words($whole).' '.$name;
        if ($fraction > 0 && $minor) {
            $words .= ' and '.self::words($fraction).' '.$minor;
        }

        return ucfirst($words).' only';
    }

    public static function words(int $number): string
    {
        if ($number === 0) {
            return 'zero';
        }
        $parts = [];
        $scale = 0;
        while ($number > 0 && $scale < count(self::SCALES)) {
            $chunk = $number % 1000;
            if ($chunk) {
                $parts[] = trim(self::hundreds($chunk, $scale === 0 && $number >= 1000).' '.self::SCALES[$scale]);
            }
            $number = intdiv($number, 1000);
            $scale++;
        }

        return implode(' ', array_reverse($parts));
    }

    private static function hundreds(int $n, bool $andIfSmall): string
    {
        $out = [];
        if ($n >= 100) {
            $out[] = self::ONES[intdiv($n, 100)].' hundred';
            $n %= 100;
            if ($n) {
                $out[] = 'and';
            }
        } elseif ($andIfSmall && $n) {
            $out[] = 'and';
        }
        if ($n >= 20) {
            $out[] = self::TENS[intdiv($n, 10)].($n % 10 ? '-'.self::ONES[$n % 10] : '');
        } elseif ($n) {
            $out[] = self::ONES[$n];
        }

        return implode(' ', $out);
    }
}
