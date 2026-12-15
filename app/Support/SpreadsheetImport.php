<?php

namespace App\Support;

/**
 * Shared plumbing for "download the template, fill it in, upload it" bulk imports
 * (users, suppliers, budget lines). Each importer lists its COLUMNS as
 * header => [required, example, hint] and checks every row before anything is saved,
 * so a file with a problem changes nothing and can be fixed and uploaded again.
 */
abstract class SpreadsheetImport
{
    public const MAX_ROWS = 1000;

    /** @return array<string, array{0: bool, 1: string, 2: string}> */
    abstract public static function columns(): array;

    public static function templateCsv(): string
    {
        $out = fopen('php://temp', 'r+');
        fputcsv($out, array_keys(static::columns()));
        fputcsv($out, array_column(static::columns(), 1));
        rewind($out);

        return stream_get_contents($out);
    }

    /** CSV download response with a BOM so Excel reads UTF-8 correctly. */
    public static function templateDownload(string $filename)
    {
        return response()->streamDownload(
            fn () => print("\xEF\xBB\xBF".static::templateCsv()),
            $filename,
            ['Content-Type' => 'text/csv; charset=UTF-8']
        );
    }

    /**
     * Normalise the sheet: snake_case headers, blank rows dropped, row limit and required headers checked.
     *
     * @param  array<int, array<int, mixed>>  $rows  first row = headers
     * @return array{0: array<int, string>, 1: array<int, array<int, mixed>>, 2: array<int, string>}  [headers, rows, errors]
     */
    protected function prepare(array $rows, string $noun): array
    {
        $headers = array_map(
            fn ($h) => trim(preg_replace('/[^a-z0-9]+/', '_', str_replace('*', '', strtolower(trim((string) $h)))), '_'),
            array_shift($rows) ?? []
        );
        $rows = array_values(array_filter($rows, fn ($row) => collect($row)->filter(fn ($v) => trim((string) $v) !== '')->isNotEmpty()));

        $missing = collect(static::columns())->filter(fn ($c) => $c[0])->keys()->diff($headers)->values()->all();
        if ($missing) {
            return [$headers, [], ['The file is missing the column(s) '.implode(', ', $missing).'. Download the template and keep its header row.']];
        }
        if ($rows === []) {
            return [$headers, [], ["The file has no {$noun} rows under the header."]];
        }
        if (count($rows) > static::MAX_ROWS) {
            return [$headers, [], ['Upload at most '.static::MAX_ROWS." {$noun} rows at a time."]];
        }

        return [$headers, $rows, []];
    }

    /** Reader for one row: $value('email') returns the trimmed cell or null. */
    protected function reader(array $headers, array $row): \Closure
    {
        return function (string $column) use ($headers, $row): ?string {
            $i = array_search($column, $headers, true);
            if ($i === false) {
                return null;
            }
            $cell = trim((string) ($row[$i] ?? ''));

            return $cell === '' ? null : $cell;
        };
    }

    /** "4,500,000" / "4500000" -> 4500000.0; null when not a non-negative number. */
    protected function number(?string $raw): ?float
    {
        if ($raw === null) {
            return null;
        }
        $clean = str_replace([',', ' '], '', $raw);

        return is_numeric($clean) && (float) $clean >= 0 ? (float) $clean : null;
    }

    /** Split "Finance; HR" or "Finance, HR" into trimmed parts. */
    protected function list(?string $raw): array
    {
        return $raw === null ? [] : array_values(array_filter(array_map('trim', preg_split('/[;,|]/', $raw))));
    }

    protected function rowError(int $line, array $problems): string
    {
        return 'Row '.$line.': '.implode('; ', $problems).'.';
    }
}
