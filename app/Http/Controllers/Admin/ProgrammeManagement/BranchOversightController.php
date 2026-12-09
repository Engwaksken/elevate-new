<?php

namespace App\Http\Controllers\Admin\ProgrammeManagement;

use App\Http\Controllers\Controller;
use App\Models\AssessmentAttempt;
use App\Models\AttendanceSession;
use App\Models\Branch;
use App\Models\Cohort;
use App\Models\CourseAnnouncement;
use App\Models\Enrolment;
use App\Models\User;
use App\Support\BranchScope;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Branch oversight for programme staff: per branch, its participants, running
 * cohorts, enrolments, attendance and what each instructor working there has
 * done recently. Programs Leads and Program Managers see every branch; a
 * Program Officer sees only the branches assigned to them.
 */
class BranchOversightController extends Controller
{
    public const ROLES = [...BranchScope::PROGRAMME_ROLES, 'administrator', 'super-administrator', 'super-admin'];

    public const RANGES = [7, 30, 90];

    public function index(Request $request)
    {
        $viewer = $request->user();
        $limitedTo = BranchScope::branchIds($viewer);
        $days = in_array($request->integer('days'), self::RANGES, true) ? $request->integer('days') : 30;
        $since = now()->subDays($days)->startOfDay();

        $branches = Branch::query()->orderBy('name')
            ->when($limitedTo !== null, fn ($q) => $q->whereIn('id', $limitedTo ?: [0]))
            ->get(['id', 'name', 'code', 'district', 'is_active']);

        $selected = null;
        if ($branchId = $request->integer('branch_id')) {
            abort_unless(BranchScope::coversBranch($viewer, $branchId), 403, 'That branch is not assigned to you.');
            $selected = $branches->firstWhere('id', $branchId);
        }

        $summaries = $branches->map(fn (Branch $branch) => $this->summary($branch, $since));

        return view('admin.branch-oversight.index', [
            'branches' => $branches,
            'summaries' => $summaries,
            'selected' => $selected,
            'detail' => $selected ? $this->detail($selected, $since) : null,
            'days' => $days,
            'limited' => $limitedTo !== null,
            'search' => trim((string) $request->get('search')),
        ]);
    }

    private function participants(int $branchId)
    {
        return BranchScope::whereUserAtBranches(User::query()->where('user_type', 'participant'), [$branchId]);
    }

    private function cohorts(int $branchId)
    {
        return Cohort::query()->where(fn ($c) => $c->where('cohorts.branch_id', $branchId)
            ->orWhereHas('branches', fn ($b) => $b->where('branches.id', $branchId)));
    }

    private function instructors(int $branchId)
    {
        return User::query()->where('user_type', 'staff')
            ->whereHas('branches', fn ($b) => $b->where('branches.id', $branchId))
            ->whereHas('roles', fn ($r) => $r->whereIn('slug', ['instructor', 'trainer']));
    }

    private function summary(Branch $branch, $since): array
    {
        $participants = $this->participants($branch->id);
        $cohortIds = $this->cohorts($branch->id)->pluck('cohorts.id');

        return [
            'branch' => $branch,
            'participants' => (clone $participants)->count(),
            'active_participants' => (clone $participants)->where('last_login_at', '>=', $since)->count(),
            'cohorts' => $this->cohorts($branch->id)->where('status', Cohort::STATUS_ACTIVE)->count(),
            'instructors' => $this->instructors($branch->id)->count(),
            'sessions' => AttendanceSession::whereIn('cohort_id', $cohortIds)->where('session_date', '>=', $since->toDateString())->count(),
        ];
    }

    private function detail(Branch $branch, $since): array
    {
        $participantIds = $this->participants($branch->id)->select('users.id');
        $cohorts = $this->cohorts($branch->id)->orderByRaw("case when status = 'active' then 0 else 1 end")->orderBy('name')->get();
        $cohortIds = $cohorts->pluck('id');

        $enrolments = Enrolment::query()->whereIn('user_id', $participantIds);

        $instructors = $this->instructors($branch->id)
            ->with(['instructedCourses:id,title'])
            ->orderBy('name')->get()
            ->map(function (User $instructor) use ($since, $participantIds) {
                $courseIds = $instructor->instructedCourses->pluck('id');

                return [
                    'user' => $instructor,
                    'courses' => $instructor->instructedCourses,
                    'graded' => AssessmentAttempt::where('graded_by', $instructor->id)->where('graded_at', '>=', $since)->count(),
                    'awaiting' => AssessmentAttempt::whereNotNull('submitted_at')->whereNull('graded_at')
                        ->whereIn('user_id', (clone $participantIds))
                        ->whereHas('assessment', fn ($a) => $a->whereIn('course_id', $courseIds->all() ?: [0]))
                        ->count(),
                    'announcements' => CourseAnnouncement::where('created_by', $instructor->id)->where('created_at', '>=', $since)->count(),
                    'last_login' => $instructor->last_login_at,
                ];
            });

        $sessions = AttendanceSession::with(['course:id,title', 'cohort:id,name'])->withCount([
            'records',
            'records as present_count' => fn ($r) => $r->whereIn('status', ['present', 'late']),
        ])->whereIn('cohort_id', $cohortIds)->orderByDesc('session_date')->take(10)->get();

        return [
            'cohorts' => $cohorts,
            'instructors' => $instructors,
            'sessions' => $sessions,
            'enrolment_counts' => [
                'active' => (clone $enrolments)->whereIn('status', ['enrolled', 'active', 'in_progress'])->count(),
                'completed' => (clone $enrolments)->where('status', 'completed')->count(),
                'withdrawn' => (clone $enrolments)->whereIn('status', ['withdrawn', 'cancelled', 'failed'])->count(),
            ],
            'inactive_participants' => $this->participants($branch->id)
                ->where('status', 'active')
                ->where(fn ($q) => $q->whereNull('last_login_at')->orWhere('last_login_at', '<', $since))
                ->orderByRaw('last_login_at is null desc')->orderBy('last_login_at')
                ->take(10)->get(['id', 'name', 'email', 'participant_code', 'last_login_at']),
        ];
    }
}
