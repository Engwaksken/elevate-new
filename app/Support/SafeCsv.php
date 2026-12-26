<?php

namespace App\Support;

use App\Support\Export\TableExporter;

/**
 * fputcsv for files people open in Excel. Text that starts with =, +, - or @ would run as
 * a formula, so anything typed by the public (names, survey answers) is made harmless first.
 */
final class SafeCsv
{
    /** @param resource $handle */
    public static function put($handle, array $row): int|false
    {
        return fputcsv($handle, array_map(fn ($cell) => is_string($cell) ? TableExporter::csvSafe($cell) : $cell, $row));
    }
}
