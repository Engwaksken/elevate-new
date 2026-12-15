<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * Automatic employee numbers: EMP-0001, EMP-0002, ...
 *
 * The next number follows the highest EMP- number in use, so numbers typed
 * by hand in another format never collide and are never renumbered.
 */
final class EmployeeNumber
{
    public const PREFIX = 'EMP-';

    public const PAD = 4;

    public static function next(): string
    {
        $highest = DB::table('employees')
            ->where('employee_number', 'like', self::PREFIX.'%')
            ->pluck('employee_number')
            ->map(fn ($number) => substr((string) $number, strlen(self::PREFIX)))
            ->filter(fn ($suffix) => ctype_digit($suffix))
            ->map(fn ($suffix) => (int) $suffix)
            ->max() ?? 0;

        return self::PREFIX.str_pad((string) ($highest + 1), self::PAD, '0', STR_PAD_LEFT);
    }
}
