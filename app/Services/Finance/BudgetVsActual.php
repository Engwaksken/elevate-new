<?php

namespace App\Services\Finance;

use App\Models\Activity;
use App\Models\BudgetLine;
use App\Models\PaymentVoucher;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Budget vs actual per activity and budget line.
 *  - budget: the budget lines;
 *  - actual: paid vouchers (paid within the period when one is given);
 *  - pending payment: approved vouchers not yet paid;
 *  - committed: approved requisitions and purchases not yet on a voucher;
 *  - variance: budget - actual; burn: actual / budget;
 *  - available: budget - committed - pending - all actual (whole life, not just the period).
 */
class BudgetVsActual
{
    public function __construct(private BudgetBalance $balance) {}

    /** @return array{activities: Collection, totals: array} */
    public function report(array $filters): array
    {
        $from = ! empty($filters['from']) ? Carbon::parse($filters['from'])->startOfDay() : null;
        $to = ! empty($filters['to']) ? Carbon::parse($filters['to'])->endOfDay() : null;

        $activities = Activity::query()
            ->with(['budgetLines', 'workplan:id,title', 'project:id,name,code'])
            ->whereHas('budgetLines', function ($lines) use ($filters) {
                if (! empty($filters['funding_source'])) {
                    $lines->where('funding_source', $filters['funding_source']);
                }
            })
            ->when($filters['workplan_id'] ?? null, fn ($q, $id) => $q->where('workplan_id', $id))
            ->when($filters['project_id'] ?? null, fn ($q, $id) => $q->where('project_id', $id))
            ->when($filters['search'] ?? null, fn ($q, $s) => $q->where(fn ($w) => $w->where('title', 'like', "%{$s}%")->orWhere('activity_code', 'like', "%{$s}%")))
            ->orderBy('activity_code')->orderBy('title')->get();

        $lines = $activities->flatMap->budgetLines
            ->when(! empty($filters['funding_source']), fn ($c) => $c->where('funding_source', $filters['funding_source']))
            ->values();
        $ids = $lines->pluck('id');
        $positions = $this->balance->lines($lines);

        $paid = PaymentVoucher::whereIn('budget_line_id', $ids)->where('status', 'paid')
            ->when($from, fn ($q) => $q->where('paid_at', '>=', $from))
            ->when($to, fn ($q) => $q->where('paid_at', '<=', $to))
            ->groupBy('budget_line_id')->selectRaw('budget_line_id, sum(amount) as total')->pluck('total', 'budget_line_id');
        $pending = PaymentVoucher::whereIn('budget_line_id', $ids)->where('status', 'approved')
            ->groupBy('budget_line_id')->selectRaw('budget_line_id, sum(amount) as total')->pluck('total', 'budget_line_id');

        $lineRow = function (BudgetLine $line) use ($positions, $paid, $pending) {
            $budget = (float) $line->amount;
            $actual = (float) ($paid[$line->id] ?? 0);

            return [
                'line' => $line, 'budget' => $budget, 'actual' => $actual, 'pending' => (float) ($pending[$line->id] ?? 0),
                'committed' => $positions[$line->id]['committed'] ?? 0.0, 'available' => $positions[$line->id]['available'] ?? $budget,
                'variance' => round($budget - $actual, 2), 'burn' => $budget > 0 ? round($actual / $budget * 100, 1) : null,
            ];
        };

        $rows = $activities->map(function (Activity $activity) use ($lines, $lineRow) {
            $lineRows = $lines->where('activity_id', $activity->id)->map($lineRow)->values();
            $sum = fn ($key) => round($lineRows->sum($key), 2);
            $budget = $sum('budget');
            $actual = $sum('actual');

            return [
                'activity' => $activity, 'lines' => $lineRows, 'currency' => $lineRows->first()['line']->currency ?? 'UGX',
                'budget' => $budget, 'actual' => $actual, 'pending' => $sum('pending'), 'committed' => $sum('committed'), 'available' => $sum('available'),
                'variance' => round($budget - $actual, 2), 'burn' => $budget > 0 ? round($actual / $budget * 100, 1) : null,
            ];
        })->filter(fn ($row) => $row['lines']->isNotEmpty())->values();

        $totals = collect(['budget', 'actual', 'pending', 'committed', 'available', 'variance'])->mapWithKeys(fn ($k) => [$k => round($rows->sum($k), 2)])->all();
        $totals['burn'] = $totals['budget'] > 0 ? round($totals['actual'] / $totals['budget'] * 100, 1) : null;
        $totals['currencies'] = $rows->pluck('currency')->unique()->values()->all();

        return ['activities' => $rows, 'totals' => $totals, 'from' => $from, 'to' => $to];
    }
}
