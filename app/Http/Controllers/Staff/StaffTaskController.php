<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Concerns\ExportsTables;
use App\Http\Controllers\Controller;
use App\Models\Task;
use App\Services\StaffTaskService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class StaffTaskController extends Controller
{
    use ExportsTables;
    public const VIEWS = ['today', 'week', 'past', 'team', 'kpis'];

    public function __construct(private StaffTaskService $tasks)
    {
    }

    public function index(Request $request): View|\Symfony\Component\HttpFoundation\Response
    {
        $user = $request->user();
        $view = in_array($request->get('view'), self::VIEWS, true) ? $request->get('view') : 'today';
        $teamIds = $this->tasks->teamMemberIds($user);

        if ($view === 'team' && $teamIds->isEmpty()) {
            $view = 'today';
        }

        // Team view covers everyone the user supervises, optionally narrowed to one member.
        // KPI progress is the user's own unless they pick their team or one member.
        $pickedTeam = $view === 'team' || ($view === 'kpis' && ($request->get('member') === 'team' || $teamIds->contains($request->integer('member'))));
        $scope = $pickedTeam && $teamIds->isNotEmpty()
            ? ($teamIds->contains($member = $request->integer('member')) ? collect([$member]) : $teamIds)
            : collect([$user->id]);

        $weekStart = $this->weekStart($request->get('week'));

        $assignable = $this->tasks->assignableUsers($user);
        $kpis = $this->tasks->linkableKpis($assignable->pluck('id'));
        $scopeKpis = $kpis->whereIn('owner_id', $scope)->values();
        $kpiSummary = in_array($view, ['kpis', 'past'], true) ? $this->tasks->kpiSummary($scopeKpis, $weekStart) : collect();

        if (($format = $this->exportFormat($request)) && in_array($request->query('period'), ['week', 'month'], true)) {
            return $this->exportPeriod($request, $format, $user, $teamIds);
        }
        if ($format && $view === 'kpis') {
            return $this->exportTable($format, 'KPI progress - Week of '.$weekStart->format('d M Y'), $kpiSummary, [
                'KRA' => 'kra',
                'KPI' => 'title',
                'Staff member' => fn (array $kpi) => $assignable->firstWhere('id', $kpi['owner_id'])?->name,
                'Progress %' => 'progress',
                'Tasks done' => 'completed',
                'Tasks' => 'total',
                'Overdue' => 'overdue',
                'Done this week' => 'week_completed',
                'Tasks this week' => 'week_total',
            ]);
        }
        if ($format) {
            $source = match ($view) {
                'past' => $this->tasks->past($scope, $request->only(['outcome', 'from', 'to', 'kpi'])),
                'week' => $this->tasks->week($scope, $weekStart)->flatten(1)->unique('id')->values(),
                'team' => $this->tasks->today($scope)->flatten(1)
                    ->merge($this->tasks->week($scope, $weekStart)->flatten(1))->unique('id')->values(),
                default => $this->tasks->today($scope)->flatten(1)->unique('id')->values(),
            };
            $titles = ['today' => 'My Tasks - Today', 'week' => 'My Tasks - Week of '.$weekStart->format('d M Y'), 'past' => 'My Tasks - Past', 'team' => 'Team Tasks'];

            return $this->exportTable($format, $titles[$view] ?? 'My Tasks', $source, $this->exportColumns());
        }

        return view('staff.tasks.index', [
            'view' => $view,
            'weekStart' => $weekStart,
            'today' => in_array($view, ['today', 'team'], true) ? $this->tasks->today($scope) : null,
            'week' => in_array($view, ['week', 'team'], true) ? $this->tasks->week($scope, $weekStart) : null,
            'past' => $view === 'past'
                ? $this->tasks->past($scope, $request->only(['outcome', 'from', 'to', 'kpi']))->paginate(20)->withQueryString()
                : null,
            'stats' => $this->tasks->stats($scope, $weekStart),
            'kpiSummary' => $kpiSummary,
            'kpiTasks' => $view === 'kpis' ? $this->tasks->kpiTasks($scopeKpis) : collect(),
            'kpiWho' => ! $pickedTeam || $teamIds->isEmpty() ? 'me' : ($request->get('member') === 'team' ? 'team' : (string) $scope->first()),
            'kpis' => $kpis,
            'assignable' => $assignable,
            'team' => $assignable->whereIn('id', $teamIds),
            'hasTeam' => $teamIds->isNotEmpty(),
        ]);
    }

    /** Columns of every task export. @return array<string, string|\Closure> */
    private function exportColumns(): array
    {
        return [
            'Task' => 'title',
            'Assignee' => 'assignee.name',
            'KPI' => fn (Task $t) => $t->kpiTitle(),
            'Activity' => 'activity.title',
            'Priority' => fn ($r) => str_replace('_', ' ', (string) $r->priority),
            'Start' => 'start_date',
            'Start time' => fn (Task $t) => $t->timeOf('start'),
            'Due' => 'due_date',
            'Due time' => fn (Task $t) => $t->timeOf('due'),
            'Progress %' => 'progress_percent',
            'Status' => fn ($r) => str_replace('_', ' ', (string) $r->status),
            'Completed At' => 'completed_at',
            'Outcome' => 'outcome',
            'Assigned By' => 'creator.name',
        ];
    }

    /** One week's or one month's tasks: my own, my whole team's, or one team member's. */
    private function exportPeriod(Request $request, string $format, \App\Models\User $user, \Illuminate\Support\Collection $teamIds)
    {
        $member = $request->query('who');
        [$scope, $who] = match (true) {
            $member === 'team' && $teamIds->isNotEmpty() => [$teamIds, 'My team'],
            $teamIds->contains((int) $member) => [collect([(int) $member]), \App\Models\User::findOrFail((int) $member)->name],
            default => [collect([$user->id]), $user->name],
        };

        if ($request->query('period') === 'month') {
            $month = (string) $request->query('month');
            $from = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month) ? Carbon::createFromFormat('!Y-m', $month) : today()->startOfMonth();
            $to = $from->copy()->endOfMonth();
            $label = $from->format('F Y');
        } else {
            $from = $this->weekStart(is_string($request->query('week')) ? $request->query('week') : null);
            $to = $from->copy()->endOfWeek();
            $label = 'Week of '.$from->format('d M Y');
        }

        $tasks = $this->tasks->between($scope, $from, $to);
        $done = $tasks->where('status', 'completed')->count();

        return $this->exportTable($format, 'Tasks - '.$who.' - '.$label, $tasks, $this->exportColumns(), [
            'Staff' => $who,
            'Period' => $from->format('d M Y').' to '.$to->format('d M Y'),
            'Tasks' => $tasks->count(),
            'Completed' => $done.($tasks->count() ? ' ('.round($done / $tasks->count() * 100).'%)' : ''),
            'Overdue' => $tasks->filter->isOverdue()->count(),
        ]);
    }

    /**
     * Add one task, or several at once ("tasks" rows), each with its own KPI,
     * priority and dates. All rows go to the same assignee.
     */
    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();

        if (! is_array($request->input('tasks'))) {
            $data = $this->validated($request);
            Task::create($data + ['created_by' => $user->id, 'status' => 'not_started', 'progress_percent' => 0]);

            return back()->with('success', (int) $data['assigned_to'] === $user->id ? 'Task added.' : 'Task assigned.');
        }

        // Ignore rows left completely blank (e.g. an extra row the user added but did not fill).
        $rows = collect($request->input('tasks'))
            ->filter(fn ($row) => is_array($row) && filled($row['title'] ?? null))
            ->values();

        if ($rows->isEmpty()) {
            throw ValidationException::withMessages(['tasks' => 'Add at least one task title.']);
        }

        $request->validate([
            'assigned_to' => ['nullable', 'integer'],
            'tasks' => ['array', 'max:30'],
            'tasks.*.title' => ['nullable', 'string', 'max:190'],
            'tasks.*.description' => ['nullable', 'string', 'max:5000'],
            'tasks.*.kpi' => ['nullable', 'string', 'max:30'],
            'tasks.*.priority' => ['nullable', Rule::in(Task::PRIORITIES)],
            'tasks.*.start_date' => ['nullable', 'date', 'required_with:tasks.*.start_time'],
            'tasks.*.start_time' => ['nullable', 'date_format:H:i'],
            'tasks.*.due_date' => ['nullable', 'date', 'required_with:tasks.*.due_time'],
            'tasks.*.due_time' => ['nullable', 'date_format:H:i'],
        ], [
            'tasks.*.start_date.required_with' => 'Choose a start date to go with the start time.',
            'tasks.*.due_date.required_with' => 'Choose a due date to go with the due time.',
        ], ['tasks.*.title' => 'task title', 'tasks.*.start_date' => 'start date', 'tasks.*.due_date' => 'due date', 'tasks.*.start_time' => 'start time', 'tasks.*.due_time' => 'due time']);

        $prepared = $rows->map(function (array $row, int $i) use ($request) {
            if (Task::startsAfterDue($row['start_date'] ?? null, $row['start_time'] ?? null, $row['due_date'] ?? null, $row['due_time'] ?? null)) {
                throw ValidationException::withMessages(['tasks' => 'Task '.($i + 1).' (“'.$row['title'].'”): it cannot be due before it starts.']);
            }

            return $this->prepare([
                'title' => $row['title'],
                'description' => $row['description'] ?? null,
                'assigned_to' => $request->input('assigned_to'),
                'kpi' => $row['kpi'] ?? null,
                'start_date' => $row['start_date'] ?? null,
                'start_time' => $row['start_time'] ?? null,
                'due_date' => $row['due_date'] ?? null,
                'due_time' => $row['due_time'] ?? null,
                'priority' => $row['priority'] ?? 'medium',
            ], $request->user());
        });

        \Illuminate\Support\Facades\DB::transaction(fn () => $prepared->each(fn (array $data) => Task::create($data + [
            'created_by' => $user->id,
            'status' => 'not_started',
            'progress_percent' => 0,
        ])));

        $count = $prepared->count();
        $assignee = (int) $prepared->first()['assigned_to'];

        return back()->with('success', $count.' task'.($count === 1 ? '' : 's').($assignee === $user->id ? ' added.' : ' assigned.'));
    }

    /** Weekly report PDF for me, or for one member of my team. */
    public function weeklyReport(Request $request, \App\Services\WeeklyTaskReportService $reports)
    {
        $user = $request->user();
        $weekStart = $this->weekStart($request->get('week'));
        $member = $request->integer('member');
        $person = $member && $member !== $user->id && $this->tasks->teamMemberIds($user)->contains($member)
            ? \App\Models\User::findOrFail($member)
            : $user;

        return response($reports->pdf($person, $weekStart), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename='.$reports->filename($person, $weekStart),
        ]);
    }

    public function update(Request $request, Task $task): RedirectResponse
    {
        abort_unless($this->tasks->canManage($request->user(), $task), 403);

        $data = $this->validated($request, $task) + $request->validate([
            'status' => ['required', Rule::in(['not_started', 'in_progress', 'returned_for_revision', 'completed'])],
            'progress_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'outcome' => ['nullable', 'string', 'max:5000'],
        ]);

        $task->update($data + $this->completion($task, $data['status'], $data['progress_percent'] ?? null));

        return back()->with('success', 'Task updated.');
    }

    public function complete(Request $request, Task $task): RedirectResponse
    {
        abort_unless($this->tasks->canManage($request->user(), $task), 403);

        $data = $request->validate(['outcome' => ['nullable', 'string', 'max:5000']]);

        $task->update(['outcome' => $data['outcome'] ?? $task->outcome] + $this->completion($task, 'completed', 100));

        return back()->with('success', 'Task marked as done.');
    }

    public function moveToNextDay(Request $request, Task $task): RedirectResponse
    {
        abort_unless($this->tasks->canManage($request->user(), $task), 403);

        $this->tasks->moveToNextDay($task);

        return back()->with('success', 'Task moved to the next working day ('.$this->tasks->nextWorkingDay()->format('D d M').').');
    }

    public function moveAllPending(Request $request): RedirectResponse
    {
        $user = $request->user();
        // Scope: my tasks, or my whole team when the user manages people.
        $scope = $request->boolean('team') && $this->tasks->teamMemberIds($user)->isNotEmpty()
            ? $this->tasks->teamMemberIds($user)
            : collect([$user->id]);

        $moved = $this->tasks->movePendingToNextDay($scope);

        return back()->with(
            'success',
            $moved === 0
                ? 'Nothing pending to move.'
                : $moved.' pending task'.($moved === 1 ? '' : 's').' moved to '.$this->tasks->nextWorkingDay()->format('D d M').'.'
        );
    }

    public function destroy(Request $request, Task $task): RedirectResponse
    {
        // Workplan tasks are managed from Planning & Delivery; only personal tasks are deleted here.
        abort_unless($task->activity_id === null && (int) $task->created_by === $request->user()->id, 403);

        $task->delete();

        return back()->with('success', 'Task deleted.');
    }

    private function validated(Request $request, ?Task $task = null): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:190'],
            'description' => ['nullable', 'string', 'max:5000'],
            'assigned_to' => ['nullable', 'integer'],
            'kpi' => ['nullable', 'string', 'max:30'],
            'start_date' => ['nullable', 'date', 'required_with:start_time'],
            'start_time' => ['nullable', 'date_format:H:i'],
            'due_date' => ['nullable', 'date', 'after_or_equal:start_date', 'required_with:due_time'],
            'due_time' => ['nullable', 'date_format:H:i'],
            'priority' => ['required', Rule::in(Task::PRIORITIES)],
        ]);
        if (Task::startsAfterDue($data['start_date'] ?? null, $data['start_time'] ?? null, $data['due_date'] ?? null, $data['due_time'] ?? null)) {
            throw ValidationException::withMessages(['due_time' => 'The task cannot be due before it starts.']);
        }

        return $this->prepare($data, $request->user(), $task);
    }

    /** Resolve the assignee and KPI columns for validated task fields. */
    private function prepare(array $data, \App\Models\User $user, ?Task $task = null): array
    {
        $assignable = $this->tasks->assignableUsers($user)->pluck('id');

        $data['assigned_to'] = (int) ($data['assigned_to'] ?? $task?->assigned_to ?? $user->id);

        // Reassigning is limited to yourself and your team; an existing assignee may stay as is.
        if (! $assignable->contains($data['assigned_to']) && (int) $task?->assigned_to !== $data['assigned_to']) {
            throw ValidationException::withMessages(['assigned_to' => 'You can only assign tasks to yourself or your team.']);
        }

        $columns = $this->tasks->kpiColumns($data['kpi'] ?? null, $data['assigned_to']);

        if ($columns === null) {
            throw ValidationException::withMessages(['kpi' => 'Choose one of the assignee’s own KPIs.']);
        }

        unset($data['kpi']);

        return $data + $columns;
    }

    private function completion(Task $task, string $status, mixed $progress): array
    {
        if ($status === 'completed') {
            return ['status' => 'completed', 'progress_percent' => 100, 'completed_at' => $task->completed_at ?? now()];
        }

        return ['status' => $status, 'progress_percent' => $progress ?? $task->progress_percent, 'completed_at' => null];
    }

    private function weekStart(?string $week): Carbon
    {
        try {
            $date = $week ? Carbon::parse($week) : today();
        } catch (\Throwable) {
            $date = today();
        }

        return $date->copy()->startOfWeek(Carbon::MONDAY);
    }
}
