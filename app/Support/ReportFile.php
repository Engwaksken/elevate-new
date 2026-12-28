<?php

namespace App\Support;

use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/** PDF, CSV and Excel downloads of a report (see App\Services\Finance\MonthlyReports for the shape). */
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

        if ($format === 'xlsx') {
            return self::excel($name, $title, $subtitle, $report);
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

    /** One sheet with the main figures, then one for each table. */
    private static function excel(string $name, string $title, string $subtitle, array $report)
    {
        $book = new Spreadsheet;
        $sheet = $book->getActiveSheet()->setTitle('Summary');
        // Text is always written as text, so nothing typed by a person can run as a formula.
        $put = function ($sheet, int $line, array $row, bool $bold = false) {
            foreach (array_values($row) as $i => $value) {
                $cell = [$i + 1, $line];
                is_int($value) || is_float($value) ? $sheet->setCellValue($cell, $value) : $sheet->setCellValueExplicit($cell, (string) $value, DataType::TYPE_STRING);
                if ($bold) {
                    $sheet->getStyle($cell)->getFont()->setBold(true);
                }
            }
        };
        $width = function ($sheet, int $columns) {
            for ($i = 1; $i <= $columns; $i++) {
                $longest = 0;
                foreach ($sheet->getColumnIterator(Coordinate::stringFromColumnIndex($i))->current()->getCellIterator() as $cell) {
                    $longest = max($longest, mb_strlen((string) $cell->getValue()));
                }
                $sheet->getColumnDimensionByColumn($i)->setWidth(min(60, max(12, $longest + 2)));
                $sheet->getStyle(Coordinate::stringFromColumnIndex($i))->getAlignment()->setWrapText($longest > 58)->setVertical('top');
            }
        };
        $line = 1;
        $put($sheet, $line++, [$title, $subtitle], true);
        $put($sheet, $line++, ['Generated', now()->format('d M Y H:i')]);
        foreach ($report['stats'] as $label => $value) {
            $put($sheet, $line++, [$label, $value]);
        }
        $put($sheet, $line, ['Note', $report['note'] ?? '']);
        $width($sheet, 2);
        foreach ($report['sections'] as $i => $section) {
            // Excel allows 31 characters, without : \ / ? * [ ]
            $sheet = $book->createSheet()->setTitle(($i + 1).' '.trim(mb_substr(preg_replace('#[:\\\\/?*\\[\\]]#', ' ', $section['title']), 0, 27)));
            $names = array_map(fn ($label, $kind) => $kind === '%' ? $label.' %' : $label, array_keys($section['columns']), $section['columns']);
            $put($sheet, 1, $names, true);
            $line = 2;
            foreach ([...$section['rows'], ...($section['total'] && $section['rows'] ? [$section['total']] : [])] as $row) {
                $put($sheet, $line++, $row);
            }
            $width($sheet, count($names));
            $sheet->freezePane('A2');
        }

        return response()->streamDownload(function () use ($book) {
            (new Xlsx($book))->save('php://output');
            $book->disconnectWorksheets();
        }, $name.'.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    /** Numbers with thousands separators, decimals only when there are any; other text unchanged. */
    public static function cell(mixed $value): string
    {
        return is_int($value) || is_float($value) ? number_format($value, fmod((float) $value, 1.0) === 0.0 ? 0 : 2) : (string) $value;
    }
}
