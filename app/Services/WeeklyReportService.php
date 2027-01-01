<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\StaffKpi;
use App\Models\Task;
use App\Models\User;
use App\Models\WeeklyReport;
use App\Models\WeeklyReportItem;
use App\Services\Planning\KpiProgressService;
use App\Services\Planning\PlanningWorkItems;
use App\Support\ExecutiveKpis;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Weekly plans and reports, built from the person's tasks. Only the person and their current
 * supervisor (the Board Chair for the Executive Director) read one; others see at most whether it came in.
 */
final class WeeklyReportService
{
    public const TASK_STATUSES = ['not_started' => 'Not started', 'in_progress' => 'In progress', 'completed' => 'Done'];

    /** What the website and the app may send. Items are keyed by task id. */
    public const RULES = [
        'week' => ['required', 'date'],
        'priorities' => ['nullable', 'string', 'max:5000'], 'challenges' => ['nullable', 'string', 'max:5000'], 'solutions' => ['nullable', 'string', 'max:5000'], 'support_needed' => ['nullable', 'string', 'max:5000'],
        'items' => ['nullable', 'array', 'max:80'],
        'items.*.left_out' => ['nullable', 'boolean'],
        'items.*.task_status' => ['nullable', 'in:not_started,in_progress,completed'],
        'items.*.estimated_hours' => ['nullable', 'numeric', 'min:0', 'max:80'],
        'items.*.deliverable' => ['nullable', 'string', 'max:500'],
        'items.*.achievement' => ['nullable', 'string', 'max:5000'],
        'items.*.achieved_value' => ['nullable', 'numeric', 'min:0', 'max:999999999999'],
        'items.*.evidence' => ['nullable', 'string', 'max:5000'],
        'items.*.file' => ['nullable'],
    ];

    public function __construct(private StaffTaskService $tasks, private KpiProgressService $progress, private NotificationDispatcher $notifications) {}

    public static function ready(): bool
    {
        static $ready = false;

        return $ready = $ready || Schema::hasTable('weekly_report_items');
    }

    /* ------------------------------------------------------------- access */

    /** People whose reports this person reviews. */
    public function reviewedUserIds(User $user): Collection
    {
        $ids = ExecutiveKpis::withoutPrivate(Employee::query())->where('supervisor_user_id', $user->id)->pluck('user_id');
        if (ExecutiveKpis::isChair($user)) {
            $ids = $ids->merge(ExecutiveKpis::onlyPrivate(Employee::query())->pluck('user_id'));
        }

        return $ids->filter()->map(fn ($id) => (int) $id)->reject(fn ($id) => $id === (int) $user->id)->unique()->values();
    }

    public function canReview(User $user, WeeklyReport $report): bool
    {
        return $user->isActive() && $this->reviewedUserIds($user)->contains((int) $report->user_id);
    }

    public function canView(User $user, WeeklyReport $report): bool
    {
        return (int) $report->user_id === (int) $user->id || ($report->status !== 'draft' && $this->canReview($user, $report));
    }

    /** HR and the Executive Director see who has submitted, not what was written. */
    public function seesStatus(User $user): bool
    {
        return $user->isSuperAdmin() || $user->hasPermission('hr.manage') || $user->hasAnyRole(['hr', ExecutiveKpis::EXECUTIVE_ROLE]);
    }

    public function reviewersOf(User $person): Collection
    {
        $employee = Employee::where('user_id', $person->id)->first();
        if (ExecutiveKpis::isPrivate($employee)) {
            return ExecutiveKpis::chairs($employee);
        }
        $supervisor = $employee?->supervisor_user_id && (int) $employee->supervisor_user_id !== (int) $person->id ? User::find($employee->supervisor_user_id) : null;

        return collect([$supervisor?->isActive() ? $supervisor : null])->filter()->values();
    }

    /* ------------------------------------------------------------- writing */

    public static function monday(?string $week): Carbon
    {
        try {
            $date = $week ? Carbon::parse($week) : today();
        } catch (\Throwable) {
            $date = today();
        }

        return $date->copy()->startOfWeek(Carbon::MONDAY)->startOfDay();
    }

    /** @return array{0: Carbon, 1: array, 2: array, 3: array} the week, the texts, the activities and their files */
    public static function input(Request $request): array
    {
        $rules = self::RULES;
        $rules['week'][] = 'before_or_equal:'.today()->addWeeks(5)->toDateString();
        $rules['items.*.file'][] = \App\Support\ManyFiles::rule(['mimes:pdf,jpg,jpeg,png,doc,docx,xls,xlsx,csv', 'max:10240']);
        $data = $request->validate($rules, [], ['items.*.estimated_hours' => 'estimated hours', 'items.*.achieved_value' => 'result', 'items.*.file' => 'evidence file', 'items.*.achievement' => 'achievement', 'items.*.deliverable' => 'deliverable', 'items.*.evidence' => 'evidence']);
        $items = collect($data['items'] ?? []);

        return [self::monday($data['week']), collect($data)->only(['priorities', 'challenges', 'solutions', 'support_needed'])->all(),
            $items->map(fn ($row) => collect($row)->except('file')->all())->all(), $items->map(fn ($row) => $row['file'] ?? null)->filter()->all()];
    }

    /** The person's approved KPIs with a target, and how far each one is. */
    public function targets(User $user, Carbon $monday): Collection
    {
        return StaffKpi::with('employee')->whereHas('employee', fn ($q) => $q->where('user_id', $user->id))->where('status', 'approved')->whereNotNull('target_value')
            ->where(fn ($q) => $q->whereNull('employment_contract_id')->orWhereHas('contract', fn ($c) => $c->whereIn('status', ['active', 'draft'])))->orderBy('position')->get()
            ->map(fn ($kpi) => ['kpi' => $kpi, 'overview' => $this->progress->overview($kpi, WeeklyReport::friday($monday))]);
    }

    /** Reports of other weeks still waiting for this reviewer. */
    public function waitingElsewhere(Collection $userIds, Carbon $monday): Collection
    {
        return WeeklyReport::with('user:id,name')->whereIn('user_id', $userIds)->where('status', 'submitted')->whereDate('week_start', '!=', $monday->toDateString())->orderBy('week_start')->limit(50)->get();
    }

    /**
     * The app saves one activity at a time. Before submitting, the week's other tasks are added and all
     * are brought up to date, so none is missing from the report without the person having left it out.
     */
    public function fillFromTasks(User $person, Carbon $monday): WeeklyReport
    {
        $report = $this->find($person, $monday);
        abort_unless($report->isEditable(), 403, 'This report has been submitted, so it can no longer be changed.');
        $rows = $this->rows($report)->filter(fn ($item) => $item->task)->keyBy('task_id')->map(fn ($item) => ['left_out' => $item->left_out, 'achieved_value' => $item->achieved_value]);

        return $this->save($person, $monday, [], $rows->all());
    }

    public function find(User $person, Carbon $monday): WeeklyReport
    {
        return WeeklyReport::with(['items.staffKpi', 'items.task.staffKpi', 'reviewer:id,name'])->where('user_id', $person->id)->whereDate('week_start', $monday->toDateString())->first()
            ?? (new WeeklyReport(['user_id' => $person->id, 'week_start' => $monday->toDateString()]))->setRelation('items', collect());
    }

    /**
     * What the form lists: activities already in the report, wherever their task has moved since,
     * then the week's other tasks.
     *
     * @return Collection<int, WeeklyReportItem>
     */
    public function rows(WeeklyReport $report): Collection
    {
        if (! $report->isEditable()) {
            return $report->items->where('left_out', false)->values();
        }
        $new = $this->tasks->between(collect([(int) $report->user_id]), $report->week_start, $report->week_start->copy()->addDays(6))
            ->whereNotIn('id', $report->items->pluck('task_id')->filter())
            ->map(fn (Task $task) => (new WeeklyReportItem(['task_id' => $task->id, 'title' => $task->title, 'staff_kpi_id' => $task->staff_kpi_id, 'achievement' => $task->outcome]))->setRelation('task', $task)->setRelation('staffKpi', $task->staffKpi));

        return $report->items->toBase()->concat($new)->values();
    }

    /** @param array<int, array<string, mixed>> $rows keyed by task id */
    public function save(User $person, Carbon $monday, array $data, array $rows, array $files = []): WeeklyReport
    {
        return DB::transaction(function () use ($person, $monday, $data, $rows, $files) {
            $report = $this->find($person, $monday);
            if ($report->exists) {
                WeeklyReport::whereKey($report->id)->lockForUpdate()->first();
            }
            abort_unless($report->isEditable(), 403, 'This report has been submitted, so it can no longer be changed.');
            $report->fill($data)->save();

            $allowed = $this->rows($report)->filter(fn ($item) => $item->task && (int) $item->task->assigned_to === (int) $person->id)->keyBy('task_id');
            foreach ($rows as $taskId => $row) {
                if ($item = $allowed->get((int) $taskId)) {
                    $this->saveItem($report, $item, $row, $files[$taskId] ?? null);
                }
            }

            // An activity whose task is gone or was given to somebody else has nothing left to report.
            $report->items()->where('left_out', false)->whereNull('achievement')
                ->whereDoesntHave('task', fn ($q) => $q->where('assigned_to', $person->id))->delete();

            return $this->find($person, $monday);
        });
    }

    private function saveItem(WeeklyReport $report, WeeklyReportItem $item, array $row, UploadedFile|array|null $file): void
    {
        $task = $item->task;
        $leftOut = ! empty($row['left_out']);
        $status = $row['task_status'] ?? null;
        // The task is brought up to date here too, so it is not reported in two places.
        if (! $leftOut) {
            $changes = filled($row['achievement'] ?? null) ? ['outcome' => mb_substr($row['achievement'], 0, 5000)] : [];
            if ($status && $status !== self::shownStatus($task->status)) {
                $changes += $status === 'completed' ? ['status' => 'completed', 'progress_percent' => 100, 'completed_at' => $task->completed_at ?? now()] : ['status' => $status, 'completed_at' => null];
            }
            if ($changes) {
                $task->update($changes);
            }
        }
        $countable = $task->staffKpi && $task->staffKpi->status === 'approved' && $task->staffKpi->target_value !== null;
        $values = array_intersect_key($row, array_flip(['estimated_hours', 'deliverable', 'achievement', 'evidence']));
        $item->fill($values + ['weekly_report_id' => $report->id, 'left_out' => $leftOut, 'title' => $task->title, 'staff_kpi_id' => $task->staff_kpi_id,
            'task_status' => self::shownStatus($task->status), 'achieved_value' => $countable ? ($row['achieved_value'] ?? null) : null]);
        $files = array_values(array_filter(is_array($file) ? $file : [$file]));
        if ($files) {
            $old = $item->evidence_path;
            $item->fill(['evidence_path' => $files[0]->store('weekly-evidence', 'local'), 'evidence_name' => mb_substr($files[0]->getClientOriginalName(), 0, 255)]);
            if ($old) {
                DB::afterCommit(fn () => Storage::disk('local')->delete($old));
            }
        }
        $item->save();
        if ($files) {
            $item->keepMoreFiles(array_slice($files, 1), 'weekly-evidence');
        }
    }

    public static function shownStatus(?string $status): string
    {
        return array_key_exists((string) $status, self::TASK_STATUSES) ? $status : 'in_progress';
    }

    public function submit(User $person, WeeklyReport $report): void
    {
        abort_unless((int) $report->user_id === (int) $person->id && $report->isEditable(), 403);
        $items = $report->items->where('left_out', false);
        $silent = $items->filter(fn ($i) => blank($i->achievement));
        $unproven = $items->filter(fn ($i) => (float) $i->achieved_value > 0 && blank($i->evidence) && ! $i->evidence_path);
        $reviewers = $this->reviewersOf($person);
        $problem = match (true) {
            $report->week_start->isFuture() => 'This week has not started yet. Your plan is saved; submit the report during or after the week.',
            $items->isEmpty() => 'Add at least one activity first.',
            $silent->isNotEmpty() => 'Say what was achieved, or why it was not done, for: '.$silent->pluck('title')->join(', ').'.',
            $unproven->isNotEmpty() => 'Add evidence for the results of: '.$unproven->pluck('title')->join(', ').'.',
            $reviewers->isEmpty() => 'There is nobody to review your report yet. Ask HR to set your supervisor.',
            default => null,
        };
        if ($problem) {
            throw ValidationException::withMessages(['report' => $problem]);
        }
        $report->update(['status' => 'submitted', 'submitted_at' => now(), 'reviewed_by' => null, 'reviewed_at' => null]);
        foreach ($reviewers as $reviewer) {
            $this->tell($reviewer, 'Weekly report to review', "{$person->name} submitted the report for {$report->range()}.", $report);
        }
    }

    public function withdraw(User $person, WeeklyReport $report): void
    {
        abort_unless((int) $report->user_id === (int) $person->id, 403);
        $this->move($report, ['submitted'], ['status' => 'draft', 'submitted_at' => null]);
    }

    /** Accepting adds the results to the KPIs. An accepted report can still be returned if a mistake turns up. */
    public function review(User $by, WeeklyReport $report, bool $accept, ?string $comment): void
    {
        abort_unless($this->canReview($by, $report), 403);
        if (! $accept && blank($comment)) {
            throw ValidationException::withMessages(['review_comment' => 'Say what should change when returning a report.']);
        }
        $this->move($report, $accept ? ['submitted'] : ['submitted', 'accepted'], ['status' => $accept ? 'accepted' : 'returned', 'reviewed_by' => $by->id, 'reviewed_at' => now(), 'review_comment' => $comment]);
        if ($report->user) {
            $this->tell($report->user, $accept ? 'Your weekly report was accepted' : 'Your weekly report was returned for changes', "{$by->name} reviewed the report for {$report->range()}.", $report);
        }
    }

    private function move(WeeklyReport $report, array $from, array $values): void
    {
        DB::transaction(function () use ($report, $from, $values) {
            $status = WeeklyReport::whereKey($report->id)->lockForUpdate()->value('status');
            abort_unless(in_array($status, $from, true), 403, 'This report has moved on since you opened it. Open it again.');
            $report->update($values);
            $report->items()->with('staffKpi')->get()->pluck('staffKpi')->filter()->unique('id')->each(fn ($kpi) => $this->progress->recalculate($kpi));
        });
    }

    /* ------------------------------------------------------------- listing */

    /** Who has reported for the week. @return Collection<int, array> */
    public function statusList(Collection $userIds, Carbon $monday): Collection
    {
        $reports = WeeklyReport::whereIn('user_id', $userIds)->whereDate('week_start', $monday->toDateString())->get()->keyBy('user_id');
        $friday = $monday->copy()->addDays(4)->toDateString();
        $employees = Employee::with(['user:id,name,status', 'department:id,name', 'supervisor:id,name'])->whereIn('user_id', $userIds)->where('status', '!=', 'exited')->whereHas('user', fn ($q) => $q->where('status', 'active')->where('user_type', 'staff'))->get();
        $away = LeaveRequest::where('status', LeaveRequest::STATUS_HR_APPROVED)->whereIn('employee_id', $employees->modelKeys())->whereDate('start_date', '<=', $monday->toDateString())->whereDate('end_date', '>=', $friday)->pluck('employee_id');

        return $employees->sortBy('user.name')->map(function ($employee) use ($reports, $away, $monday) {
            $report = $reports->get($employee->user_id);

            return ['employee' => $employee, 'report' => $report, 'late' => (bool) $report?->isLate(), 'state' => self::state($report, $away->contains($employee->id), $monday)];
        })->values();
    }

    private static function state(?WeeklyReport $report, bool $away, Carbon $monday): string
    {
        return match (true) {
            $report && $report->status !== 'draft' => $report->status,
            $away => 'leave',
            now()->gt(WeeklyReport::friday($monday)) => 'overdue',
            default => 'draft',
        };
    }

    /**
     * The person's own weeks, newest first: from their first report (or last week, once reports are in
     * use) to next week, so a week without a report shows too.
     *
     * @return Collection<int, array{monday: Carbon, report: ?WeeklyReport, late: bool, state: string}>
     */
    public function weeksOf(User $person): Collection
    {
        $reports = WeeklyReport::where('user_id', $person->id)->withCount(['items' => fn ($q) => $q->where('left_out', false)])->get()->keyBy(fn ($r) => $r->week_start->toDateString());
        $thisWeek = self::monday(null);
        $known = $reports->map(fn ($r) => $r->week_start)->push($thisWeek);
        $lastWeek = PlanningWorkItems::lastWeek();
        if (PlanningWorkItems::inUse($lastWeek) && $this->reviewersOf($person)->isNotEmpty()) {
            $known->push($lastWeek);
        }
        $first = $known->min();
        $leave = LeaveRequest::where('status', LeaveRequest::STATUS_HR_APPROVED)->whereHas('employee', fn ($q) => $q->where('user_id', $person->id))->whereDate('end_date', '>=', $first->toDateString())->get(['start_date', 'end_date']);
        $weeks = collect();
        for ($monday = $known->push($thisWeek->copy()->addWeek())->max()->copy(); $monday->gte($first); $monday = $monday->copy()->subWeek()) {
            [$from, $to] = [$monday->toDateString(), $monday->copy()->addDays(4)->toDateString()];
            $report = $reports->get($from);
            $away = $leave->contains(fn ($l) => $l->start_date->toDateString() <= $from && $l->end_date->toDateString() >= $to);
            $weeks->push(['monday' => $monday, 'report' => $report, 'late' => (bool) $report?->isLate(), 'state' => self::state($report, $away, $monday)]);
        }

        return $weeks;
    }

    private function tell(User $person, string $title, string $message, WeeklyReport $report): void
    {
        try {
            $this->notifications->notify($person, 'performance', $title, $message, route('staff.weekly.show', $report));
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
