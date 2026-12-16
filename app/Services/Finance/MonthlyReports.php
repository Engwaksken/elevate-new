<?php

namespace App\Services\Finance;

use App\Models\AuditLog;
use App\Models\BankReconciliation;
use App\Models\BudgetLine;
use App\Models\FinanceRequisition;
use App\Models\GlAccount;
use App\Models\PaymentVoucher;
use App\Models\PurchaseOrder;
use App\Models\PurchaseRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Monthly finance reports. Each returns the same shape, shown by one page, PDF and CSV:
 *  stats:    [label => value]
 *  sections: [['title', 'note', 'columns' => [label => is number?], 'rows' => [[...]], 'total' => [...]|null]]
 * Every report covers one currency, so totals never mix currencies.
 */
class MonthlyReports
{
    public const REPORTS = [
        'monthly-finance' => ['Monthly finance report', 'What was paid in the month, by category, GL code, activity and method, and what is still owed.'],
        'monthly-budget' => ['Monthly budget report', 'Budget planned for the month against what was paid, for each budget line.'],
        'budget-monitoring' => ['Budget monitoring report', 'Spending to date against budget and time used, with lines that need attention first.'],
        'audit' => ['Finance audit report', 'Control checks on payments and the records to review.'],
    ];

    /** Audit log modules written by the finance, payroll and purchasing screens. */
    private const AUDIT_MODULES = ['budget_lines', 'concept_notes', 'finance_requisitions', 'payment_vouchers', 'payment_acknowledgements', 'payroll', 'bank_reconciliations', 'procurement_evaluations', 'purchase_orders'];

    private const AUDIT_LIMIT = 1000;

    public function __construct(private BudgetBalance $balance) {}

    /** @param bool $activityLog include who did what in the audit report (see FinanceAccess::canSeeActivityLog) */
    public function build(string $report, Carbon $from, Carbon $to, string $currency, bool $activityLog = false): array
    {
        $from = $from->copy()->startOfMonth();
        $to = $to->copy()->endOfMonth();

        return match ($report) {
            'monthly-finance' => $this->finance($from, $to, $currency),
            'monthly-budget' => $this->budget($from, $to, $currency),
            'budget-monitoring' => $this->monitoring($to, $currency),
            'audit' => $this->audit($from, $to, $currency, $activityLog),
        };
    }

    private function finance(Carbon $from, Carbon $to, string $currency): array
    {
        $paid = $this->paid($currency)->whereBetween('paid_at', [$from, $to])->with('budgetLine.activity:id,title,activity_code')->orderBy('paid_at')->get();
        $total = $this->sum($paid, 'amount');
        $previousStart = $from->copy()->subMonthNoOverflow()->startOfMonth();
        $previous = round((float) $this->paid($currency)->whereBetween('paid_at', [$previousStart, $previousStart->copy()->endOfMonth()])->sum('amount'), 2);
        // As at month end: approved by then and not paid until later, if at all.
        $owed = PaymentVoucher::where('currency', $currency)->whereIn('status', ['approved', 'paid'])->where('approved_at', '<=', $to)
            ->where(fn ($q) => $q->whereNull('paid_at')->orWhere('paid_at', '>', $to))->orderBy('voucher_date')->get();
        $gl = GlAccount::pluck('name', 'code');

        $group = function (string $title, string $label, callable $key) use ($paid, $total) {
            $rows = $paid->groupBy($key)->map(fn ($v, $k) => [(string) $k, $v->count(), $this->sum($v, 'amount'), $this->percent($v->sum('amount'), $total)])
                ->sortByDesc(2)->values()->all();

            return $this->section($title, [$label => false, 'Payments' => true, 'Amount' => true, 'Share' => true], $rows, ['Total', $paid->count(), $total, $total > 0 ? '100%' : '-']);
        };
        $requisitions = FinanceRequisition::where('currency', $currency)->whereBetween('submitted_at', [$from, $to])->get();
        $orders = PurchaseOrder::where('currency', $currency)->whereDate('order_date', '>=', $from)->whereDate('order_date', '<=', $to)->where('status', '!=', 'cancelled')->get();

        return [
            'stats' => [
                'Paid in the month' => $total, 'Paid the month before' => $previous, 'Change' => round($total - $previous, 2),
                'Payroll paid' => $this->sum($paid->whereNotNull('payroll_run_id'), 'amount'), 'Approved, unpaid at month end' => $this->sum($owed, 'amount'),
            ],
            'sections' => [
                $group('Payments by budget category', 'Category', fn ($v) => $v->budgetLine ? ($v->budgetLine->category ?: 'Uncategorised') : 'No budget line'),
                $group('Payments by GL code', 'GL code', fn ($v) => $v->gl_code ? trim($v->gl_code.' '.($gl[$v->gl_code] ?? '')) : 'No GL code'),
                $group('Payments by activity', 'Activity', fn ($v) => $v->budgetLine?->activity?->title ?? 'No activity'),
                $group('Payments by method', 'Method', fn ($v) => PaymentVoucher::METHODS[$v->payment_method] ?? $v->payment_method),
                $this->section('Requests and orders raised in the month', ['Type' => false, 'Number' => true, 'Amount' => true], [
                    ['Requisitions submitted', $requisitions->count(), $this->sum($requisitions, 'amount')],
                    ['Purchase orders issued', $orders->count(), $this->sum($orders, 'total_amount')],
                ]),
                $this->section('Payments made', ['Date' => false, 'Voucher' => false, 'Payee' => false, 'Description' => false, 'Reference' => false, 'Amount' => true],
                    $paid->map(fn ($v) => [$v->paid_at->format('d M Y'), $v->voucher_number, $v->payee_name, $v->description, $v->payment_reference ?: '-', (float) $v->amount])->all(), ['Total', '', '', '', '', $total]),
                $this->section('Approved but not paid at month end', ['Voucher date' => false, 'Voucher' => false, 'Payee' => false, 'Amount' => true],
                    $owed->map(fn ($v) => [$v->voucher_date->format('d M Y'), $v->voucher_number, $v->payee_name, (float) $v->amount])->all(), ['Total', '', '', $this->sum($owed, 'amount')]),
            ],
            'note' => 'Covers payments recorded on vouchers. Income is not recorded in this system, so this is not an income statement.',
        ];
    }

    private function budget(Carbon $from, Carbon $to, string $currency): array
    {
        $lines = $this->lines($currency);
        $month = $this->paidByLine($lines, $from, $to);
        $toDate = $this->paidByLine($lines, null, $to);
        $rows = $unscheduled = [];
        foreach ($lines as $line) {
            $actual = (float) ($month[$line->id] ?? 0);
            $dates = $this->dates($line);
            if (! $dates) {
                $unscheduled[] = [$this->activityLabel($line), $line->label(), (float) $line->amount, $actual, (float) ($toDate[$line->id] ?? 0)];

                continue;
            }
            [$start, $end] = $dates;
            $months = $this->months($start, $end);
            $running = $from->gte($start->copy()->startOfMonth()) && $from->lte($end);
            if (! $running && $actual == 0.0) {
                continue;
            }
            $planned = $running ? round((float) $line->amount / $months, 2) : 0.0;
            $elapsed = $to->lt($start) ? 0 : min($months, $this->months($start, $to));
            $rows[] = [$this->activityLabel($line), $line->label(), (float) $line->amount, $planned, $actual, round($planned - $actual, 2), round((float) $line->amount * $elapsed / $months, 2), (float) ($toDate[$line->id] ?? 0)];
        }
        $sum = fn (array $r, int $i) => round(array_sum(array_column($r, $i)), 2);
        $unbudgeted = round((float) $this->paid($currency)->whereNull('budget_line_id')->whereBetween('paid_at', [$from, $to])->sum('amount'), 2);

        return [
            'stats' => [
                'Planned for the month' => $sum($rows, 3), 'Paid in the month' => round($sum($rows, 4) + $sum($unscheduled, 3) + $unbudgeted, 2),
                'Variance on scheduled lines' => $sum($rows, 5), 'Paid without a budget line' => $unbudgeted,
            ],
            'sections' => array_values(array_filter([
                $this->section('Budget for the month', ['Activity' => false, 'Budget line' => false, 'Total budget' => true, 'Planned' => true, 'Paid' => true, 'Variance' => true, 'Planned to date' => true, 'Paid to date' => true], $rows,
                    ['Total', '', $sum($rows, 2), $sum($rows, 3), $sum($rows, 4), $sum($rows, 5), $sum($rows, 6), $sum($rows, 7)]),
                $unscheduled ? $this->section('Budget lines without dates', ['Activity' => false, 'Budget line' => false, 'Total budget' => true, 'Paid in the month' => true, 'Paid to date' => true], $unscheduled,
                    ['Total', '', $sum($unscheduled, 2), $sum($unscheduled, 3), $sum($unscheduled, 4)], 'Add start and end dates to the activity or its workplan to plan these by month.') : null,
            ])),
            'note' => 'Planned = the budget line spread evenly over the months of its activity (or its workplan, if the activity has no dates). Variance = planned - paid.',
        ];
    }

    private function monitoring(Carbon $to, string $currency): array
    {
        $lines = $this->lines($currency);
        $spent = $this->paidByLine($lines, null, $to);
        $position = $this->balance->lines($lines);
        $order = ['Overspent' => 0, 'Spending too fast' => 1, 'Behind plan' => 2, 'No dates' => 3, 'Not started' => 4, 'On track' => 5];

        $rows = $lines->map(function (BudgetLine $line) use ($spent, $position, $to) {
            $budget = (float) $line->amount;
            $paid = (float) ($spent[$line->id] ?? 0);
            $available = $position[$line->id]['available'];
            $burn = $budget > 0 ? $paid / $budget * 100 : ($paid > 0 ? 100.0 : 0.0);
            $elapsed = null;
            if ($dates = $this->dates($line)) {
                [$start, $end] = $dates;
                $days = max(1, $start->diffInDays($end->copy()->endOfDay()));
                $elapsed = $to->lte($start) ? 0.0 : min(100.0, $start->diffInDays($to) / $days * 100);
            }
            $status = match (true) {
                $available < 0 || $paid > $budget + 0.001 => 'Overspent',
                $elapsed === null => 'No dates',
                $burn > $elapsed + 20 => 'Spending too fast',
                $elapsed <= 0.0 => 'Not started',
                $burn < $elapsed - 30 => 'Behind plan',
                default => 'On track',
            };

            return [$status, $this->activityLabel($line), $line->label(), $budget, $paid, round($budget - $paid, 2), $available, round($burn, 1).'%', $elapsed === null ? '-' : round($elapsed).'%'];
        })->sortBy(fn ($r) => $order[$r[0]])->values();

        $columns = ['Status' => false, 'Activity' => false, 'Budget line' => false, 'Budget' => true, 'Paid to date' => true, 'Unspent' => true, 'Available now' => true, 'Spent' => true, 'Time used' => true];
        $total = fn (Collection $r) => ['Total', '', '', $this->sum($r, 3), $this->sum($r, 4), $this->sum($r, 5), $this->sum($r, 6), $this->percent($r->sum(4), $r->sum(3)), ''];
        [$attention, $fine] = $rows->partition(fn ($r) => $order[$r[0]] <= 2);

        return [
            'stats' => [
                'Budget' => $this->sum($rows, 3), 'Paid to date' => $this->sum($rows, 4), 'Available now' => $this->sum($rows, 6),
                'Lines needing attention' => $attention->count(), 'Lines overspent' => $rows->where(0, 'Overspent')->count(),
            ],
            'sections' => [
                $this->section('Needs attention', $columns, $attention->values()->all(), $total($attention)),
                $this->section('Other budget lines', $columns, $fine->values()->all(), $total($fine)),
            ],
            'note' => 'Paid to date is up to the end of the month chosen. Available now also takes off approved vouchers, requisitions and purchases, as of today. '
                .'Overspent: nothing left, or paid above budget. Spending too fast: the share spent is more than 20 points ahead of the time used. Behind plan: more than 30 points behind.',
        ];
    }

    private function audit(Carbon $from, Carbon $to, string $currency, bool $activityLog): array
    {
        $paid = $this->paid($currency)->whereBetween('paid_at', [$from, $to])->with(['preparer:id,name', 'approver:id,name'])->orderBy('paid_at')->get();
        $repeated = $this->paid($currency)->whereIn('payment_reference', $paid->pluck('payment_reference')->filter()->unique()->values())
            ->groupBy('payment_reference')->havingRaw('count(*) > 1')->pluck('payment_reference')->all();
        $checks = $exceptions = [];
        $check = function (string $name, iterable $found, callable $describe) use (&$exceptions, &$checks) {
            $found = collect($found);
            $checks[] = [$name, $found->count(), $found->isEmpty() ? 'Passed' : 'Review'];
            foreach ($found as $item) {
                $exceptions[] = [$name, ...$describe($item)];
            }
        };
        $voucher = fn ($v) => [$v->voucher_number, $v->payee_name.' · prepared by '.($v->preparer?->name ?? '-').', approved by '.($v->approver?->name ?? '-'), (float) $v->amount];

        $check('Prepared and approved by the same person', $paid->filter(fn ($v) => $v->prepared_by && (int) $v->prepared_by === (int) $v->approved_by), $voucher);
        $check('Paid without a recorded approval', $paid->filter(fn ($v) => ! $v->approved_by || ! $v->approved_at), $voucher);
        $check('Paid without a budget line', $paid->whereNull('budget_line_id'), $voucher);
        $check('Paid without a payment reference', $paid->filter(fn ($v) => blank($v->payment_reference)), $voucher);
        $check('Payment reference used more than once', $paid->filter(fn ($v) => in_array($v->payment_reference, $repeated, true)), $voucher);
        $check('Same payee and amount paid more than once', $paid->groupBy(fn ($v) => mb_strtolower($v->payee_name).'|'.$v->amount)->filter(fn ($g) => $g->count() > 1)->flatten(1), $voucher);

        $advances = FinanceRequisition::with(['acknowledgements', 'requester:id,name'])->where('type', 'cash_advance')->where('currency', $currency)
            ->whereHas('vouchers', fn ($q) => $q->where('status', 'paid')->whereBetween('paid_at', [$from, $to]))->get()
            ->filter(fn ($r) => $r->accountedAmount() + 0.001 < (float) $r->amount);
        $check('Cash advance not fully accounted for', $advances, fn ($r) => [$r->requisition_number, $r->requester?->name.' · verified so far '.number_format($r->accountedAmount(), 2), (float) $r->amount]);

        $lines = $this->lines($currency);
        $position = $this->balance->lines($lines);
        $check('Budget line overspent (as of today)', $lines->filter(fn ($l) => $position[$l->id]['available'] < 0), fn ($l) => [$l->label(), $this->activityLabel($l), abs($position[$l->id]['available'])]);

        $signedOff = BankReconciliation::where('currency', $currency)->where('status', 'completed')->pluck('period');
        $byMonth = $paid->groupBy(fn ($v) => $v->paid_at->format('Y-m'));
        $check('Month with payments but no signed-off reconciliation', $byMonth->keys()->diff($signedOff), fn ($p) => [$p, 'No bank reconciliation signed off', $this->sum($byMonth[$p], 'amount')]);

        $report = [
            'stats' => ['Payments checked' => $paid->count(), 'Value checked' => $this->sum($paid, 'amount'), 'Items to review' => count($exceptions)],
            'sections' => [
                $this->section('Control checks', ['Check' => false, 'Found' => true, 'Result' => false], $checks),
                $this->section('Items to review', ['Check' => false, 'Record' => false, 'Details' => false, 'Amount' => true], $exceptions),
            ],
            'note' => 'A check marked Review is a prompt to look at the records, not proof of a mistake.',
        ];
        if (! $activityLog) {
            return $report;
        }

        $logs = fn () => AuditLog::query()->whereBetween('occurred_at', [$from, $to])
            ->where(fn ($q) => $q->whereIn('module', self::AUDIT_MODULES)->orWhereIn('auditable_type', [PurchaseOrder::class, PurchaseRequest::class]));
        $count = $logs()->count();
        $people = $logs()->with('user:id,name')->selectRaw('user_id, count(*) as actions')->groupBy('user_id')->orderByDesc('actions')->get();
        $entries = $logs()->with(['user:id,name', 'auditable'])->latest('occurred_at')->latest('id')->limit(self::AUDIT_LIMIT)->get();

        $report['stats']['Recorded actions'] = $count;
        $report['sections'][] = $this->section('Actions by person', ['Person' => false, 'Actions' => true], $people->map(fn ($l) => [$l->user?->name ?? 'System', (int) $l->actions])->all());
        $report['sections'][] = $this->section('Activity log', ['When' => false, 'Person' => false, 'Area' => false, 'Action' => false, 'Record' => false, 'Change' => false],
            $entries->map(fn ($l) => [$l->occurred_at->format('d M Y H:i'), $l->user?->name ?? 'System', $this->words($l->module), $this->words($l->action), $this->recordLabel($l), $this->change($l)])->all(),
            null, $count > self::AUDIT_LIMIT ? 'Showing the latest '.number_format(self::AUDIT_LIMIT).' of '.number_format($count).' actions. Choose fewer months to see the rest.' : null);
        $report['note'] .= ' The activity log covers all currencies.';

        return $report;
    }

    private function recordLabel(AuditLog $log): string
    {
        $data = array_merge($log->auditable?->getAttributes() ?? [], $log->old_values ?? [], $log->new_values ?? []);
        foreach (['voucher_number', 'requisition_number', 'reference_number', 'reference', 'po_number', 'request_number', 'account_name', 'title', 'description'] as $key) {
            if (filled($data[$key] ?? null) && is_scalar($data[$key])) {
                return Str::limit((string) $data[$key], 60);
            }
        }

        return '#'.$log->auditable_id;
    }

    private function change(AuditLog $log): string
    {
        $old = $log->old_values ?? [];
        $new = $log->new_values ?? [];
        $parts = [];
        foreach (['status' => 'Status', 'amount' => 'Amount', 'total_amount' => 'Amount'] as $key => $label) {
            if (! is_scalar($new[$key] ?? null)) {
                continue;
            }
            $was = $old[$key] ?? null;
            $show = fn ($v) => $key === 'status' ? str_replace('_', ' ', (string) $v) : number_format((float) $v, 2);
            if ($was === null) {
                $parts[] = "{$label}: ".$show($new[$key]);
            } elseif ($was != $new[$key]) {
                $parts[] = "{$label}: ".$show($was).' to '.$show($new[$key]);
            }
        }

        return implode('; ', $parts) ?: '-';
    }

    private function paid(string $currency)
    {
        return PaymentVoucher::query()->where('status', 'paid')->where('currency', $currency);
    }

    /** @return Collection<int, BudgetLine> */
    private function lines(string $currency): Collection
    {
        return BudgetLine::with(['activity:id,title,activity_code,start_date,end_date,workplan_id', 'activity.workplan:id,start_date,end_date'])
            ->where('currency', $currency)->orderBy('activity_id')->orderBy('code')->get();
    }

    private function paidByLine(Collection $lines, ?Carbon $from, Carbon $to): Collection
    {
        return PaymentVoucher::where('status', 'paid')->whereIn('budget_line_id', $lines->pluck('id'))->where('paid_at', '<=', $to)
            ->when($from, fn ($q) => $q->where('paid_at', '>=', $from))
            ->groupBy('budget_line_id')->selectRaw('budget_line_id, sum(amount) as total')->pluck('total', 'budget_line_id');
    }

    /** @return array{0: Carbon, 1: Carbon}|null the activity's dates, else its workplan's */
    private function dates(BudgetLine $line): ?array
    {
        foreach ([$line->activity, $line->activity?->workplan] as $source) {
            if ($source?->start_date && $source->end_date && $source->end_date->gte($source->start_date)) {
                return [$source->start_date->copy(), $source->end_date->copy()];
            }
        }

        return null;
    }

    private function months(Carbon $start, Carbon $end): int
    {
        return ($end->year - $start->year) * 12 + $end->month - $start->month + 1;
    }

    private function activityLabel(BudgetLine $line): string
    {
        return trim(($line->activity?->activity_code ? $line->activity->activity_code.' · ' : '').($line->activity?->title ?? '-'));
    }

    private function words(?string $value): string
    {
        return ucfirst(str_replace('_', ' ', (string) $value));
    }

    private function sum(Collection $rows, string|int $key): float
    {
        return round((float) $rows->sum($key), 2);
    }

    private function percent($part, $whole): string
    {
        return (float) $whole > 0 ? round((float) $part / (float) $whole * 100, 1).'%' : '-';
    }

    private function section(string $title, array $columns, array $rows, ?array $total = null, ?string $note = null): array
    {
        return compact('title', 'columns', 'rows', 'total', 'note');
    }
}
