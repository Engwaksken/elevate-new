<?php

namespace App\Services\Planning;

/** Plans run January to December; from December, people plan the year ahead. */
final class PlanningYear
{
    public static function current(): int
    {
        return now()->month === 12 ? now()->year + 1 : now()->year;
    }
}
