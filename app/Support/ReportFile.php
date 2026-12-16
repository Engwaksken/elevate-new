<?php

namespace App\Support;

use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Str;

/** PDF and CSV downloads of a finance report (see App\Services\Finance\MonthlyReports for the shape). */
final class ReportFile
{
    /** Longer tables are cut in the PDF (DomPDF runs out of memory on shared hosting); the CSV has every row. */
    public const PDF_ROWS = 250;

    public static function download(string $format, string $title, string $subtitle, array $report)
    {
        $name = Str::slug($title.' '.$subtitle);
        if ($format === 'pdf') {
            foreach ($report['sections'] as &$section) {
                if (($count = count($section['rows'])) > self::PDF_ROWS) {
                    $section['rows'] = array_slice($section['rows'], 0, self::PDF_ROWS);
                    $section['note'] = trim(($section['note'] ?? '').' First '.self::PDF_ROWS.' of '.number_format($count).' rows shown; totals cover all rows. Download the CSV for the full list.');
                }
            }
            unset($section);

            return Pdf::loadView('admin.finance.reports.monthly-pdf', compact('title', 'subtitle', 'report'))->setPaper('a4', 'landscape')->download($name.'.pdf');
        }

        return response()->streamDownload(function () use ($title, $subtitle, $report) {
            $out = fopen('php://output', 'w');
            // Text starting with =, +, - or @ would run as a formula when opened in Excel.
            $put = fn (array $row) => fputcsv($out, array_map(
                fn ($c) => is_string($c) && ! is_numeric($c) && preg_match('/^[=+\-@\t\r]./', $c) ? "'".$c : $c, $row));
            fwrite($out, "\xEF\xBB\xBF");
            $put([$title, $subtitle, 'Generated '.now()->format('d M Y H:i')]);
            foreach ($report['stats'] as $label => $value) {
                $put([$label, $value]);
            }
            foreach ($report['sections'] as $section) {
                $put(['']);
                $put([$section['title']]);
                $put(array_keys($section['columns']));
                foreach ($section['rows'] as $row) {
                    $put($row);
                }
                if ($section['total'] && $section['rows']) {
                    $put($section['total']);
                }
            }
            $put(['']);
            $put([$report['note'] ?? '']);
            fclose($out);
        }, $name.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Numbers with thousands separators, decimals only when there are any; other text unchanged. */
    public static function cell(mixed $value): string
    {
        return is_int($value) || is_float($value) ? number_format($value, fmod((float) $value, 1.0) === 0.0 ? 0 : 2) : (string) $value;
    }
}
