<?php

namespace App\Services;

use App\Models\Appraisal;
use App\Models\AppraisalCycle;
use App\Models\Activity;
use App\Models\Employee;
use App\Models\EmploymentContract;
use App\Models\PlanChange;
use App\Models\StaffKpi;
use App\Models\StrategicObjective;
use App\Models\Task;
use App\Models\User;
use App\Services\HR\AppraisalWorkflowService;
use App\Services\Planning\PlanChangeService;
use App\Support\ExecutiveKpis;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

/**
 * Contract KPIs: staff set KPIs for their employment contract, supervisors approve them,
 * tasks are linked to them, and each quarterly appraisal is filled from the approved set.
 * The Executive Director's KPIs go to the Board Chair instead (see ExecutiveKpis).
 */
class StaffKpiService
{
    /** Appraisal statuses in which the employee may still change KRAs/KPIs (as in saveEmployee). */
    public const EMPLOYEE_EDITABLE = ['draft', 'in_progress', 'returned_for_revision', 'goal_setting', 'self_assessment'];

    public function __construct(
        private UserNotificationService $notifications,
        private AppraisalWorkflowService $workflow,
    ) {
    }

    /**
     * The contract to plan against: the requested one, else the active one, else the latest.
     */
    public function contractFor(Employee $employee, ?int $contractId = null): ?EmploymentContract
    {
        $contracts = $employee->contracts()->orderByDesc('start_date')->get();

        return ($contractId ? $contracts->firstWhere('id', $contractId) : null)
            ?? $contracts->firstWhere('status', 'active')
            ?? $contracts->first();
    }

    public function kpis(Employee $employee, ?EmploymentContract $contract): Collection
    {
        return $employee->kpis()
            ->with(['activity.workplan', 'activity.parent.strategicObjective', 'activity.strategicObjective', 'strategicObjective', 'changes.requester:id,name', 'changes.decider:id,name'])
            ->where('employment_contract_id', $contract?->id)
            ->get();
    }

    /**
     * Quarterly appraisal cycles that fall within the contract (all quarterly cycles without one).
     */
    public function quarters(?EmploymentContract $contract): Collection
    {
        return AppraisalCycle::query()
            ->where('cycle_type', 'quarterly')
            ->when($contract, fn ($query) => $query
                ->whereDate('end_date', '>=', $contract->start_date)
                ->when($contract->end_date, fn ($q) => $q->whereDate('start_date', '<=', $contract->end_date)))
            ->orderBy('start_date')
            ->get();
    }

    /**
     * Per quarter: the appraisal (if started) and, per KPI, tasks done and open in that quarter.
     */
    public function quarterProgress(Employee $employee, Collection $kpis, Collection $quarters): Collection
    {
        $appraisals = Appraisal::where('employee_id', $employee->id)
            ->whereIn('appraisal_cycle_id', $quarters->pluck('id'))
            ->withCount('kras')
            ->get()
            ->keyBy('appraisal_cycle_id');

        $tasks = Task::whereIn('staff_kpi_id', $kpis->pluck('id'))
            ->where('assigned_to', $employee->user_id)
            ->get(['id', 'staff_kpi_id', 'status', 'due_date', 'completed_at']);

        return $quarters->map(function (AppraisalCycle $cycle) use ($appraisals, $tasks, $kpis) {
            $inQuarter = $tasks->filter(fn (Task $task) => ($task->completed_at ?? $task->due_date)?->between($cycle->start_date, $cycle->end_date->copy()->endOfDay()));

            return [
                'cycle' => $cycle,
                'appraisal' => $appraisals->get($cycle->id),
                'current' => today()->between($cycle->start_date, $cycle->end_date),
                'done' => $inQuarter->where('status', 'completed')->count(),
                'total' => $inQuarter->count(),
                'per_kpi' => $kpis->mapWithKeys(fn (StaffKpi $kpi) => [$kpi->id => [
                    'done' => $inQuarter->where('staff_kpi_id', $kpi->id)->where('status', 'completed')->count(),
                    'total' => $inQuarter->where('staff_kpi_id', $kpi->id)->count(),
                ]]),
            ];
        });
    }

    /**
     * Send draft or returned KPIs to the supervisor for approval.
     */
    public function submit(Employee $employee, ?EmploymentContract $contract): int
    {
        $kpis = $this->kpis($employee, $contract)->filter->isEditableByOwner();

        if ($kpis->isEmpty()) {
            throw ValidationException::withMessages(['kpis' => 'There are no draft or returned KPIs to submit.']);
        }

        $private = ExecutiveKpis::isPrivate($employee);
        $chairs = $private ? ExecutiveKpis::chairs($employee) : collect();
        if ($private && $chairs->isEmpty()) {
            throw ValidationException::withMessages(['kpis' => 'Nobody has the Board Chair role yet, so there is no one to approve these KPIs. Ask an administrator to give the Board Chair a staff account with that role, then submit again.']);
        }

        StaffKpi::whereKey($kpis->pluck('id'))->update(['status' => 'submitted', 'review_comment' => null]);

        foreach ($chairs as $chair) {
            $this->notifySafely($chair, 'KPIs awaiting your approval',
                ($employee->user?->name ?? 'The Executive Director').' submitted '.$kpis->count().' '.str('KPI')->plural($kpis->count()).' for your approval.', route('staff.kpis.executive'));
        }

        if (! $private && $employee->supervisor_user_id && $supervisor = User::find($employee->supervisor_user_id)) {
            $this->notifySafely($supervisor, 'KPIs awaiting your approval',
                ($employee->user?->name ?? 'A team member').' submitted '.$kpis->count().' contract '.str('KPI')->plural($kpis->count()).' for approval.');
        }

        return $kpis->count();
    }

    /**
     * Supervisor decision on submitted KPIs of one employee.
     */
    public function review(User $reviewer, Employee $employee, array $kpiIds, string $decision, ?string $comment): int
    {
        abort_unless(ExecutiveKpis::isPrivate($employee)
            ? ExecutiveKpis::canReview($reviewer, $employee)
            : $this->canSetKpisFor($reviewer, $employee), 403);

        if ($decision === 'return' && blank($comment)) {
            throw ValidationException::withMessages(['review_comment' => 'Say what should change when returning KPIs.']);
        }

        $count = StaffKpi::where('employee_id', $employee->id)
            ->whereKey($kpiIds)
            ->where('status', 'submitted')
            ->update([
                'status' => $decision === 'approve' ? 'approved' : 'returned',
                'reviewed_by' => $reviewer->id,
                'reviewed_at' => now(),
                'review_comment' => $comment,
            ]);

        if ($count && $employee->user) {
            $this->notifySafely($employee->user,
                $decision === 'approve' ? 'Your KPIs were approved' : 'Your KPIs were returned for changes',
                $reviewer->name.($decision === 'approve' ? ' approved ' : ' returned ').$count.' '.str('KPI')->plural($count).'.'.($comment ? ' '.$comment : ''));
        }

        return $count;
    }

    /**
     * Start (or open) the quarter's appraisal and fill it with the approved contract KPIs.
     */
    public function startQuarter(Employee $employee, AppraisalCycle $cycle, ?EmploymentContract $contract): Appraisal
    {
        abort_unless($cycle->cycle_type === 'quarterly', 422, 'Only quarterly cycles can be started from My KPIs.');

        $appraisal = DB::transaction(function () use ($employee, $cycle) {
            $appraisal = Appraisal::firstOrCreate(
                ['appraisal_cycle_id' => $cycle->id, 'employee_id' => $employee->id],
                ['manager_user_id' => ExecutiveKpis::isPrivate($employee)
                    ? ExecutiveKpis::chairs($employee)->first()?->id
                    : $employee->supervisor_user_id, 'status' => 'draft']
            );

            if ($appraisal->wasRecentlyCreated) {
                $this->workflow->note($appraisal, 'Quarterly appraisal started from contract KPIs.');
            }

            return $appraisal;
        });

        $this->importInto($appraisal, $contract);

        return $appraisal;
    }

    /**
     * Add approved contract KPIs that are not yet in the appraisal, grouped into KRAs.
     * Existing rows (and any scores on them) are never changed.
     */
    public function importInto(Appraisal $appraisal, ?EmploymentContract $contract): int
    {
        if ($appraisal->locked_at || ! in_array($appraisal->status, self::EMPLOYEE_EDITABLE, true)) {
            throw ValidationException::withMessages(['appraisal' => 'This appraisal can no longer take new KPIs.']);
        }

        $employee = $appraisal->employee;
        $approved = $this->kpis($employee, $contract)->where('status', 'approved');

        $appraisal->load('kras.kpis');
        $alreadyIn = $appraisal->kras->flatMap->kpis->pluck('staff_kpi_id')->filter();
        $toAdd = $approved->reject(fn (StaffKpi $kpi) => $alreadyIn->contains($kpi->id));

        DB::transaction(function () use ($appraisal, $toAdd) {
            foreach ($toAdd->groupBy('kra') as $kraTitle => $kpis) {
                $kra = $appraisal->kras->firstWhere('title', $kraTitle)
                    ?? $appraisal->kras()->create([
                        'title' => $kraTitle,
                        'weight' => 0,
                        'position' => $appraisal->kras->count(),
                    ]);

                foreach ($kpis as $kpi) {
                    $kra->kpis()->create([
                        'staff_kpi_id' => $kpi->id,
                        'title' => $kpi->title,
                        'description' => $kpi->description,
                        'measurement_method' => $kpi->measurement_method,
                        'target' => $kpi->target,
                        'unit' => $kpi->unit,
                        'weight' => 0,
                        'position' => $kra->kpis()->count(),
                    ]);
                }

                $this->rebalance($kra);
                $appraisal->setRelation('kras', $appraisal->kras()->with('kpis')->get());
            }
        });

        return $toAdd->count();
    }

    /**
     * Contract weights are shares of the whole plan; appraisals need KRA weights that total 100
     * and KPI weights that total 100 inside each KRA. For a KRA made only of contract KPIs,
     * the KRA takes the sum of its KPIs' plan weights and each KPI its share of that sum.
     * KRAs mixing typed-in KPIs are left for the employee to balance.
     */
    private function rebalance(\App\Models\AppraisalKra $kra): void
    {
        $rows = $kra->kpis()->with('staffKpi')->orderBy('position')->get();

        if ($rows->isEmpty() || $rows->contains(fn ($row) => ! $row->staffKpi)) {
            return;
        }

        $total = (float) $rows->sum(fn ($row) => (float) $row->staffKpi->weight);
        $assigned = 0.0;

        foreach ($rows->values() as $index => $row) {
            $share = $index === $rows->count() - 1
                ? round(100 - $assigned, 2)
                : ($total > 0 ? round((float) $row->staffKpi->weight / $total * 100, 2) : round(100 / $rows->count(), 2));
            $assigned += $share;
            $row->update(['weight' => $share]);
        }

        $kra->update(['weight' => round($total, 2)]);
    }

    public function pendingTeamReviews(User $supervisor): Collection
    {
        return StaffKpi::with(['employee.user', 'contract'])
            ->where('status', 'submitted')
            ->where(fn ($query) => $query
                ->whereHas('employee', fn ($team) => $this->supervisedBy($team, $supervisor))
                ->when(ExecutiveKpis::isChair($supervisor), fn ($q) => $q->orWhereHas('employee',
                    fn ($executive) => ExecutiveKpis::onlyPrivate($executive->where('user_id', '!=', $supervisor->id)))))
            ->orderBy('employee_id')
            ->orderBy('position')
            ->get()
            ->groupBy('employee_id');
    }

    /** Whether the user has any staff to set KPIs for. */
    public function canManageStaffTargets(User $user): bool
    {
        return $this->manageableEmployeesQuery($user)->exists();
    }

    public function manageableStaffKpisQuery(User $user): Builder
    {
        return StaffKpi::query()->with(['employee.user', 'contract'])->orderBy('employee_id')->orderBy('position')
            ->whereHas('employee', fn ($employee) => $this->supervisedBy($employee, $user));
    }

    /** Null when saved at once; an approved KPI needs the staff member's agreement. */
    public function setStaffKpiTarget(User $actor, StaffKpi $kpi, ?string $target, ?string $unit, ?string $reason): ?PlanChange
    {
        abort_unless($kpi->employee && $this->canSetKpisFor($actor, $kpi->employee), 403);

        return app(PlanChangeService::class)->change($actor, $kpi, ['target' => $target, 'unit' => $unit] + ($kpi->target_value !== null && is_numeric($target) ? ['target_value' => $target] : []), $reason);
    }

    /**
     * A staff member changes their own KPI. One still waiting for approval goes back to draft; an
     * approved one keeps its agreed values until the approver accepts the change.
     */
    public function changeOwn(User $owner, StaffKpi $kpi, array $data, ?string $reason): ?PlanChange
    {
        if ($kpi->status === 'approved') {
            return app(PlanChangeService::class)->change($owner, $kpi, $data, $reason);
        }
        $kpi->update($data + ($kpi->isEditableByOwner() ? [] : ['status' => 'draft']));

        return null;
    }

    /**
     * What a KPI can be linked to: deliverables of approved work plans, the person's own department
     * first, and objectives of the active strategic plan. A link the KPI already has is kept.
     */
    public function linkOptions(?Employee $employee, Collection $kpis): array
    {
        $deliverables = Activity::query()->linkable()->orWhereIn('id', $kpis->pluck('activity_id')->filter())
            ->with('workplan.department:id,name')->orderBy('activity_code')->orderBy('title')->get()
            ->sortBy(fn (Activity $a) => match (true) {
                $a->workplan->level === 'organization' => 1,
                $employee?->department_id && (int) $a->workplan->department_id === (int) $employee->department_id => 0,
                default => 2,
            })
            ->groupBy(fn (Activity $a) => ($a->workplan->department?->name ?? 'Organizational work plan').' '.$a->workplan->financial_year);

        return [
            'deliverables' => $deliverables,
            'objectives' => StrategicObjective::query()->selectable()->orWhereIn('id', $kpis->pluck('strategic_objective_id')->filter())->orderBy('code')->orderBy('id')->get(),
        ];
    }

    /** KPIs taken out of the plan, kept for the record. */
    public function removedKpis(Employee $employee, ?EmploymentContract $contract): Collection
    {
        return StaffKpi::onlyTrashed()->where('employee_id', $employee->id)->where('employment_contract_id', $contract?->id)->whereNotNull('reviewed_at')->latest('deleted_at')->get();
    }

    /**
     * Staff whose KPIs the user may see and set: only those they supervise now, whatever their
     * role. HR and administrators get no wider access. Never the user themselves, as KPIs set
     * this way need no further approval.
     */
    public function manageableEmployeesQuery(User $user): Builder
    {
        return $this->supervisedBy(Employee::query(), $user);
    }

    /**
     * The supervisor on the employee record decides, as in StaffTaskService::teamMemberIds.
     * The Executive Director is left out: only the Board Chair sees those KPIs.
     */
    private function supervisedBy(Builder $employees, User $supervisor): Builder
    {
        return ExecutiveKpis::withoutPrivate($employees)
            ->where('supervisor_user_id', $supervisor->id)
            ->where('user_id', '!=', $supervisor->id)
            ->whereHas('user', fn ($user) => $user->where('user_type', 'staff'));
    }

    public function canSetKpisFor(User $user, Employee $employee): bool
    {
        return $this->manageableEmployeesQuery($user)->whereKey($employee->id)->exists();
    }

    /**
     * Add or change a KPI on someone's behalf. The person setting it has the authority to
     * approve it, so it is approved at once and the staff member is told. Changing a KPI that is
     * already approved needs the staff member's agreement, and the request is returned.
     */
    public function setForStaff(User $actor, Employee $employee, StaffKpi $kpi, array $data, ?string $reason = null): ?PlanChange
    {
        $isNew = ! $kpi->exists;
        if (! $isNew && $kpi->status === 'approved') {
            return app(PlanChangeService::class)->change($actor, $kpi, $data, $reason);
        }

        $kpi->fill($data + [
            'employee_id' => $employee->id,
            'status' => 'approved',
            'reviewed_by' => $actor->id,
            'reviewed_at' => now(),
            'review_comment' => null,
        ])->save();

        if ($employee->user) {
            $this->notifySafely($employee->user, $isNew ? 'A KPI was set for you' : 'Your KPI was updated',
                $actor->name.($isNew ? ' set the KPI "' : ' updated the KPI "').$kpi->title.'".');
        }

        return null;
    }

    public function removeForStaff(User $actor, StaffKpi $kpi, ?string $reason = null): ?PlanChange
    {
        $user = $kpi->employee?->user;
        if ($change = app(PlanChangeService::class)->remove($actor, $kpi, $reason)) {
            return $change;
        }

        if ($user) {
            $this->notifySafely($user, 'Your KPI was removed', $actor->name.' removed the KPI "'.$kpi->title.'".');
        }

        return null;
    }

    private function notifySafely(User $user, string $title, string $message, ?string $url = null): void
    {
        try {
            $this->notifications->send($user, 'performance', $title, $message, $url ?? route('staff.kpis.index'));
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
