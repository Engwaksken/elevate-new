<?php

namespace App\Services\Assets;

use App\Models\Asset;
use App\Models\AssetCategory;
use App\Models\FundingSource;
use App\Models\Supplier;
use App\Services\AssetCodeService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Bulk asset upload from the downloadable template (CSV or Excel).
 * Every row is checked first; nothing is saved unless every row is valid,
 * so a corrected file can simply be uploaded again.
 */
class AssetImporter
{
    public const MAX_ROWS = 1000;

    /** Template columns: header => [required, example, hint]. */
    public const COLUMNS = [
        'description' => [true, 'Dell Latitude 5440 laptop', 'What the asset is'],
        'category' => [false, 'ICT Equipment', 'Asset category name or code'],
        'asset_tag' => [false, 'TAG-0001', 'Physical tag; must be unique'],
        'brand' => [false, 'Dell', ''],
        'model' => [false, 'Latitude 5440', ''],
        'serial_number' => [false, 'SN123456789', ''],
        'purchase_date' => [false, '2026-01-15', 'YYYY-MM-DD'],
        'purchase_price' => [false, '4500000', 'Numbers only'],
        'currency' => [false, 'UGX', '3-letter code; UGX if blank'],
        'supplier' => [false, '', 'Existing supplier name'],
        'funding_source' => [false, '', 'Active funding source name'],
        'location' => [false, 'Kampala office', ''],
        'condition' => [false, 'good', 'new, good, fair, poor or damaged'],
        'warranty_end_date' => [false, '2028-01-15', 'YYYY-MM-DD'],
        'notes' => [false, '', ''],
    ];

    public const CONDITIONS = ['new', 'good', 'fair', 'poor', 'damaged'];

    public function __construct(private AssetCodeService $codes) {}

    public function templateCsv(): string
    {
        $out = fopen('php://temp', 'r+');
        fputcsv($out, array_keys(self::COLUMNS));
        fputcsv($out, array_column(self::COLUMNS, 1));
        rewind($out);

        return stream_get_contents($out);
    }

    /**
     * @param  array<int, array<int, mixed>>  $rows  first row = headers
     * @return array{created: int, errors: array<int, string>}
     */
    public function import(array $rows): array
    {
        $headers = array_map(fn ($h) => str_replace([' ', '*'], ['_', ''], strtolower(trim((string) $h))), array_shift($rows) ?? []);
        $rows = array_values(array_filter($rows, fn ($row) => collect($row)->filter(fn ($v) => trim((string) $v) !== '')->isNotEmpty()));

        if (! in_array('description', $headers, true)) {
            return ['created' => 0, 'errors' => ['The file has no "description" column. Download the template and keep its header row.']];
        }
        if ($rows === []) {
            return ['created' => 0, 'errors' => ['The file has no asset rows under the header.']];
        }
        if (count($rows) > self::MAX_ROWS) {
            return ['created' => 0, 'errors' => ['Upload at most '.self::MAX_ROWS.' assets at a time.']];
        }

        $categories = AssetCategory::all();
        $suppliers = Supplier::pluck('id', 'name')->mapWithKeys(fn ($id, $name) => [mb_strtolower($name) => $id]);
        $funding = collect(FundingSource::activeNames())->mapWithKeys(fn ($name) => [mb_strtolower($name) => $name]);
        $existingTags = Asset::whereNotNull('asset_tag')->pluck('asset_tag')->map(fn ($t) => mb_strtolower($t))->flip();
        $seenTags = [];
        $errors = [];
        $records = [];

        foreach ($rows as $index => $row) {
            $line = $index + 2; // spreadsheet row number (header is row 1)
            $value = fn (string $column) => ($i = array_search($column, $headers, true)) === false ? null : (trim((string) ($row[$i] ?? '')) ?: null);
            $record = ['description' => $value('description')];
            $problems = [];

            if (! $record['description']) {
                $problems[] = 'description is required';
            }

            if ($category = $value('category')) {
                $match = $categories->first(fn ($c) => mb_strtolower($c->name) === mb_strtolower($category) || ($c->code && mb_strtolower($c->code) === mb_strtolower($category)));
                $match ? $record['asset_category_id'] = $match->id : $problems[] = "unknown category \"{$category}\"";
            }

            if ($tag = $value('asset_tag')) {
                $key = mb_strtolower($tag);
                if (isset($existingTags[$key]) || isset($seenTags[$key])) {
                    $problems[] = "asset tag \"{$tag}\" is already used";
                }
                $seenTags[$key] = true;
                $record['asset_tag'] = $tag;
            }

            foreach (['brand', 'model', 'serial_number', 'location', 'notes'] as $text) {
                $record[$text] = $value($text);
            }

            foreach (['purchase_date', 'warranty_end_date'] as $dateColumn) {
                if (($raw = $value($dateColumn)) !== null) {
                    $date = $this->date($raw);
                    $date ? $record[$dateColumn] = $date : $problems[] = "{$dateColumn} \"{$raw}\" is not a date (use YYYY-MM-DD)";
                }
            }

            if (($price = $value('purchase_price')) !== null) {
                $clean = str_replace([',', ' '], '', $price);
                is_numeric($clean) && (float) $clean >= 0 ? $record['purchase_price'] = (float) $clean : $problems[] = "purchase_price \"{$price}\" is not a number";
            }

            $currency = strtoupper($value('currency') ?? 'UGX');
            preg_match('/^[A-Z]{3}$/', $currency) ? $record['currency'] = $currency : $problems[] = "currency \"{$currency}\" must be a 3-letter code";

            if ($supplier = $value('supplier')) {
                isset($suppliers[mb_strtolower($supplier)]) ? $record['supplier_id'] = $suppliers[mb_strtolower($supplier)] : $problems[] = "unknown supplier \"{$supplier}\"";
            }

            if ($source = $value('funding_source')) {
                isset($funding[mb_strtolower($source)]) ? $record['funding_source'] = $funding[mb_strtolower($source)] : $problems[] = "unknown or inactive funding source \"{$source}\"";
            }

            if ($condition = $value('condition')) {
                in_array(strtolower($condition), self::CONDITIONS, true) ? $record['condition'] = strtolower($condition) : $problems[] = "condition must be one of ".implode(', ', self::CONDITIONS);
            }

            if ($problems) {
                $errors[] = "Row {$line}: ".implode('; ', $problems).'.';
            }
            $records[] = $record;
        }

        if ($errors) {
            return ['created' => 0, 'errors' => array_slice($errors, 0, 50)];
        }

        DB::transaction(function () use ($records) {
            foreach ($records as $record) {
                Asset::create(array_filter($record, fn ($v) => $v !== null) + ['asset_code' => $this->codes->next(), 'status' => 'available']);
            }
        });

        return ['created' => count($records), 'errors' => []];
    }

    private function date(string $raw): ?string
    {
        if (is_numeric($raw) && (float) $raw > 20000 && (float) $raw < 80000) {
            // Excel serial date
            return Carbon::create(1899, 12, 30)->addDays((int) $raw)->toDateString();
        }
        foreach (['Y-m-d', 'd/m/Y', 'd-m-Y', 'm/d/Y', 'd M Y', 'j M Y'] as $format) {
            try {
                $date = Carbon::createFromFormat('!'.$format, $raw);
                if ($date && $date->format($format) === $raw) {
                    return $date->toDateString();
                }
            } catch (\Throwable) {
                // try the next format
            }
        }

        return null;
    }
}
