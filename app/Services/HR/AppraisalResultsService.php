<?php

namespace App\Services\HR;

use App\Models\Appraisal;
use App\Models\AppraisalKpi;
use App\Models\AppraisalKra;
use App\Models\WeeklyReportItem;
use App\Services\Planning\KpiProgressService;
use App\Services\StaffKpiService;
use App\Services\WeeklyReportService;
use Illuminate\Support\Collection;

/**
 * Keeps an open appraisal in step with the approved KPIs and the accepted weekly reports. Once the
 * supervisor has finished the review, the appraisal keeps the figures it has.
 */
final class AppraisalResultsService
{
    private const REVIEW = ['submitted', 'supervisor_review'];

    public function __construct(private KpiProgressService $progress) {}

    /** Targets and weights of an approved KPI are changed on the KPI, never inside an appraisal. */
    public static function locked(AppraisalKpi $row): bool
    {
        return $row->staffKpi !== null && ! $row->staffKpi->trashed() && $row->staffKpi->status === 'approved';
    }

    public static function lockedKra(AppraisalKra $kra): bool
    {
        return $kra->kpis->isNotEmpty() && $kra->kpis->every(fn ($row) => self::locked($row));
    }

    public function refresh(Appraisal $appraisal): void
    {
        $open = in_array($appraisal->status, StaffKpiService::EMPLOYEE_EDITABLE, true);
        if ($appraisal->locked_at || (! $open && ! in_array($appraisal->status, self::REVIEW, true))) {
            return;
        }
        $appraisal->load(['kras.kpis.staffKpi', 'cycle']);
        $cycle = $appraisal->cycle;
        if (! $cycle?->start_date || ! $cycle->end_date) {
            return;
        }
        foreach ($appraisal->kras->flatMap->kpis->filter(fn ($row) => $row->staffKpi !== null) as $row) {
            $kpi = $row->staffKpi;
            $figures = $this->progress->forPeriod($kpi, $cycle->start_date, $cycle->end_date);
            $values = [];
            // After submitting, the targets stay as they were; results may still come in from late reviews.
            if ($open && self::locked($row)) {
                $values = $kpi->only(['title', 'description', 'measurement_method', 'unit'])
                    + ['target_value' => $figures['target'], 'target' => $figures['target'] === null ? $kpi->target : self::number($figures['target'])];
            }
            if ($figures['achieved'] !== null) {
                $values += ['achieved_value' => $figures['achieved'], 'actual_achievement' => self::number($figures['achieved'])];
            } elseif ($row->achieved_value !== null) {
                $values += ['achieved_value' => null, 'actual_achievement' => null]; // the reports it came from were returned
            }
            $row->update($values);
        }
        if ($open) {
            $this->balance($appraisal);
        }
    }

    /**
     * KPI weights are shares of the whole plan; an appraisal needs result areas that total 100 and KPIs
     * that total 100 inside each. Areas with KPIs typed in here are left for the employee to balance.
     */
    public function balance(Appraisal $appraisal): void
    {
        $appraisal->load('kras.kpis.staffKpi');
        $kras = $appraisal->kras->filter(fn ($kra) => self::lockedKra($kra));
        $plan = $kras->mapWithKeys(fn ($kra) => [$kra->id => (float) $kra->kpis->sum(fn ($row) => (float) $row->staffKpi->weight)]);
        // Only approved KPIs, but they do not make up 100 yet: keep their proportions.
        $shares = $kras->count() === $appraisal->kras->count() && $plan->sum() > 0 && abs($plan->sum() - 100) >= 0.01 ? self::shares($plan) : $plan->map(fn ($w) => round($w, 2));
        foreach ($kras as $kra) {
            $kra->update(['weight' => min(100, $shares[$kra->id])]);
            $inside = self::shares($kra->kpis->mapWithKeys(fn ($row) => [$row->id => (float) $row->staffKpi->weight]));
            $kra->kpis->each(fn ($row) => $row->update(['weight' => $inside[$row->id]]));
        }
    }

    /** Percentages that total exactly 100. */
    private static function shares(Collection $weights): Collection
    {
        [$total, $given, $last] = [$weights->sum(), 0.0, $weights->keys()->last()];

        return $weights->map(function ($weight, $key) use ($weights, $total, $last, &$given) {
            $share = $key === $last ? round(100 - $given, 2) : ($total > 0 ? round($weight / $total * 100, 2) : round(100 / $weights->count(), 2));
            $given += $share;

            return $share;
        });
    }

    /** Accepted weekly results of the appraisal's period, by KPI id; "" holds work outside the KPIs. */
    public function evidence(Appraisal $appraisal): Collection
    {
        $cycle = $appraisal->cycle;
        if (! WeeklyReportService::ready() || ! $cycle?->start_date || ! $cycle->end_date || ! $appraisal->employee?->user_id) {
            return collect();
        }

        return WeeklyReportItem::with(['report:id,week_start', 'staffKpi:id,title,unit,deleted_at'])->where('left_out', false)
            ->whereHas('report', fn ($q) => $q->where('user_id', $appraisal->employee->user_id)->where('status', 'accepted')
                ->whereDate('week_start', '>=', $cycle->start_date->copy()->subDays(4))->whereDate('week_start', '<=', $cycle->end_date->copy()->subDays(4)))
            ->get()->sortBy(fn ($item) => $item->report->week_start->timestamp)->groupBy(fn ($item) => (string) $item->staff_kpi_id);
    }

    private static function number(float $value): string
    {
        return rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.');
    }
}
