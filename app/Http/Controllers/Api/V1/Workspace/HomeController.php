<?php

namespace App\Http\Controllers\Api\V1\Workspace;

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Controller;
use App\Models\Employer;
use App\Models\ExitClearance;
use App\Models\JobApplication;
use App\Models\LeaveRequest;
use App\Models\MentorMatch;
use App\Models\MentorshipSession;
use App\Models\ParticipantDeviceToken;
use App\Models\StaffComplaint;
use App\Models\Task;
use App\Models\User;
use App\Services\Dashboard\StaffWorkspaceService;
use App\Services\StaffKpiService;
use App\Services\StaffTaskService;
use App\Services\WeeklyReportService;
use App\Support\AppAudience;
use App\Support\MealAccess;
use App\Support\ComplaintAccess;
use App\Support\LeaveApprovalAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * The workspace home for staff, mentors and employers: what needs their
 * attention, notifications, devices, password and a signed hand-off to the
 * website for anything the app does not do itself.
 */
class HomeController extends Controller
{
    public function home(Request $request, StaffWorkspaceService $workspace, StaffTaskService $tasks, StaffKpiService $kpis, WeeklyReportService $weekly)
    {
        $user = $request->user();
        $audiences = AppAudience::for($user);
        $staff = in_array(AppAudience::STAFF, $audiences, true);
        $mentor = in_array(AppAudience::MENTOR, $audiences, true);
        $employer = in_array(AppAudience::EMPLOYER, $audiences, true);

        $counts = [];
        if ($staff) {
            $counts['tasks_open'] = $this->safe(fn () => Task::where('assigned_to', $user->id)->open()
                ->where(fn ($q) => $q->whereNull('due_date')->orWhereDate('due_date', '<=', today()))->count());
            $counts['tasks_overdue'] = $this->safe(fn () => Task::where('assigned_to', $user->id)->overdue()->count());
            $counts['leave_to_approve'] = $this->safe(fn () => LeaveApprovalAccess::canAccess($user)
                ? LeaveApprovalAccess::scope(LeaveRequest::query(), $user)
                    ->where(fn ($q) => $q->whereIn('status', LeaveApprovalAccess::AWAITING_SUPERVISOR)
                        ->when(LeaveApprovalAccess::isHr($user), fn ($q) => $q->orWhere('status', 'supervisor_approved')))
                    ->get()->filter(fn ($l) => LeaveApprovalAccess::canSupervisorApprove($user, $l) || LeaveApprovalAccess::canHrApprove($user, $l))->count()
                : 0);
            $counts['clearances_to_sign'] = $this->safe(fn () => ExitClearance::with('staffExit.clearances')
                ->where('responsible_user_id', $user->id)->where('status', '!=', 'cleared')
                ->whereHas('staffExit', fn ($q) => $q->where('status', '!=', 'completed'))->get()
                ->filter(fn ($c) => $c->staffExit?->currentClearance()?->id === $c->id)->count());
            $counts['documents_to_sign'] = $this->safe(fn () => DB::table('signature_request_recipients')
                ->join('signature_requests', 'signature_requests.id', '=', 'signature_request_recipients.signature_request_id')
                ->where('signature_request_recipients.user_id', $user->id)
                ->where('signature_request_recipients.status', 'pending')
                ->where('signature_requests.status', 'in_progress')->count());
            $counts['complaints_to_handle'] = $this->safe(fn () => ($r = ComplaintAccess::recipientsFor($user))
                ? StaffComplaint::whereIn('recipient', $r)->where('status', 'submitted')->count() : 0);
        }
        if ($mentor) {
            $counts['mentees'] = $this->safe(fn () => MentorMatch::where('mentor_user_id', $user->id)->whereIn('status', ['active', 'pending'])->count());
            $counts['sessions_upcoming'] = $this->safe(fn () => MentorshipSession::whereHas('match', fn ($q) => $q->where('mentor_user_id', $user->id))
                ->where('scheduled_at', '>=', now())->whereNotIn('status', ['completed', 'cancelled'])->count());
        }
        if ($employer) {
            $employerId = $this->safe(fn () => Employer::where('owner_user_id', $user->id)->value('id'), null);
            $counts['jobs_open'] = $employerId ? $this->safe(fn () => DB::table('jobs')->where('employer_id', $employerId)->whereIn('status', ['published', 'open', 'approved'])->count()) : 0;
            $counts['applications_new'] = $employerId ? $this->safe(fn () => JobApplication::whereHas('job', fn ($q) => $q->where('employer_id', $employerId))
                ->whereIn('status', ['submitted', 'applied', 'pending'])->count()) : 0;
        }

        $myWork = $staff ? collect($this->safe(fn () => $workspace->myWork($user), []))
            ->map(fn ($item) => [
                'label' => $item['label'],
                'value' => $item['value'],
                'tone' => $item['tone'] ?? 'default',
                'path' => self::pathOf($item['url'] ?? null),
            ])->values()->all() : [];

        return response()->json([
            'user' => AuthController::userPayload($user),
            'counts' => $counts,
            'my_work' => $myWork,
            'today' => $staff ? $this->safe(fn () => $this->today($user, $tasks), null) : null,
            'unread_notifications' => DB::table('user_notifications')->where('user_id', $user->id)->whereNull('read_at')->count(),
            'web_home' => self::pathOf(\App\Support\RoleShell::homeUrl($user)),
            'access' => [
                'kpis' => $staff,
                'org_chart' => $staff,
                'leave_calendar' => $staff && \App\Services\LeaveCalendarService::opens($user),
                'weekly_reports' => $staff && WeeklyReportService::ready(),
                'team_weekly_reports' => $staff && WeeklyReportService::ready() && (bool) $this->safe(fn () => $weekly->reviewedUserIds($user)->isNotEmpty(), false),
                'staff_kpis' => $staff && (bool) $this->safe(fn () => $kpis->canManageStaffTargets($user), false),
                'meal' => $staff && MealAccess::canView($user),
                'meal_manage' => $staff && MealAccess::canManage($user),
                'learning' => $staff && MealAccess::canViewLearning($user),
            ],
            'employer_profile_ready' => $employer ? (bool) $this->safe(fn () => Employer::where('owner_user_id', $user->id)->exists(), false) : null,
        ]);
    }

    /** "My tasks today" as on the website dashboard: counts and the top three. */
    private function today(User $user, StaffTaskService $tasks): array
    {
        $groups = $tasks->today(collect([$user->id]));

        return [
            'overdue' => $groups['overdue']->count(),
            'due_today' => $groups['due_today']->count(),
            'to_do' => $groups->except('done_today')->flatten(1)->unique('id')->count(),
            'done' => $groups['done_today']->count(),
            'top' => $tasks->topToday($groups, 3)->map(fn (Task $task) => [
                'id' => $task->id,
                'title' => $task->title,
                'priority' => $task->priority,
                'due_date' => $task->due_date?->toDateString(),
                'overdue' => $task->isOverdue(),
            ])->values(),
        ];
    }

    public function notifications(Request $request)
    {
        $query = DB::table('user_notifications')->where('user_id', $request->user()->id);

        if ($request->boolean('unread_only')) {
            $query->whereNull('read_at');
        }

        return response()->json($query->latest('id')->paginate(30)->through(fn ($n) => [
            'id' => $n->id,
            'type' => $n->type,
            'title' => $n->title,
            'message' => $n->message,
            'path' => self::pathOf($n->action_url ?? null),
            'read_at' => $n->read_at,
            'created_at' => $n->created_at,
        ]));
    }

    public function markRead(Request $request, int $notification)
    {
        $found = DB::table('user_notifications')->where('id', $notification)->where('user_id', $request->user()->id);
        abort_unless((clone $found)->exists(), 404, 'Notification not found.');
        $found->whereNull('read_at')->update(['read_at' => now(), 'updated_at' => now()]);

        return response()->json(['message' => 'Notification marked as read.']);
    }

    public function markSelectedRead(Request $request)
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'max:200'],
            'ids.*' => ['integer'],
        ], ['ids.required' => 'Select at least one notification.']);

        $count = DB::table('user_notifications')->where('user_id', $request->user()->id)->whereIn('id', $data['ids'])
            ->whereNull('read_at')->update(['read_at' => now(), 'updated_at' => now()]);

        return response()->json(['message' => $count.' '.Str::plural('notification', $count).' marked as read.', 'updated' => $count]);
    }

    public function markAllRead(Request $request)
    {
        $count = DB::table('user_notifications')->where('user_id', $request->user()->id)->whereNull('read_at')
            ->update(['read_at' => now(), 'updated_at' => now()]);

        return response()->json(['message' => 'All notifications marked as read.', 'updated' => $count]);
    }

    public function deviceToken(Request $request)
    {
        if (! $request->filled('token') && $request->filled('fcm_token')) {
            $request->merge(['token' => $request->input('fcm_token')]);
        }

        $data = $request->validate([
            'device_id' => ['required', 'string', 'max:190'],
            'token' => ['required', 'string', 'max:4000'],
            'platform' => ['required', 'in:android,ios,web'],
            'app_version' => ['nullable', 'string', 'max:50'],
        ]);

        ParticipantDeviceToken::updateOrCreate(
            ['user_id' => $request->user()->id, 'device_id' => $data['device_id']],
            ['token' => $data['token'], 'platform' => $data['platform'], 'app_version' => $data['app_version'] ?? null, 'last_seen_at' => now()],
        );

        return response()->json(['message' => 'Device registered.']);
    }

    public function removeDeviceToken(Request $request)
    {
        $data = $request->validate(['device_id' => ['required', 'string', 'max:190']]);
        $deleted = ParticipantDeviceToken::where('user_id', $request->user()->id)->where('device_id', $data['device_id'])->delete();

        return response()->json(['message' => $deleted ? 'Device unregistered.' : 'Device was not registered.', 'removed' => (bool) $deleted]);
    }

    public function changePassword(Request $request)
    {
        $data = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'confirmed', Password::defaults()],
        ]);

        $user = $request->user();
        if (! Hash::check($data['current_password'], $user->password)) {
            throw ValidationException::withMessages(['current_password' => 'Your current password is not correct.']);
        }

        $user->forceFill(['password' => Hash::make($data['password']), 'must_change_password' => false])->save();

        // Sign out other devices; keep this one.
        app(\App\Services\AccountSessions::class)->forgetPasskeys($user);
        $user->tokens()->where('id', '!=', $user->currentAccessToken()?->id)->delete();

        return response()->json(['message' => 'Password changed.']);
    }

    /**
     * A one-time link (two minutes) that signs this user in on the website
     * and opens `path` there, for pages the app does not show itself.
     */
    public function webLink(Request $request)
    {
        $data = $request->validate(['path' => ['nullable', 'string', 'max:500']]);
        $path = self::safePath($data['path'] ?? null) ?? (self::pathOf(\App\Support\RoleShell::homeUrl($request->user())) ?? '/');

        $nonce = Str::random(40);
        Cache::put('mobile-handoff:'.$nonce, $request->user()->id, now()->addMinutes(2));

        return response()->json([
            'url' => URL::temporarySignedRoute('mobile.handoff', now()->addMinutes(2), [
                'user' => $request->user()->id,
                'nonce' => $nonce,
                'to' => $path,
            ]),
            'expires_in' => 120,
        ]);
    }

    /** Path (with query) of a URL on this site, or null for other sites. */
    public static function pathOf(?string $url): ?string
    {
        if (! $url) {
            return null;
        }

        $parts = parse_url($url);
        if (! $parts) {
            return null;
        }
        $host = $parts['host'] ?? null;
        if ($host && $host !== parse_url(config('app.url'), PHP_URL_HOST) && $host !== request()->getHost()) {
            return null;
        }

        return self::safePath(($parts['path'] ?? '/').(isset($parts['query']) ? '?'.$parts['query'] : '').(isset($parts['fragment']) ? '#'.$parts['fragment'] : ''));
    }

    /** Only same-site relative paths: "/x", never "//host" or "https://...". */
    public static function safePath(?string $path): ?string
    {
        $path = trim((string) $path);
        if ($path === '' || $path[0] !== '/' || str_starts_with($path, '//') || str_contains($path, '\\') || preg_match('/[\x00-\x1f]/', $path)) {
            return null;
        }

        return $path;
    }

    private function safe(callable $callback, mixed $fallback = 0): mixed
    {
        try {
            return $callback();
        } catch (Throwable $e) {
            report($e);

            return $fallback;
        }
    }
}
