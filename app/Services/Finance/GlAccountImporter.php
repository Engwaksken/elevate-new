<?php

namespace App\Services\Finance;

use App\Models\GlAccount;
use App\Support\SpreadsheetImport;
use Illuminate\Support\Facades\DB;

/** Bulk upload of GL codes (a chart of accounts). */
class GlAccountImporter extends SpreadsheetImport
{
    public static function columns(): array
    {
        return [
            'code' => [true, '5010', 'GL code; must be new'],
            'name' => [true, 'Travel and transport', 'Account name'],
            'category' => [false, 'Programme costs', 'Optional group shown in the dropdown'],
            'description' => [false, 'Fuel, fares and vehicle hire', ''],
        ];
    }

    /** @return array{created: int, errors: array<int, string>} */
    public function import(array $rows): array
    {
        [$headers, $rows, $errors] = $this->prepare($rows, 'GL code');
        if ($errors) {
            return ['created' => 0, 'errors' => $errors];
        }

        $existing = GlAccount::pluck('code')->map(fn ($c) => mb_strtolower(trim($c)))->flip();
        $seen = [];
        $records = [];

        foreach ($rows as $index => $row) {
            $value = $this->reader($headers, $row);
            $record = [];
            foreach (array_keys(self::columns()) as $column) {
                $record[$column] = $value($column);
            }
            $problems = [];

            if (! $record['code']) {
                $problems[] = 'code is required';
            } else {
                $key = mb_strtolower($record['code']);
                if (isset($existing[$key])) {
                    $problems[] = "GL code \"{$record['code']}\" already exists";
                } elseif (isset($seen[$key])) {
                    $problems[] = "\"{$record['code']}\" appears twice in the file";
                }
                $seen[$key] = true;
            }
            if (! $record['name']) {
                $problems[] = 'name is required';
            }
            foreach (['code' => 50, 'name' => 190, 'category' => 100, 'description' => 2000] as $column => $max) {
                if ($record[$column] !== null && mb_strlen($record[$column]) > $max) {
                    $problems[] = "{$column} is longer than {$max} characters";
                }
            }

            $problems ? $errors[] = $this->rowError($index + 2, $problems) : $records[] = $record;
        }

        if ($errors) {
            return ['created' => 0, 'errors' => $errors];
        }

        DB::transaction(fn () => collect($records)->each(fn ($r) => GlAccount::create($r + ['is_active' => true])));

        return ['created' => count($records), 'errors' => []];
    }
}
