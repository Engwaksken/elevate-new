<?php

namespace App\Services\Operations;

use App\Models\Activity;
use App\Models\AssetMaintenance;
use App\Models\BudgetLine;
use App\Models\EmploymentContract;
use App\Models\OperationsRecord;
use App\Models\PurchaseOrder;
use App\Models\Risk;
use App\Services\Finance\BudgetBalance;
use Carbon\CarbonInterface;

/**
 * Operations KPIs, worked out from the source records each time. A figure with nothing to measure
 * is null ("No data"), never zero. Figures whose records carry no branch or department always cover
 * the whole organisation and say so (scoped = false).
 */
final class OperationsKpiService
{
    /** Bump when a formula changes; it is kept with every Board snapshot. */
    public const FORMULA_VERSION = 1;

    public function __construct(private BudgetBalance $balance) {}

    /** @return list<array{key:string,label:string,value:float|int|null,unit:string,target:float|int|null,lower:bool,scoped:bool,detail:string,live:bool,url:?string}> */
    public function metrics(CarbonInterface $from, CarbonInterface $to, ?int $branch = null, ?int $department = null): array
    {
        $end = $to->isFuture() ? now() : $to;
        $range = [$from->toDateString(), $to->toDateString()];
        $records = fn () => OperationsRecord::query()->when($branch, fn ($q) => $q->where('branch_id', $branch))->when($department, fn ($q) => $q->where('department_id', $department));

        // Due in the period and already past (or finished): finished by the due date, out of all.
        $onTime = function (array $kinds) use ($records, $from, $end) {
            $rows = $records()->whereIn('kind', $kinds)->whereNotIn('status', ['cancelled', 'rejected'])
                ->whereDate('due_date', '>=', $from->toDateString())->whereDate('due_date', '<=', $end->toDateString())->get(['id', 'due_date', 'completed_at', 'status'])
                ->filter(fn ($r) => $r->completed_at || $r->due_date->lt(today()));

            return [$rows->filter(fn ($r) => $r->completed_at && $r->completed_at->copy()->startOfDay()->lte($r->due_date))->count(), $rows->count()];
        };

        [$reqDone, $reqAll] = $onTime(['admin', 'action']);
        [$oblDone, $oblAll] = $onTime(['obligation']);

        $activities = Activity::where('status', '!=', 'cancelled')->whereDate('end_date', '>=', $range[0])->whereDate('end_date', '<=', $end->toDateString())->get(['id', 'status']);
        $orders = PurchaseOrder::with('receipts:id,purchase_order_id,received_date')->where('status', '!=', 'cancelled')
            ->whereDate('expected_delivery_date', '>=', $range[0])->whereDate('expected_delivery_date', '<=', $end->toDateString())->get()
            ->filter(fn ($o) => in_array($o->status, ['received', 'closed'], true) || $o->expected_delivery_date->lt(today()));
        $delivered = $orders->filter(fn ($o) => in_array($o->status, ['received', 'closed'], true) && $o->receipts->isNotEmpty() && $o->receipts->max('received_date')->lte($o->expected_delivery_date));

        $checks = $records()->where('kind', 'it')->where('status', '!=', 'cancelled')->whereDate('due_date', '>=', $range[0])->whereDate('due_date', '<=', $range[1])->get(['id', 'category', 'check_result', 'downtime_minutes']);
        $backups = $checks->whereIn('category', ['Backup check', 'Restore test'])->whereNotNull('check_result');
        $minutes = max(1, $from->diffInMinutes($end, true));
        $downtime = (int) $checks->where('category', 'Outage')->sum('downtime_minutes');

        [$used, $budget, $share] = $this->budgetUse($from, $to);
        $risks = Risk::active()->count();
        $records_url = fn (array $q) => route('admin.operations.records.index', array_filter($q + ['branch' => $branch, 'department' => $department]));

        return [
            $this->metric('obligations_on_time', 'Compliance obligations met on time', $this->percent($oblDone, $oblAll), '%', "{$oblDone} of {$oblAll} due", scoped: true, url: $records_url(['kind' => 'obligation', 'status' => 'all'])),
            $this->metric('critical_risks', 'High risks still active', $risks ? Risk::active()->ofLevel('high')->count() : (Risk::exists() ? 0 : null), '', "of {$risks} active risks", lower: true, live: true, url: route('admin.risks.index', ['level' => 'high'])),
            $this->metric('workplan_completed', 'Workplan activities due and completed', $this->percent($activities->where('status', 'completed')->count(), $activities->count()), '%', $activities->where('status', 'completed')->count().' of '.$activities->count().' due', url: route('admin.workplans.index')),
            $this->metric('requests_on_time', 'Requests and actions done on time', $this->percent($reqDone, $reqAll), '%', "{$reqDone} of {$reqAll} due", scoped: true, url: $records_url(['status' => 'all'])),
            $this->metric('requests_overdue', 'Requests and actions overdue', $records()->whereIn('kind', ['admin', 'action', 'obligation'])->exists() ? $records()->whereIn('kind', ['admin', 'action', 'obligation'])->overdue()->count() : null, '', 'open now, past the due date', lower: true, scoped: true, live: true, url: $records_url(['status' => 'overdue'])),
            $this->metric('deliveries_on_time', 'Purchase orders delivered on time', $this->percent($delivered->count(), $orders->count()), '%', $delivered->count().' of '.$orders->count().' due', url: route('admin.procurement.purchase-orders.index')),
            $this->metric('contracts_expiring', 'Staff contracts ending in 30 days', EmploymentContract::where('status', 'active')->exists() ? EmploymentContract::where('status', 'active')->whereBetween('end_date', [today(), today()->addDays(30)->endOfDay()])->count() : null, '', 'active contracts', lower: true, live: true, url: route('admin.hr.dashboard')),
            $this->metric('open_maintenance', 'Open maintenance', $records()->open()->where('kind', 'admin')->where('category', 'Maintenance')->count() + ($branch || $department ? 0 : AssetMaintenance::whereIn('status', ['reported', 'in_progress'])->count()), '', $branch || $department ? 'maintenance requests only' : 'requests and asset repairs', lower: true, scoped: true, live: true, url: $records_url(['kind' => 'admin', 'category' => 'Maintenance'])),
            $this->metric('budget_used', 'Budget used (UGX)', $share, '%', $budget > 0 ? number_format($used).' of '.number_format($budget).', spent and committed' : 'no UGX budget lines', url: route('admin.finance.reports.budget-vs-actual')),
            $this->metric('it_availability', 'IT availability', $checks->isEmpty() ? null : round(max(0, 100 - $downtime / $minutes * 100), 2), '%', number_format($downtime).' minutes of logged outages', scoped: true, url: $records_url(['kind' => 'it', 'status' => 'all'])),
            $this->metric('backups_passed', 'Backup checks passed', $this->percent($backups->where('check_result', 'passed')->count(), $backups->count()), '%', $backups->where('check_result', 'passed')->count().' of '.$backups->count().' checks', scoped: true, url: $records_url(['kind' => 'it', 'status' => 'all'])),
        ];
    }

    /** "good", "bad", "none" (no data) or "info" (no target agreed). */
    public static function status(array $m): string
    {
        return match (true) {
            $m['value'] === null => 'none',
            $m['target'] === null => 'info',
            $m['lower'] => $m['value'] <= $m['target'] ? 'good' : 'bad',
            default => $m['value'] >= $m['target'] ? 'good' : 'bad',
        };
    }

    public static function show(array $m, string $field = 'value'): string
    {
        return $m[$field] === null ? ($field === 'value' ? 'No data' : '-') : rtrim(rtrim(number_format((float) $m[$field], 2), '0'), '.').$m['unit'];
    }

    private function metric(string $key, string $label, float|int|null $value, string $unit, string $detail, bool $lower = false, bool $scoped = false, bool $live = false, ?string $url = null): array
    {
        return compact('key', 'label', 'value', 'unit', 'lower', 'scoped', 'detail', 'live', 'url') + ['target' => config("operations.targets.$key")];
    }

    private function percent(int $part, int $whole): ?float
    {
        return $whole ? round($part / $whole * 100, 1) : null;
    }

    /** Spent and committed against the UGX budget of activities running in the period. */
    private function budgetUse(CarbonInterface $from, CarbonInterface $to): array
    {
        $lines = BudgetLine::where('currency', 'UGX')->whereHas('activity', fn ($q) => $q->where('status', '!=', 'cancelled')
            ->whereDate('start_date', '<=', $to->toDateString())->whereDate('end_date', '>=', $from->toDateString()))->get(['id', 'amount']);
        $totals = collect($this->balance->lines($lines));
        $budget = $totals->sum('budget');
        $used = $totals->sum('spent') + $totals->sum('committed');

        return [$used, $budget, $budget > 0 ? round($used / $budget * 100, 1) : null];
    }
}
