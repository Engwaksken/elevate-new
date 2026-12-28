<?php

namespace App\Services\Finance;

use App\Models\Activity;
use App\Models\BudgetLine;
use App\Models\FundingSource;
use App\Support\SpreadsheetImport;
use Illuminate\Support\Facades\DB;

/** Bulk budget line upload: many lines for many activities in one sheet. */
class BudgetLineImporter extends SpreadsheetImport
{
    public static function columns(): array
    {
        return [
            'activity' => [true, 'A7', 'Activity code (or exact activity title)'],
            'code' => [false, '7.1', 'Budget line code'],
            'gl_code' => [false, '5010', 'Active code from the GL Codes list'],
            'description' => [true, 'Per diem for field staff', 'What the money is for'],
            'category' => [false, 'Travel & transport', implode(', ', BudgetLine::CATEGORIES)],
            'unit' => [false, 'days', 'e.g. days, people, trips'],
            'quantity' => [false, '6', 'Defaults to 1'],
            'unit_cost' => [true, '150000', 'Numbers only'],
            'frequency' => [false, '1', 'Defaults to 1'],
            'currency' => [false, 'UGX', "3-letter code; the activity's currency if blank"],
            'funding_source' => [false, '', 'Active funding source name'],
            'notes' => [false, '', ''],
        ];
    }

    /**
     * Budget lines for one activity typed into the "Add budget lines" form (several rows at once).
     *
     * @param  array<int, array<string, mixed>>  $lines
     */
    public function createMany(Activity $activity, array $lines, int $userId): int
    {
        return DB::transaction(function () use ($activity, $lines, $userId) {
            foreach ($lines as $line) {
                BudgetLine::create($line + ['activity_id' => $activity->id, 'created_by' => $userId]);
            }
            $this->syncBudgets([$activity->id]);

            return count($lines);
        });
    }

    /** @return array{created: int, activities: int, errors: array<int, string>} */
    public function import(array $rows, int $userId, ?int $workplanId = null): array
    {
        [$headers, $rows, $errors] = $this->prepare($rows, 'budget line');
        if ($errors) {
            return ['created' => 0, 'activities' => 0, 'errors' => $errors];
        }

        $activities = Activity::query()->when($workplanId, fn ($q) => $q->where('workplan_id', $workplanId))
            ->get(['id', 'activity_code', 'title', 'currency', 'workplan_id']);
        $byCode = $activities->filter(fn ($a) => filled($a->activity_code))->groupBy(fn ($a) => mb_strtolower(trim($a->activity_code)));
        $byTitle = $activities->groupBy(fn ($a) => mb_strtolower(trim($a->title)));
        $categories = collect(BudgetLine::CATEGORIES)->mapWithKeys(fn ($c) => [mb_strtolower($c) => $c]);
        $glCodes = \App\Models\GlAccount::where('is_active', true)->pluck('code')->mapWithKeys(fn ($c) => [mb_strtolower($c) => $c]);
        $funding = collect(FundingSource::activeNames())->mapWithKeys(fn ($n) => [mb_strtolower($n) => $n]);
        $records = [];

        foreach ($rows as $index => $row) {
            $line = $index + 2;
            $value = $this->reader($headers, $row);
            $problems = [];
            $record = [];

            $activityRef = $value('activity');
            $matches = $activityRef === null ? collect() : ($byCode->get(mb_strtolower($activityRef)) ?? $byTitle->get(mb_strtolower($activityRef)) ?? collect());
            if ($activityRef === null) {
                $problems[] = 'activity is required';
            } elseif ($matches->isEmpty()) {
                $problems[] = "no activity \"{$activityRef}\"".($workplanId ? ' in the chosen workplan' : '');
            } elseif ($matches->count() > 1) {
                $problems[] = "\"{$activityRef}\" matches {$matches->count()} activities; choose the workplan when uploading";
            } else {
                $record['activity_id'] = $matches->first()->id;
            }

            $record['description'] = $value('description');
            if (! $record['description']) {
                $problems[] = 'description is required';
            } elseif (mb_strlen($record['description']) > 255) {
                $problems[] = 'description is longer than 255 characters';
            }
            $record['code'] = $value('code');
            if ($gl = $value('gl_code')) {
                $glCodes->has(mb_strtolower($gl)) ? $record['gl_code'] = $glCodes[mb_strtolower($gl)] : $problems[] = "unknown or inactive GL code \"{$gl}\"";
            }
            $record['unit'] = $value('unit');
            $record['notes'] = $value('notes');
            foreach (['code' => 50, 'unit' => 50, 'notes' => 2000] as $column => $max) {
                if ($record[$column] !== null && mb_strlen($record[$column]) > $max) {
                    $problems[] = "{$column} is longer than {$max} characters";
                }
            }

            if ($category = $value('category')) {
                $categories->has(mb_strtolower($category)) ? $record['category'] = $categories[mb_strtolower($category)] : $problems[] = "unknown category \"{$category}\"";
            }

            foreach (['unit_cost' => null, 'quantity' => 1, 'frequency' => 1] as $column => $default) {
                $raw = $value($column);
                if ($raw === null) {
                    $default === null ? $problems[] = "{$column} is required" : $record[$column] = $default;
                } else {
                    ($n = $this->number($raw)) !== null ? $record[$column] = $n : $problems[] = "{$column} \"{$raw}\" is not a number";
                }
            }

            $currency = strtoupper((string) $value('currency'));
            if ($currency !== '' && ! preg_match('/^[A-Z]{3}$/', $currency)) {
                $problems[] = "currency \"{$currency}\" should be a 3-letter code";
            }
            $record['currency'] = $currency ?: ($matches->count() === 1 ? ($matches->first()->currency ?: 'UGX') : 'UGX');

            if ($source = $value('funding_source')) {
                $funding->has(mb_strtolower($source)) ? $record['funding_source'] = $funding[mb_strtolower($source)] : $problems[] = "unknown or inactive funding source \"{$source}\"";
            }

            $problems ? $errors[] = $this->rowError($line, $problems) : $records[] = $record;
        }

        if ($errors) {
            return ['created' => 0, 'activities' => 0, 'errors' => $errors];
        }

        DB::transaction(function () use ($records, $userId) {
            foreach ($records as $record) {
                BudgetLine::create($record + ['created_by' => $userId]);
            }
            $this->syncBudgets(array_column($records, 'activity_id'));
        });

        return ['created' => count($records), 'activities' => count(array_unique(array_column($records, 'activity_id'))), 'errors' => []];
    }

    /** An activity's budget is the sum of its lines. */
    private function syncBudgets(array $activityIds): void
    {
        foreach (array_unique($activityIds) as $id) {
            Activity::whereKey($id)->whereHas('workplan', fn ($plan) => $plan->where('level', 'project'))->update(['budget' => BudgetLine::where('activity_id', $id)->sum('amount')]);
        }
    }
}
