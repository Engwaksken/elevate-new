<?php

namespace App\Services\Procurement;

use App\Models\Supplier;
use App\Support\SpreadsheetImport;
use Illuminate\Support\Facades\DB;

/** Bulk supplier upload. New suppliers start as "pending" until they are pre-qualified, as when added one by one. */
class SupplierImporter extends SpreadsheetImport
{
    public static function columns(): array
    {
        return [
            'name' => [true, 'Kampala Stationers Ltd', 'Supplier name; must be new'],
            'category' => [false, 'Stationery', 'What they supply'],
            'registration_number' => [false, '80020001234567', ''],
            'tin' => [false, '1000123456', 'Tax identification number'],
            'contact_person' => [false, 'Jane Doe', ''],
            'phone' => [false, '+256700000000', ''],
            'email' => [false, 'sales@example.com', ''],
            'address' => [false, 'Plot 5 Kampala Road', ''],
            'bank_name' => [false, 'Stanbic Bank', ''],
            'bank_account_name' => [false, 'Kampala Stationers Ltd', ''],
            'bank_account_number' => [false, '9030001234567', 'Stored encrypted'],
        ];
    }

    /** @return array{created: int, errors: array<int, string>} */
    public function import(array $rows): array
    {
        [$headers, $rows, $errors] = $this->prepare($rows, 'supplier');
        if ($errors) {
            return ['created' => 0, 'errors' => $errors];
        }

        $existing = Supplier::pluck('name')->map(fn ($n) => mb_strtolower(trim($n)))->flip();
        $seen = [];
        $records = [];

        foreach ($rows as $index => $row) {
            $line = $index + 2;
            $value = $this->reader($headers, $row);
            $problems = [];
            $record = [];

            foreach (array_keys(self::columns()) as $column) {
                $record[$column] = $value($column);
            }

            $name = $record['name'];
            if (! $name) {
                $problems[] = 'name is required';
            } else {
                $key = mb_strtolower($name);
                if (isset($existing[$key])) {
                    $problems[] = "a supplier called \"{$name}\" already exists";
                } elseif (isset($seen[$key])) {
                    $problems[] = "\"{$name}\" appears twice in the file";
                }
                $seen[$key] = true;
            }
            if ($record['email'] && ! filter_var($record['email'], FILTER_VALIDATE_EMAIL)) {
                $problems[] = "email \"{$record['email']}\" is not valid";
            }
            foreach (['name' => 190, 'category' => 150, 'registration_number' => 100, 'tin' => 100, 'contact_person' => 190, 'phone' => 30, 'email' => 190, 'address' => 255, 'bank_name' => 190, 'bank_account_name' => 190, 'bank_account_number' => 100] as $column => $max) {
                if ($record[$column] !== null && mb_strlen($record[$column]) > $max) {
                    $problems[] = "{$column} is longer than {$max} characters";
                }
            }

            $problems ? $errors[] = $this->rowError($line, $problems) : $records[] = $record;
        }

        if ($errors) {
            return ['created' => 0, 'errors' => $errors];
        }

        DB::transaction(function () use ($records) {
            foreach ($records as $record) {
                Supplier::create([
                    ...collect($record)->except('bank_account_number')->all(),
                    'bank_account_number_encrypted' => $record['bank_account_number'],
                    'status' => 'pending',
                ]);
            }
        });

        return ['created' => count($records), 'errors' => []];
    }
}
