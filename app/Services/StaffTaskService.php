<?php

namespace App\Services;

use App\Models\Appraisal;
use App\Models\AppraisalKpi;
use App\Models\Employee;
use App\Models\StaffKpi;
use App\Models\Task;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Personal staff tasks: daily, weekly and past views, linked to the KPIs in each
 * person's appraisal so day-to-day work can be traced to performance targets.
 */
class StaffTaskService
{
    /** Tasks listed under each KPI on the KPI progress tab. */
    public const KPI_TASKS_SHOWN = 30;

    /**
     * Staff the user supervises: direct reports on the HR record or in an appraisal.
     */
    public function teamMemberIds(User $user): Collection
    {
        return Employee::where('supervisor_user_id', $user->id)->pluck('user_id')
            ->merge(Appraisal::where('manager_user_id', $user->id)
                ->join('employees', 'employees.id', '=', 'appraisals.employee_id')
                ->pluck('employees.user_id'))
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->reject(fn (int $id) => $id === $user->id)
            ->unique()
            ->values();
    }

    /**
     * People the user may assign tasks to: themselves and their team.
     */
    public function assignableUsers(User $user): Collection
    {
        return User::whereIn('id', $this->teamMemberIds($user)->push($user->id))
            ->orderByRaw('id = ? desc', [$user->id])
            ->orderBy('name')
            ->get(['id', 'name']);
    }

    public function canManage(User $user, Task $task): bool
    {
        return (int) $task->assigned_to === $user->id
            || (int) $task->created_by === $user->id
            || $this->teamMemberIds($user)->contains((int) $task->assigned_to);
    }

    /**
     * KPIs a task can be linked to, for a select: each person's contract KPIs (key "s:<id>")
     * plus KPIs typed directly into a current appraisal that did not come from the contract ("a:<id>").
     *
     * @return Collection<int, array{key: string, type: string, id: int, owner_id: int, kra: string, title: string, source: ?string}>
     */
    public function linkableKpis(iterable $userIds): Collection
    {
        $userIds = collect($userIds)->map(fn ($id) => (int) $id)->unique()
            ->filter(fn (int $id) => \App\Support\ExecutiveKpis::visibleTo(auth()->user(), $id));
        $employees = Employee::whereIn('user_id', $userIds)->pluck('user_id', 'id');

        $contractKpis = StaffKpi::with('contract')
            ->whereIn('employee_id', $employees->keys())
            ->where(fn (Builder $query) => $query
                ->whereNull('employment_contract_id')
                ->orWhereHas('contract', fn (Builder $contract) => $contract->whereIn('status', ['active', 'draft'])))
            ->orderBy('position')
            ->get()
            ->map(fn (StaffKpi $kpi) => [
                'key' => 's:'.$kpi->id,
                'type' => 'staff',
                'id' => $kpi->id,
                'owner_id' => (int) $employees[$kpi->employee_id],
                'kra' => $kpi->kra,
                'title' => $kpi->title,
                'source' => 'Contract KPIs'.($kpi->status === 'approved' ? '' : ' ('.$kpi->status.')'),
            ]);

        $appraisalKpis = AppraisalKpi::query()
            ->with('kra.appraisal.cycle', 'kra.appraisal.employee:id,user_id')
            ->whereNull('staff_kpi_id')
            ->whereHas('kra.appraisal', fn (Builder $appraisal) => $appraisal
                ->where('status', '!=', 'completed')
                ->whereHas('employee', fn (Builder $employee) => $employee->whereIn('user_id', $userIds)))
            ->orderBy('appraisal_kra_id')
            ->orderBy('position')
            ->get()
            ->map(fn (AppraisalKpi $kpi) => [
                'key' => 'a:'.$kpi->id,
                'type' => 'appraisal',
                'id' => $kpi->id,
                'owner_id' => (int) $kpi->kra->appraisal->employee->user_id,
                'kra' => $kpi->kra->title,
                'title' => $kpi->title,
                'source' => $kpi->kra->appraisal->cycle?->name,
            ]);

        return $contractKpis->concat($appraisalKpis)->values();
    }

    /**
     * Turn a "s:<id>" / "a:<id>" key into task columns, if it belongs to the given person.
     */
    public function kpiColumns(?string $key, int $userId): ?array
    {
        if (! $key) {
            return ['staff_kpi_id' => null, 'appraisal_kpi_id' => null];
        }

        $kpi = $this->linkableKpis([$userId])->firstWhere('key', $key);

        if (! $kpi) {
            return null;
        }

        return $kpi['type'] === 'staff'
            ? ['staff_kpi_id' => $kpi['id'], 'appraisal_kpi_id' => null]
            : ['staff_kpi_id' => null, 'appraisal_kpi_id' => $kpi['id']];
    }

    /**
     * Today: overdue work, work due today or undated, and what was finished today.
     */
    public function today(Collection $userIds): Collection
    {
        $tasks = $this->base($userIds)
            ->where(fn (Builder $query) => $query
                ->where(fn (Builder $open) => $open->open()->where(fn (Builder $due) => $due
                    ->whereNull('due_date')
                    ->orWhereDate('due_date', '<=', today())
                    ->orWhereDate('start_date', today())))
                ->orWhereDate('completed_at', today()))
            ->orderByRaw('due_date is null')
            ->orderBy('due_date')
            ->orderByRaw('due_time is null')
            ->orderBy('due_time')
            ->get();

        return collect([
            'overdue' => $tasks->filter->isOverdue(),
            'due_today' => $tasks->filter(fn (Task $task) => $task->isOpen() && $task->due_date?->isToday() && ! $task->isOverdue()),
            'assigned_today' => $tasks->filter(fn (Task $task) => $task->isOpen()
                && $task->start_date?->isToday()
                && ! $task->due_date?->isToday()
                && ! $task->isOverdue()),
            'undated' => $tasks->filter(fn (Task $task) => $task->isOpen() && ! $task->due_date && ! $task->start_date?->isToday()),
            'done_today' => $tasks->reject->isOpen(),
        ]);
    }

    /**
     * The open tasks to do first today, from today()'s groups: overdue (longest overdue
     * first), then due today, starting today and undated; within each, urgent before high,
     * medium and low priority.
     *
     * @return Collection<int, Task>
     */
    public function topToday(Collection $today, int $limit = 3): Collection
    {
        $priority = ['urgent' => 0, 'high' => 1, 'medium' => 2, 'low' => 3];
        $rank = ['overdue' => 0, 'due_today' => 1, 'assigned_today' => 2, 'undated' => 3];

        return collect($rank)
            ->flatMap(fn (int $group, string $key) => $today->get($key, collect())->map(fn (Task $task) => [$group, $task]))
            ->sortBy([
                fn ($a, $b) => $a[0] <=> $b[0],
                fn ($a, $b) => ($priority[$a[1]->priority] ?? 2) <=> ($priority[$b[1]->priority] ?? 2),
                fn ($a, $b) => ($a[1]->dueAt()?->timestamp ?? PHP_INT_MAX) <=> ($b[1]->dueAt()?->timestamp ?? PHP_INT_MAX),
                fn ($a, $b) => $a[1]->id <=> $b[1]->id,
            ])
            ->map(fn ($pair) => $pair[1])
            ->unique('id')
            ->take($limit)
            ->values();
    }

    /** Tasks that start, are due or were finished in the period (whole days). @return Collection<int, Task> */
    public function between(Collection $userIds, Carbon $from, Carbon $to): Collection
    {
        // "Up to the next day" rather than the last day's date: some databases store a time with the date.
        $dates = [$from->toDateString(), $to->copy()->addDay()->toDateString()];

        return $this->base($userIds)
            ->where(fn (Builder $query) => $query
                ->where(fn (Builder $due) => $due->where('due_date', '>=', $dates[0])->where('due_date', '<', $dates[1]))
                ->orWhere(fn (Builder $start) => $start->where('start_date', '>=', $dates[0])->where('start_date', '<', $dates[1]))
                ->orWhereBetween('completed_at', [$from->copy()->startOfDay(), $to->copy()->endOfDay()]))
            ->orderBy('due_date')
            ->orderByRaw('due_time is null')
            ->orderBy('due_time')
            ->get();
    }

    /**
     * One week (Monday–Sunday) grouped by day, by due date or completion date.
     *
     * @return Collection<string, Collection<int, Task>> keyed Y-m-d for each day
     */
    public function week(Collection $userIds, Carbon $weekStart): Collection
    {
        $weekEnd = $weekStart->copy()->endOfWeek();
        $tasks = $this->between($userIds, $weekStart, $weekEnd);

        // Place each task on its assigned (start) day when that falls in this
        // week, otherwise on its due day, otherwise on the day it was finished.
        $anchor = fn (Task $task) => $task->start_date?->between($weekStart, $weekEnd)
            ? $task->start_date
            : ($task->due_date?->between($weekStart, $weekEnd) ? $task->due_date : $task->completed_at);

        return collect(range(0, 6))->mapWithKeys(function (int $offset) use ($weekStart, $tasks, $anchor) {
            $day = $weekStart->copy()->addDays($offset);

            return [$day->toDateString() => $tasks->filter(fn (Task $task) => $anchor($task)?->isSameDay($day))->values()];
        });
    }

    /**
     * Past: anything due before today or completed before today.
     */
    public function past(Collection $userIds, array $filters): Builder
    {
        return $this->base($userIds)
            ->where(fn (Builder $query) => $query
                ->whereDate('due_date', '<', today())
                ->orWhereDate('completed_at', '<', today()))
            ->when(($filters['outcome'] ?? null) === 'completed', fn (Builder $q) => $q->where('status', 'completed'))
            ->when(($filters['outcome'] ?? null) === 'missed', fn (Builder $q) => $q->open())
            ->when($filters['from'] ?? null, fn (Builder $q, $from) => $q->whereDate('due_date', '>=', $from))
            ->when($filters['to'] ?? null, fn (Builder $q, $to) => $q->whereDate('due_date', '<=', $to))
            ->when($filters['kpi'] ?? null, function (Builder $q, string $key) {
                [$type, $id] = array_pad(explode(':', $key, 2), 2, null);
                $q->where($type === 's' ? 'staff_kpi_id' : 'appraisal_kpi_id', (int) $id);
            })
            ->orderByDesc('due_date')
            ->orderByDesc('completed_at');
    }

    /**
     * Per-KPI task progress for the given people: this week and overall.
     *
     * "progress" is the average progress of the KPI's tasks, where a completed
     * task counts as 100% and an open task counts at its own progress %.
     */
    public function kpiSummary(Collection $kpis, Carbon $weekStart): Collection
    {
        if ($kpis->isEmpty()) {
            return collect();
        }

        $weekEnd = $weekStart->copy()->endOfWeek();
        $tasks = Task::query()
            ->where(fn (Builder $query) => $query
                ->whereIn('staff_kpi_id', $kpis->where('type', 'staff')->pluck('id'))
                ->orWhereIn('appraisal_kpi_id', $kpis->where('type', 'appraisal')->pluck('id')))
            ->get(['id', 'staff_kpi_id', 'appraisal_kpi_id', 'status', 'progress_percent', 'start_date', 'due_date', 'due_time', 'completed_at']);

        $progress = fn (Collection $list) => $list->isEmpty()
            ? 0
            : (int) round($list->avg(fn (Task $task) => $task->status === 'completed' ? 100 : min(100, (float) $task->progress_percent)));

        return $kpis->map(function (array $kpi) use ($tasks, $weekStart, $weekEnd, $progress) {
            $column = $kpi['type'] === 'staff' ? 'staff_kpi_id' : 'appraisal_kpi_id';
            $linked = $tasks->where($column, $kpi['id']);
            $thisWeek = $linked->filter(fn (Task $task) => ($task->completed_at ?? $task->due_date ?? $task->start_date)?->between($weekStart, $weekEnd));

            return $kpi + [
                'total' => $linked->count(),
                'completed' => $linked->where('status', 'completed')->count(),
                'open' => $linked->filter->isOpen()->count(),
                'overdue' => $linked->filter->isOverdue()->count(),
                'progress' => $progress($linked),
                'week_total' => $thisWeek->count(),
                'week_completed' => $thisWeek->where('status', 'completed')->count(),
                'week_progress' => $progress($thisWeek),
            ];
        });
    }

    /**
     * Tasks linked to each KPI, open ones first (soonest due), then the latest finished.
     *
     * @return Collection<string, Collection<int, Task>> keyed by KPI key
     */
    public function kpiTasks(Collection $kpis): Collection
    {
        if ($kpis->isEmpty()) {
            return collect();
        }

        return Task::with(['kpi.kra', 'staffKpi', 'assignee:id,name', 'creator:id,name', 'activity:id,title'])
            ->where(fn (Builder $query) => $query
                ->whereIn('staff_kpi_id', $kpis->where('type', 'staff')->pluck('id'))
                ->orWhereIn('appraisal_kpi_id', $kpis->where('type', 'appraisal')->pluck('id')))
            ->get()
            ->sortBy(fn (Task $task) => $task->isOpen()
                ? [0, $task->dueAt()?->timestamp ?? PHP_INT_MAX]
                : [1, -($task->completed_at?->timestamp ?? 0)])
            ->groupBy(fn (Task $task) => $task->staff_kpi_id ? 's:'.$task->staff_kpi_id : 'a:'.$task->appraisal_kpi_id);
    }

    /**
     * Figures and day-by-day tasks for a weekly report.
     */
    public function weeklyReport(Collection $userIds, Carbon $weekStart): array
    {
        $weekEnd = $weekStart->copy()->endOfWeek();
        $days = $this->week($userIds, $weekStart);
        $tasks = $days->flatten(1)->unique('id')->values();
        $completed = $tasks->where('status', 'completed');
        $onTime = $completed->filter(fn (Task $task) => ! $task->due_date || ! $task->completed_at || $task->completed_at->startOfMinute()->lte($task->dueAt()));

        // Open work from before this week that is still not done.
        $carriedOver = $this->base($userIds)->open()
            ->whereDate('due_date', '<', $weekStart->toDateString())
            ->whereNotIn('id', $tasks->pluck('id'))
            ->orderBy('due_date')->get();

        return [
            'days' => $days,
            'carriedOver' => $carriedOver,
            'summary' => [
                'planned' => $tasks->count(),
                'completed' => $completed->count(),
                'on_time' => $onTime->count(),
                'open' => $tasks->filter->isOpen()->count(),
                'overdue' => $tasks->filter->isOverdue()->count() + $carriedOver->count(),
                'completion_rate' => $tasks->count() ? (int) round($completed->count() / $tasks->count() * 100) : 0,
                'kpi_linked' => $tasks->filter(fn (Task $task) => $task->staff_kpi_id || $task->appraisal_kpi_id)->count(),
            ],
        ];
    }

    /**
     * The next working day after today (or after the given date), skipping weekends.
     */
    public function nextWorkingDay(?Carbon $from = null): Carbon
    {
        $date = ($from ?? today())->copy()->startOfDay()->addDay();

        while ($date->isWeekend()) {
            $date->addDay();
        }

        return $date;
    }

    /**
     * Move one task to the next working day.
     */
    public function moveToNextDay(Task $task): Task
    {
        $task->update(['due_date' => $this->nextWorkingDay()]);

        return $task->fresh();
    }

    /**
     * Roll every open task that is due today or overdue to the next working day.
     * Only tasks assigned to the given people are touched. Returns the number moved.
     */
    public function movePendingToNextDay(Collection $userIds): int
    {
        $target = $this->nextWorkingDay();

        return Task::query()
            ->whereIn('assigned_to', $userIds)
            ->open()
            ->whereNotNull('due_date')
            ->whereDate('due_date', '<=', today())
            ->update(['due_date' => $target->toDateString()]);
    }

    public function stats(Collection $userIds, Carbon $weekStart): array
    {
        $weekEnd = $weekStart->copy()->endOfWeek();

        return [
            'due_today' => $this->base($userIds)->open()->whereDate('due_date', today())
                ->where(fn (Builder $q) => $q->whereNull('due_time')->orWhere('due_time', '>=', now()->format('H:i:s')))->count(),
            'overdue' => $this->base($userIds)->overdue()->count(),
            'week_done' => $this->base($userIds)->where('status', 'completed')->whereBetween('completed_at', [$weekStart, $weekEnd])->count(),
            'week_total' => $this->base($userIds)->whereBetween('due_date', [$weekStart->toDateString(), $weekEnd->toDateString()])->count(),
        ];
    }

    private function base(Collection $userIds): Builder
    {
        return Task::with(['kpi.kra', 'staffKpi', 'assignee:id,name', 'creator:id,name', 'activity:id,title'])
            ->whereIn('assigned_to', $userIds);
    }
}
