<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Models\UserNotification;
use App\Services\Dashboard\StaffWorkspaceService;
use App\Services\NotificationDispatcher;
use App\Services\StaffTaskService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

/**
 * Every working morning: remind each active staff member what is waiting on them —
 * their top 3 tasks for the day, requests they need to act on (leave to approve,
 * documents to sign, complaints, appraisals...) and their role's urgent priorities.
 *
 * One reminder per person per day; people with nothing pending get nothing.
 */
class SendDailyStaffReminders extends Command
{
    public const TYPE = 'daily_reminder';

    protected $signature = 'staff:daily-reminders
        {--user= : Only this staff member (user id)}
        {--no-email : In-app and push only}
        {--force : Send again even if today\'s reminder was already sent}';

    protected $description = 'Remind staff about their pending tasks and requests';

    public function handle(StaffTaskService $tasks, StaffWorkspaceService $workspaces, NotificationDispatcher $notifications): int
    {
        $sent = $skipped = 0;

        $staff = User::query()
            ->where('user_type', 'staff')->where('status', 'active')
            ->when($this->option('user'), fn ($q, $id) => $q->whereKey($id))
            ->orderBy('id')->get();

        foreach ($staff as $person) {
            $already = UserNotification::where('user_id', $person->id)->where('type', self::TYPE)
                ->whereDate('created_at', today())->exists();
            if ($already && ! $this->option('force')) {
                $skipped++;
                continue;
            }

            $reminder = rescue(fn () => $this->reminderFor($person, $tasks, $workspaces), null, report: true);
            if (! $reminder) {
                $skipped++;
                continue;
            }

            $notifications->notify(
                $person,
                self::TYPE,
                $reminder['title'],
                $reminder['message'],
                Route::has('admin.dashboard') ? route('admin.dashboard', [], false) : null,
                ['date' => today()->toDateString(), 'tasks' => $reminder['task_count'], 'requests' => $reminder['request_count']],
                email: ! $this->option('no-email'),
            );
            $sent++;
        }

        $this->info("Sent {$sent} reminder(s); skipped {$skipped}.");

        return self::SUCCESS;
    }

    /** Lower case inside a sentence, but KPI, IT and HR stay as they are. */
    private function label(string $label): string
    {
        return preg_replace_callback('/\b[A-Z][a-z]\w*/', fn ($m) => Str::lower($m[0]), $label);
    }

    /**
     * @return array{title: string, message: string, task_count: int, request_count: int}|null
     */
    public function reminderFor(User $person, StaffTaskService $tasks, StaffWorkspaceService $workspaces): ?array
    {
        $today = $tasks->today(collect([$person->id]));
        $openCount = collect(['overdue', 'due_today', 'assigned_today', 'undated'])->sum(fn ($k) => $today->get($k, collect())->count());
        $overdue = $today->get('overdue', collect())->count();
        $top = $tasks->topToday($today, 3);

        // Requests waiting on this person (leave to approve, documents to sign, ...).
        $requests = collect($workspaces->myWork($person))
            ->reject(fn ($item) => str_starts_with($item['label'], 'My leave'));

        // The role's own urgent priorities (warning or danger, with something waiting).
        $priorities = collect($workspaces->for($person))
            ->flatMap(fn ($workspace) => $workspace['priorities'] ?? [])
            ->filter(fn ($item) => $item['value'] > 0 && in_array($item['tone'], ['danger', 'warning'], true))
            ->unique('label')
            ->take(3);

        if ($openCount === 0 && $requests->isEmpty() && $priorities->isEmpty()) {
            return null;
        }

        $lines = [];
        if ($top->isNotEmpty()) {
            $lines[] = 'Top tasks today: '.$top->values()->map(fn ($task, $i) => ($i + 1).'. '.Str::limit($task->title, 60)
                .($task->isOverdue() ? ' (overdue)' : ($task->due_date?->isToday() ? ' (due today)' : '')))->join('; ').'.';
        }
        if ($openCount > $top->count()) {
            $lines[] = ($openCount - $top->count()).' more '.Str::plural('task', $openCount - $top->count()).' on your list.';
        }
        if ($requests->isNotEmpty()) {
            $lines[] = 'Waiting on you: '.$requests->map(fn ($item) => $item['value'].' × '.$this->label($item['label']))->join(', ').'.';
        }
        if ($priorities->isNotEmpty()) {
            $lines[] = 'Priorities: '.$priorities->map(fn ($item) => $item['value'].' × '.$this->label($item['label']))->join(', ').'.';
        }

        $requestCount = (int) $requests->sum('value');
        $parts = array_filter([
            $openCount ? $openCount.' '.Str::plural('task', $openCount).($overdue ? " ({$overdue} overdue)" : '') : null,
            $requestCount ? $requestCount.' '.Str::plural('request', $requestCount) : null,
        ]);

        return [
            'title' => $parts ? 'Today: '.implode(' and ', $parts).' waiting' : 'Today\'s priorities',
            'message' => implode(' ', $lines),
            'task_count' => $openCount,
            'request_count' => $requestCount,
        ];
    }
}
