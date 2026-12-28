<?php

namespace App\Services;

use App\Models\Appraisal;
use App\Models\AppraisalCycle;
use App\Models\Employee;
use App\Models\EmploymentContract;
use App\Models\StaffKpi;
use App\Models\Task;
use App\Models\User;
use App\Services\HR\AppraisalWorkflowService;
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
        private StaffTaskService $tasks,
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
            : ($this->tasks->teamMemberIds($reviewer)->contains((int) $employee->user_id) || $reviewer->isSuperAdmin()), 403);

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
        $teamIds = $this->tasks->teamMemberIds($supervisor);

        return StaffKpi::with(['employee.user', 'contract'])
            ->where('status', 'submitted')
            ->where(fn ($query) => $query
                ->whereHas('employee', fn ($team) => ExecutiveKpis::withoutPrivate($team->whereIn('user_id', $teamIds)))
                ->when(ExecutiveKpis::isChair($supervisor), fn ($q) => $q->orWhereHas('employee',
                    fn ($executive) => ExecutiveKpis::onlyPrivate($executive->where('user_id', '!=', $supervisor->id)))))
            ->orderBy('employee_id')
            ->orderBy('position')
            ->get()
            ->groupBy('employee_id');
    }

    public function canManageStaffTargets(User $user): bool
    {
        return $this->managesAllStaff($user)
            || $this->tasks->teamMemberIds($user)->isNotEmpty();
    }

    public function manageableStaffKpisQuery(User $user): Builder
    {
        $query = StaffKpi::query()->with(['employee.user', 'contract'])->orderBy('employee_id')->orderBy('position')
            ->whereHas('employee', fn ($employee) => ExecutiveKpis::withoutPrivate($employee));

        if ($this->managesAllStaff($user)) {
            return $query;
        }

        return $query->whereHas('employee', fn ($employee) => $employee->whereIn('user_id', $this->tasks->teamMemberIds($user)));
    }

    public function setStaffKpiTarget(User $actor, StaffKpi $kpi, ?string $target, ?string $unit): void
    {
        $employeeUserId = (int) $kpi->employee?->user_id;
        abort_if(ExecutiveKpis::isPrivate($kpi->employee), 403);
        abort_unless($this->managesAllStaff($actor) || $this->tasks->teamMemberIds($actor)->contains($employeeUserId), 403);

        $kpi->update(['target' => $target, 'unit' => $unit]);
    }

    private function managesAllStaff(User $user): bool
    {
        return $user->hasPermission('appraisals.manage')
            || $user->hasRole(['hr', 'administrator', 'super-administrator', 'super-admin']);
    }

    /**
     * Staff whose KPIs the user may set: everyone for HR and administrators, their own team for
     * supervisors. Never themselves, as KPIs set this way need no further approval, and never
     * the Executive Director, whose KPIs only the Board Chair sees.
     */
    public function manageableEmployeesQuery(User $user): Builder
    {
        return ExecutiveKpis::withoutPrivate(Employee::query())
            ->whereHas('user', fn ($query) => $query->where('user_type', 'staff'))
            ->where('user_id', '!=', $user->id)
            ->when(! $this->managesAllStaff($user), fn ($query) => $query->whereIn('user_id', $this->tasks->teamMemberIds($user)));
    }

    public function canSetKpisFor(User $user, Employee $employee): bool
    {
        return $this->manageableEmployeesQuery($user)->whereKey($employee->id)->exists();
    }

    /**
     * Add or change a KPI on someone's behalf. The person setting it has the authority to
     * approve it, so it is approved at once and the staff member is told.
     */
    public function setForStaff(User $actor, Employee $employee, StaffKpi $kpi, array $data): void
    {
        $isNew = ! $kpi->exists;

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
    }

    public function removeForStaff(User $actor, StaffKpi $kpi): void
    {
        $user = $kpi->employee?->user;
        $kpi->delete();

        if ($user) {
            $this->notifySafely($user, 'Your KPI was removed', $actor->name.' removed the KPI "'.$kpi->title.'".');
        }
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
