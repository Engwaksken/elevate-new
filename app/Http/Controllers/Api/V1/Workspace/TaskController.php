<?php

namespace App\Http\Controllers\Api\V1\Workspace;

use App\Http\Controllers\Controller;
use App\Models\Task;
use App\Services\StaffTaskService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** My tasks in the app: today, this week and past; add, update and complete. */
class TaskController extends Controller
{
    public function __construct(private StaffTaskService $tasks)
    {
    }

    public function index(Request $request)
    {
        $user = $request->user();
        $scope = collect([$user->id]);
        $view = in_array($request->get('view'), ['today', 'week', 'past'], true) ? $request->get('view') : 'today';
        $weekStart = $this->weekStart($request->get('week'));

        $groups = match ($view) {
            'week' => $this->tasks->week($scope, $weekStart)->map(fn ($tasks, $day) => [
                'key' => $day,
                'label' => Carbon::parse($day)->format('l j M'),
                'tasks' => $tasks->map(fn (Task $t) => $this->task($t))->values(),
            ])->values(),
            'past' => collect([[
                'key' => 'past',
                'label' => 'Past',
                'tasks' => $this->tasks->past($scope, $request->only(['outcome']))->limit(100)->get()->map(fn (Task $t) => $this->task($t))->values(),
            ]]),
            default => $this->tasks->today($scope)->map(fn ($tasks, $key) => [
                'key' => $key,
                'label' => ['overdue' => 'Overdue', 'due_today' => 'Due today', 'assigned_today' => 'Starting today', 'undated' => 'No due date', 'done_today' => 'Done today'][$key] ?? $key,
                'tasks' => $tasks->map(fn (Task $t) => $this->task($t))->values(),
            ])->values(),
        };

        return response()->json([
            'view' => $view,
            'week_start' => $weekStart->toDateString(),
            'groups' => $groups,
            'stats' => $this->tasks->stats($scope, $weekStart),
            'kpis' => $this->tasks->linkableKpis([$user->id])->map(fn ($k) => ['key' => $k['key'], 'title' => $k['title'], 'kra' => $k['kra']])->values(),
            'priorities' => Task::PRIORITIES,
        ]);
    }

    public function store(Request $request)
    {
        $user = $request->user();
        $data = $request->validate([
            'title' => ['required', 'string', 'max:190'],
            'description' => ['nullable', 'string', 'max:5000'],
            'kpi' => ['nullable', 'string', 'max:30'],
            'start_date' => ['nullable', 'date', 'required_with:start_time'],
            'start_time' => ['nullable', 'date_format:H:i'],
            'due_date' => ['nullable', 'date', 'after_or_equal:start_date', 'required_with:due_time'],
            'due_time' => ['nullable', 'date_format:H:i'],
            'priority' => ['nullable', Rule::in(Task::PRIORITIES)],
        ]);
        if (Task::startsAfterDue($data['start_date'] ?? null, $data['start_time'] ?? null, $data['due_date'] ?? null, $data['due_time'] ?? null)) {
            throw ValidationException::withMessages(['due_time' => 'The task cannot be due before it starts.']);
        }

        $columns = $this->tasks->kpiColumns($data['kpi'] ?? null, $user->id);
        if ($columns === null) {
            throw ValidationException::withMessages(['kpi' => 'Choose one of your own KPIs.']);
        }
        unset($data['kpi']);

        $task = Task::create($data + $columns + [
            'priority' => $data['priority'] ?? 'medium',
            'assigned_to' => $user->id,
            'created_by' => $user->id,
            'status' => 'not_started',
            'progress_percent' => 0,
        ]);

        return response()->json(['message' => 'Task added.', 'task' => $this->task($task->fresh())], 201);
    }

    public function update(Request $request, Task $task)
    {
        abort_unless($this->tasks->canManage($request->user(), $task), 403, 'You cannot change this task.');

        $data = $request->validate([
            'status' => ['required', Rule::in(['not_started', 'in_progress', 'completed'])],
            'progress_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'outcome' => ['nullable', 'string', 'max:5000'],
        ]);

        $task->update(array_filter(['outcome' => $data['outcome'] ?? null], fn ($v) => $v !== null) + ($data['status'] === 'completed'
            ? ['status' => 'completed', 'progress_percent' => 100, 'completed_at' => $task->completed_at ?? now()]
            : ['status' => $data['status'], 'progress_percent' => $data['progress_percent'] ?? $task->progress_percent, 'completed_at' => null]));

        return response()->json(['message' => $data['status'] === 'completed' ? 'Task marked as done.' : 'Task updated.', 'task' => $this->task($task->fresh())]);
    }

    public function move(Request $request, Task $task)
    {
        abort_unless($this->tasks->canManage($request->user(), $task), 403, 'You cannot change this task.');
        $this->tasks->moveToNextDay($task);

        return response()->json(['message' => 'Moved to '.$this->tasks->nextWorkingDay()->format('D d M').'.', 'task' => $this->task($task->fresh())]);
    }

    private function task(Task $t): array
    {
        return [
            'id' => $t->id,
            'title' => $t->title,
            'description' => $t->description,
            'priority' => $t->priority,
            'status' => $t->status,
            'progress_percent' => (float) $t->progress_percent,
            'start_date' => $t->start_date?->toDateString(),
            'start_time' => $t->timeOf('start'),
            'due_date' => $t->due_date?->toDateString(),
            'due_time' => $t->timeOf('due'),
            'completed_at' => $t->completed_at?->toIso8601String(),
            'overdue' => $t->isOverdue(),
            'outcome' => $t->outcome,
            'kpi' => $t->kpiTitle(),
            'assigned_by' => $t->creator?->name,
            'workplan' => $t->activity_id !== null,
        ];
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
