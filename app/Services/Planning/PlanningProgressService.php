<?php

namespace App\Services\Planning;

use App\Models\Activity;
use App\Models\Indicator;
use App\Models\StrategicObjective;
use App\Models\Workplan;
use App\Services\WorkplanProgressService;
use Illuminate\Support\Collection;

/**
 * Carries progress up the chain: departmental deliverables into the organizational deliverable they
 * contribute to, deliverables into their work plan, and organizational deliverables into objectives.
 */
final class PlanningProgressService
{
    private const COUNTED = [...Workplan::RUNNING, 'completed'];

    public function __construct(private WorkplanProgressService $workplans) {}

    /** After a deliverable changed. $formerParent is the one it contributed to before, if that changed too. */
    public function refresh(Activity $activity, ?int $formerParent = null): void
    {
        $this->workplans->recalculate($activity->workplan);
        foreach (array_unique(array_filter([$activity->parent_activity_id, $formerParent])) as $id) {
            $this->rollUp((int) $id);
        }
    }

    /** After a whole plan was approved, closed or returned. */
    public function refreshPlan(Workplan $plan): void
    {
        $this->workplans->recalculate($plan);
        $plan->activities()->whereNotNull('parent_activity_id')->distinct()->pluck('parent_activity_id')->each(fn ($id) => $this->rollUp((int) $id));
    }

    /** Departmental deliverables that count towards an organizational one. */
    public function contributions(Activity $deliverable)
    {
        return $deliverable->contributions()->where('status', '!=', 'cancelled')->whereHas('workplan', fn ($plan) => $plan->whereIn('status', self::COUNTED));
    }

    /** Works out an organizational deliverable again from its departments, and from KPIs linked straight to it. */
    public function rollUp(int $id): void
    {
        $parent = Activity::with('workplan')->find($id);
        $children = $parent ? $this->contributions($parent)->get() : collect();
        if ($children->isEmpty() || $parent->status === 'cancelled') {
            return;
        }

        $progress = round((float) $children->avg(fn ($child) => (float) $child->progress_percent), 2);
        $changes = [
            'progress_percent' => $progress,
            'status' => match (true) {
                $children->every(fn ($child) => $child->status === 'completed') => 'completed',
                $progress > 0 || $children->contains(fn ($child) => $child->status === 'in_progress') => 'in_progress',
                default => 'not_started',
            },
        ];
        // Results add up only when every one of them is counted in the same unit as the target.
        $unit = mb_strtolower(trim((string) $parent->unit));
        if ($parent->target_value !== null && $unit !== '' && $children->every(fn ($child) => mb_strtolower(trim((string) $child->unit)) === $unit)) {
            $changes['achieved_value'] = $children->sum(fn ($child) => (float) $child->achieved_value) + (float) app(KpiProgressService::class)->sumFor($parent);
            if ((float) $parent->target_value > 0) {
                $changes['progress_percent'] = round(min(100, $changes['achieved_value'] / (float) $parent->target_value * 100), 2);
                // Departments may finish their share while the organization's target is still short.
                if ($changes['progress_percent'] < 100 && $changes['status'] === 'completed') {
                    $changes['status'] = 'in_progress';
                }
            }
        }
        $parent->forceFill($changes)->saveQuietly(); // a calculated figure, so nobody is notified of it
        $this->workplans->recalculate($parent->workplan);
    }

    /** Average progress of the objective's organizational deliverables in a year, or null when it has none. */
    public function objectiveProgress(StrategicObjective $objective, int $year): ?float
    {
        $deliverables = $this->objectiveDeliverables($objective, $year);

        return $deliverables->isEmpty() ? null : round((float) $deliverables->avg(fn ($d) => (float) $d->progress_percent), 1);
    }

    public function objectiveDeliverables(StrategicObjective $objective, int $year): Collection
    {
        return $objective->deliverables->filter(fn ($d) => $d->status !== 'cancelled' && $d->workplan?->level === 'organization'
            && (string) $d->workplan->financial_year === (string) $year && in_array($d->workplan->status, self::COUNTED, true))->values();
    }

    /**
     * An indicator's target for the year against its latest verified MEAL result for that year.
     *
     * @return array{target:?\App\Models\IndicatorTarget,actual:?float,percent:?float,pending:bool}
     */
    public function indicator(Indicator $indicator, int $year): array
    {
        $target = $indicator->targets->first(fn ($t) => $t->period_type === 'annual' && (string) $t->period_label === (string) $year);
        $results = $indicator->results->filter(fn ($r) => ($target && (int) $r->indicator_target_id === (int) $target->id) || (! $r->indicator_target_id && str_starts_with((string) $r->reporting_period, (string) $year)));
        $latest = $results->where('verification_status', 'verified')->sortByDesc('id')->first();
        $actual = $latest?->actual_numeric === null ? null : (float) $latest->actual_numeric;
        $goal = (float) ($target?->target_numeric ?? 0);

        return ['target' => $target, 'actual' => $actual, 'percent' => $actual !== null && $goal > 0 ? round(min(100, $actual / $goal * 100), 1) : null,
            'pending' => $results->where('verification_status', 'submitted')->isNotEmpty()];
    }
}
