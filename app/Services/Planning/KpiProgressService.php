<?php

namespace App\Services\Planning;

use App\Models\Activity;
use App\Models\StaffKpi;
use App\Models\WeeklyReport;
use App\Models\WeeklyReportItem;
use App\Support\ExecutiveKpis;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** Results of a KPI, worked out from accepted weekly reports and never typed in a second time. */
final class KpiProgressService
{
    /** Accepted results of the KPI, oldest week first. @return Collection<int, array{date: string, month: string, value: float}> */
    private function results(StaffKpi $kpi): Collection
    {
        return WeeklyReportItem::query()->where('staff_kpi_id', $kpi->id)->where('left_out', false)->whereNotNull('achieved_value')
            ->whereHas('report', fn ($q) => $q->where('status', 'accepted'))->with('report:id,week_start')->get()
            ->sortBy(fn ($item) => [$item->report->week_start->timestamp, $item->id])
            ->map(fn ($item) => ['date' => WeeklyReport::friday($item->report->week_start)->toDateString(), 'month' => WeeklyReport::friday($item->report->week_start)->format('Y-m'), 'value' => (float) $item->achieved_value])->values();
    }

    /**
     * Target and accepted result of one period, such as an appraisal's quarter. Null where there is none.
     *
     * @return array{target: ?float, achieved: ?float}
     */
    public function forPeriod(StaffKpi $kpi, Carbon $from, Carbon $to): array
    {
        $level = $kpi->target_type === 'level';
        $targets = collect($kpi->milestones ?? [])->filter(fn ($v, $month) => $month >= $from->format('Y-m') && $month <= $to->format('Y-m'));
        $results = $this->results($kpi)->filter(fn ($r) => $r['date'] >= $from->toDateString() && $r['date'] <= $to->toDateString())->pluck('value');
        $figure = fn (Collection $values) => $values->isEmpty() ? null : (float) ($level ? $values->last() : $values->sum());

        return ['target' => $figure($targets), 'achieved' => $figure($results)];
    }

    /** Sets the KPI's result again from all accepted reports, so nothing is ever counted twice. */
    public function recalculate(StaffKpi $kpi): void
    {
        $values = $this->results($kpi)->pluck('value');
        $kpi->forceFill(['achieved_value' => $values->isEmpty() ? null : ($kpi->target_type === 'level' ? $values->last() : $values->sum())])->saveQuietly();
        $this->refreshDeliverable($kpi->activity_id);
    }

    /** Results of staff KPIs that count towards a deliverable: same unit, adding up, and never the Executive Director's. */
    public function sumFor(Activity $deliverable): ?float
    {
        $unit = mb_strtolower(trim((string) $deliverable->unit));
        if ($unit === '' || $deliverable->target_value === null) {
            return null;
        }
        $kpis = StaffKpi::withTrashed()->where('activity_id', $deliverable->id)->where('counts_in_plan', true)->whereNotNull('achieved_value')
            ->where(fn ($q) => $q->whereNull('target_type')->orWhere('target_type', 'total'))
            ->whereHas('employee', fn ($e) => ExecutiveKpis::withoutPrivate($e))->get(['id', 'unit', 'achieved_value'])
            ->filter(fn ($kpi) => mb_strtolower(trim((string) $kpi->unit)) === $unit);

        return $kpis->isEmpty() ? null : (float) $kpis->sum(fn ($kpi) => (float) $kpi->achieved_value);
    }

    public function refreshDeliverable(?int $id): void
    {
        $deliverable = $id ? Activity::with('workplan')->find($id) : null;
        if (! $deliverable || ! $deliverable->workplan?->isPlanning() || $deliverable->status === 'cancelled') {
            return;
        }
        $plans = app(PlanningProgressService::class);
        if ($plans->contributions($deliverable)->exists()) {
            $plans->rollUp($deliverable->id);

            return;
        }
        $sum = $this->sumFor($deliverable);
        if ($sum === null && $deliverable->other_achieved === null && $deliverable->achieved_value === null) {
            return;
        }
        $deliverable->forceFill(self::figures($deliverable, (float) $deliverable->other_achieved + (float) $sum))->saveQuietly();
        $plans->refresh($deliverable);
    }

    /** Progress and status that follow from a result against the deliverable's target. */
    public static function figures(Activity $deliverable, float $achieved): array
    {
        $target = (float) $deliverable->target_value;
        $percent = $target > 0 ? round(min(100, $achieved / $target * 100), 2) : (float) $deliverable->progress_percent;

        return ['achieved_value' => $achieved, 'progress_percent' => $percent, 'status' => match (true) {
            $target > 0 && $percent >= 100 => 'completed',
            $percent > 0 && in_array($deliverable->status, ['not_started', 'completed', 'planned'], true) => 'in_progress',
            $percent <= 0 && $deliverable->status === 'completed' => 'not_started',
            default => $deliverable->status,
        }];
    }

    /**
     * Months with a target or a result, and the quarters they make up.
     *
     * @return array{target: float, achieved: float, percent: ?float, months: array, quarters: array, month: ?array, quarter: ?array}|null
     */
    public function overview(StaffKpi $kpi, ?Carbon $on = null): ?array
    {
        if ($kpi->target_value === null) {
            return null;
        }
        $level = $kpi->target_type === 'level';
        $targets = $kpi->milestones ?? [];
        $results = $this->results($kpi)->groupBy('month')->map(fn ($rows) => $level ? $rows->last()['value'] : $rows->sum('value'));
        $months = collect(array_keys($targets))->merge($results->keys())->unique()->sort()->values()->mapWithKeys(fn ($month) => [$month => [
            'label' => Carbon::createFromFormat('!Y-m', $month)->format('M Y'), 'target' => $targets[$month] ?? null, 'achieved' => $results[$month] ?? null,
        ]]);
        $quarterOf = fn (string $month) => 'Q'.(int) ceil((int) substr($month, 5) / 3).' '.substr($month, 0, 4);
        $quarters = $months->groupBy(fn ($row, $month) => $quarterOf($month), true)->map(function ($rows, $label) use ($level) {
            [$targets, $achieved] = [$rows->pluck('target')->filter(fn ($v) => $v !== null), $rows->pluck('achieved')->filter(fn ($v) => $v !== null)];

            return ['label' => $label, 'target' => $targets->isEmpty() ? null : (float) ($level ? $targets->last() : $targets->sum()), 'achieved' => $achieved->isEmpty() ? null : (float) ($level ? $achieved->last() : $achieved->sum())];
        });
        $now = ($on ?? today())->format('Y-m');
        $target = (float) $kpi->target_value;

        return ['target' => $target, 'achieved' => (float) $kpi->achieved_value, 'percent' => $target > 0 ? round(min(100, (float) $kpi->achieved_value / $target * 100), 1) : null,
            'months' => $months->all(), 'quarters' => $quarters->all(), 'month' => $months[$now] ?? null, 'quarter' => $quarters[$quarterOf($now)] ?? null];
    }

    /** The months a KPI can have targets for: its work plan's year, or up to twelve months of the contract. @return array<string, string> */
    public static function period(?StaffKpi $kpi, ?\App\Models\EmploymentContract $contract): array
    {
        $year = $kpi?->activity?->workplan?->financial_year;
        $start = is_numeric($year) ? Carbon::create((int) $year, 1, 1) : ($contract?->start_date?->copy()->startOfMonth() ?? Carbon::create(PlanningYear::current(), 1, 1));
        if (! is_numeric($year) && $contract?->start_date) {
            while ($start->copy()->addMonths(12)->lte(today())) {
                $start->addMonths(12); // the current year of a longer contract
            }
        }
        $end = $start->copy()->addMonths(11);
        if (! is_numeric($year) && $contract?->end_date && $contract->end_date->lt($end)) {
            $end = $contract->end_date->copy()->startOfMonth();
        }
        $months = [];
        for ($month = $start->copy(); $month->lte($end); $month->addMonth()) {
            $months[$month->format('Y-m')] = $month->format('M Y');
        }
        foreach (array_keys($kpi?->milestones ?? []) as $key) {
            $months[$key] ??= Carbon::createFromFormat('!Y-m', $key)->format('M Y'); // keep targets already agreed
        }
        ksort($months);

        return $months;
    }
}
