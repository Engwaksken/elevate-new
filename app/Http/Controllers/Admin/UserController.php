<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\ExportsTables;
use App\Http\Controllers\Controller;
use App\Mail\SystemMail;
use App\Models\Branch;
use App\Models\Cohort;
use App\Models\Course;
use App\Models\Department;
use App\Models\Role;
use App\Models\User;
use App\Services\AuditService;
use App\Services\EnrolmentService;
use App\Services\HR\EmployeeProvisioner;
use App\Support\BranchScope;
use App\Support\PersonalDetails;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class UserController extends Controller
{
    use ExportsTables;
    public const PARTICIPANT_ROLE_SLUGS = [
        'student',
        'alumni',
        'job-seeker',
        'mentor',
        'employer',
    ];

    public function index(Request $request)
    {
        $query = User::with([
            'roles', 'branches', 'instructedCourses:id,title', 'employee:id,user_id,department_id,employee_number',
            // Participants: branch lives on the profile, cohorts/courses on enrolments.
            'profile.branch:id,name', 'enrolments.course:id,title',
            'enrolments.course.compulsoryFor:id,title', 'enrolments.course.compulsoryCourses:id,title',
            'enrolments.cohort:id,name',
        ])->orderBy('name')->orderBy('id');

        // Program Officers only see people at the branches assigned to them.
        BranchScope::scopeUsers($query, $request->user());

        if ($search = trim((string) $request->get('search'))) {
            $query->where(function ($q) use ($search) {
                $q->where('name','like',"%{$search}%")
                    ->orWhere('email','like',"%{$search}%")
                    ->orWhere('phone','like',"%{$search}%")
                    ->orWhere('participant_code','like',"%{$search}%");
            });
        }

        // The dedicated Participants page always filters to participant accounts.
        $forcedType = $request->routeIs('admin.participants.index') ? 'participant' : null;

        if ($type = ($forcedType ?? $request->get('user_type'))) {
            $query->where('user_type', $type);
        }

        if ($status = $request->get('status')) {
            $query->where('status', $status);
        }

        if ($branchId = $request->integer('branch_id')) {
            abort_unless(BranchScope::coversBranch($request->user(), $branchId), 403, 'That branch is not assigned to you.');
            $this->scopeToBranch($query, $branchId);
        }

        // Staff by department ("none" = staff not placed in one).
        if ($department = $request->get('department_id')) {
            $department === 'none'
                ? $query->where('user_type', 'staff')->whereDoesntHave('employee', fn ($q) => $q->whereNotNull('department_id'))
                : $query->whereHas('employee', fn ($q) => $q->where('department_id', (int) $department));
        }

        // Disability details are for people who manage accounts.
        $canSeeDisability = $request->user()->hasPermission('users.edit');
        PersonalDetails::filterUsers($query, $request, $canSeeDisability);

        if ($courseId = $request->integer('course_id')) {
            $query->whereHas('enrolments', fn ($q) => $q->where('course_id', $courseId));
        }

        if ($cohortId = $request->integer('cohort_id')) {
            $query->whereHas('enrolments', fn ($q) => $q->where('cohort_id', $cohortId));
        }

        if ($format = $this->exportFormat($request)) {
            $no = 0;

            return $this->exportTable($format, $forcedType ? 'Participants' : 'Users', $query, [
                'No.' => function () use (&$no) { return ++$no; },
                'Name' => 'name',
                'Email' => 'email',
                'Phone' => 'phone',
                'Participant code' => 'participant_code',
                'Gender' => fn ($u) => PersonalDetails::genderLabel($u->profile, ''),
                ...($canSeeDisability ? [
                    'PWD' => fn ($u) => $u->profile?->is_pwd ? 'Yes' : 'No',
                    'Type of impairment' => fn ($u) => PersonalDetails::impairmentsLabel($u->profile),
                ] : []),
                'Type' => fn ($u) => ucfirst((string) $u->user_type),
                'Joined Date' => 'created_at',
                'Status' => fn ($u) => ucfirst((string) $u->status),
                'Roles' => fn ($u) => $u->roles->pluck('name')->implode(', '),
                'Branches' => fn ($u) => $u->user_type === 'participant'
                    ? (string) $u->profile?->branch?->name
                    : $u->branches->pluck('name')->implode(', '),
                'Cohorts' => fn ($u) => $u->enrolments->pluck('cohort.name')->filter()->unique()->implode(', '),
                'Courses enrolled' => fn ($u) => $u->enrolments->pluck('course.title')->filter()->implode(', '),
                'Courses taught' => fn ($u) => $u->instructedCourses->pluck('title')->implode(', '),
                'Last login' => 'last_login_at',
                'Registered' => 'created_at',
            ]);
        }

        $perPage = in_array((int) $request->get('per_page'), [10,20,25,50,100], true)
            ? (int) $request->get('per_page')
            : 20;

        $limitedTo = BranchScope::branchIds($request->user());
        $branches = Branch::orderBy('name')
            ->when($limitedTo !== null, fn ($q) => $q->whereIn('id', $limitedTo ?: [0]))
            ->get(['id','name','code','is_active']);

        if ($forcedType === 'participant') {
            [$stats, $branchStats] = $this->participantStats($branches, $branchId ?: null);
            $participantTab = in_array($request->get('tab'), self::PARTICIPANT_TABS, true)
                ? $request->get('tab')
                : self::PARTICIPANT_TABS[0];
            $activity = $participantTab === 'activity'
                ? $this->participantActivity($branchId ?: null, $request->integer('activity_days'))
                : null;
            $signIns = $participantTab === 'signins'
                ? $this->participantSignIns($request, $branchId ?: null)
                : null;
        } else {
            $participantTab = null;
            $activity = null;
            $signIns = null;
            $branchStats = null;
            $users = fn () => BranchScope::scopeUsers(User::query(), $request->user());
            $stats = [
                'total' => $users()->count(),
                'participants' => $users()->where('user_type','participant')->count(),
                'staff' => $users()->where('user_type','staff')->count(),
                'mentors' => $users()->where('user_type','mentor')->count(),
                'employers' => $users()->where('user_type','employer')->count(),
                'inactive' => $users()->whereIn('status',['inactive','suspended','pending'])->count(),
            ];
        }

        return view('admin.users.index', [
            'forcedType' => $forcedType,
            'users' => $query->paginate($perPage)->withQueryString(),
            'roles' => Role::orderBy('name')->get(),
            // Staff are placed in a department here; a department's roles come with it.
            'departments' => Department::where('is_active', true)->with('roles:id,name')->orderBy('name')->get(['id', 'name']),
            'branches' => $branches,
            'courses' => Course::orderBy('title')->get(['id','title','code']),
            'cohorts' => BranchScope::scopeCohorts(Cohort::query(), $request->user())->orderBy('name')->get(['id','name']),
            'stats' => $stats,
            'branchStats' => $branchStats,
            'activity' => $activity,
            'participantTab' => $participantTab,
            'signIns' => $signIns,
        ]);
    }

    /**
     * A participant belongs to a branch through their profile, or (for older
     * accounts) through the branch pivot. Keep this in one place so the list
     * filter and the statistics cards always agree.
     */
    private function scopeToBranch($query, int $branchId)
    {
        return $query->where(fn ($q) => $q
            ->whereHas('branches', fn ($b) => $b->whereKey($branchId))
            ->orWhereHas('profile', fn ($p) => $p->where('branch_id', $branchId)));
    }

    public const ACTIVITY_RANGES = [7, 30, 90];

    /** Tabs on the Participants page; the first is the default. */
    public const PARTICIPANT_TABS = ['participants', 'activity', 'signins'];

    /** Participant accounts, optionally limited to one branch. */
    private function participantQuery(?int $branchId)
    {
        $query = BranchScope::scopeUsers(User::query()->where('user_type', 'participant'), auth()->user());

        return $branchId ? $this->scopeToBranch($query, $branchId) : $query;
    }

    /**
     * Every recorded participant sign-in, newest first, for the Sign-ins tab.
     */
    private function participantSignIns(Request $request, ?int $branchId): array
    {
        $participantIds = $this->participantQuery($branchId)->select('users.id');

        $base = fn () => \App\Models\LoginAudit::query()
            ->where('successful', true)
            ->whereIn('user_id', $participantIds);

        $query = $base()->with('user:id,name,email,participant_code')->latest('attempted_at')->latest('id');

        if ($search = trim((string) $request->get('signin_search'))) {
            $query->whereHas('user', fn ($q) => $q->where(fn ($q) => $q
                ->where('name', 'like', "%{$search}%")
                ->orWhere('email', 'like', "%{$search}%")
                ->orWhere('participant_code', 'like', "%{$search}%")));
        }

        if (in_array($request->get('channel'), ['web', 'app'], true)) {
            $query->where('channel', $request->get('channel'));
        }

        if ($from = $this->validDate($request->get('from'))) {
            $query->where('attempted_at', '>=', $from->startOfDay());
        }

        if ($to = $this->validDate($request->get('to'))) {
            $query->where('attempted_at', '<=', $to->endOfDay());
        }

        $perPage = in_array((int) $request->get('per_page'), [10,20,25,50,100], true)
            ? (int) $request->get('per_page')
            : 25;

        return [
            'items' => $query->paginate($perPage, ['*'], 'signins_page')->withQueryString(),
            'today' => $base()->where('attempted_at', '>=', now()->startOfDay())->count(),
            'week' => $base()->where('attempted_at', '>=', now()->subDays(6)->startOfDay())->count(),
            'people_30' => $base()->where('attempted_at', '>=', now()->subDays(29)->startOfDay())->distinct()->count('user_id'),
        ];
    }

    private function validDate(mixed $value): ?\Illuminate\Support\Carbon
    {
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }

        try {
            $date = \Illuminate\Support\Carbon::createFromFormat('!Y-m-d', $value);

            return $date->format('Y-m-d') === $value ? $date : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Daily participant activity for the Participants page charts. A participant
     * counts as active on a day when they signed in, started or completed a
     * lesson, submitted an assessment, or were marked present/late at a session.
     * Sign-ins are recorded from 24 Nov 2026; earlier days count learning only.
     */
    private function participantActivity(?int $branchId, int $days): array
    {
        $days = in_array($days, self::ACTIVITY_RANGES, true) ? $days : 30;
        $end = now()->endOfDay();
        $start = now()->subDays($days - 1)->startOfDay();

        $participants = $this->participantQuery($branchId);
        $participantIds = (clone $participants)->select('users.id');

        $dates = collect(range(0, $days - 1))->map(fn ($i) => $start->copy()->addDays($i)->toDateString());

        // [table, timestamp column, extra constraint]
        $sources = [
            'lessons_started' => ['lesson_progress', 'first_opened_at', null],
            'lessons_completed' => ['lesson_progress', 'completed_at', null],
            'assessments_submitted' => ['assessment_attempts', 'submitted_at', null],
            'attendance' => ['attendance_records', 'created_at', fn ($q) => $q->whereIn('status', ['present', 'late'])],
            'sign_ins' => ['login_audits', 'attempted_at', fn ($q) => $q->where('successful', true)],
        ];

        $totals = [];
        $activeByDay = [];

        foreach ($sources as $key => [$table, $column, $constraint]) {
            if (! \Illuminate\Support\Facades\Schema::hasTable($table)) {
                $totals[$key] = 0;
                continue;
            }

            $rows = \Illuminate\Support\Facades\DB::table($table)
                ->whereIn('user_id', $participantIds)
                ->whereBetween($column, [$start, $end])
                ->when($constraint, $constraint)
                ->selectRaw("user_id, DATE({$column}) as day")
                ->get();

            $totals[$key] = $rows->count();

            foreach ($rows as $row) {
                $activeByDay[$row->day][$row->user_id] = true;
            }
        }

        $registrations = (clone $participants)
            ->whereBetween('created_at', [$start, $end])
            ->selectRaw('DATE(created_at) as day, COUNT(*) as total')
            ->groupBy('day')
            ->pluck('total', 'day');

        $activeInRange = collect($activeByDay)->flatMap(fn ($users) => array_keys($users))->unique()->count();

        $now = now();
        $recency = [
            ['label' => 'Last 7 days', 'count' => (clone $participants)->where('last_login_at', '>=', $now->copy()->subDays(7))->count()],
            ['label' => '8–30 days ago', 'count' => (clone $participants)->whereBetween('last_login_at', [$now->copy()->subDays(30), $now->copy()->subDays(7)])->count()],
            ['label' => '31–90 days ago', 'count' => (clone $participants)->whereBetween('last_login_at', [$now->copy()->subDays(90), $now->copy()->subDays(30)])->count()],
            ['label' => 'Over 90 days ago', 'count' => (clone $participants)->where('last_login_at', '<', $now->copy()->subDays(90))->count()],
            ['label' => 'Never signed in', 'count' => (clone $participants)->whereNull('last_login_at')->count()],
        ];

        return [
            'days' => $days,
            'ranges' => self::ACTIVITY_RANGES,
            'from' => $start,
            'to' => $end,
            'series' => $dates->map(fn ($day) => [
                'date' => $day,
                'active' => count($activeByDay[$day] ?? []),
                'registrations' => (int) ($registrations[$day] ?? 0),
            ])->values()->all(),
            'totals' => $totals + ['active_participants' => $activeInRange],
            'recency' => $recency,
        ];
    }

    /**
     * Statistics for the Participants page. The headline cards follow the
     * branch filter; the branch cards always show every branch's total.
     */
    private function participantStats($branches, ?int $branchId): array
    {
        $base = fn () => $this->participantQuery($branchId);

        $now = now();

        $stats = [
            'total' => $base()->count(),
            'today' => $base()->whereDate('created_at', $now->toDateString())->count(),
            'month' => $base()->whereBetween('created_at', [$now->copy()->startOfMonth(), $now->copy()->endOfMonth()])->count(),
            'year' => $base()->whereBetween('created_at', [$now->copy()->startOfYear(), $now->copy()->endOfYear()])->count(),
            'active' => $base()->where('status', 'active')->count(),
            'inactive' => $base()->whereIn('status', ['inactive','suspended','pending'])->count(),
        ];

        $branchStats = [
            'all' => $this->participantQuery(null)->count(),
            'items' => $branches->map(fn ($branch) => [
                'branch' => $branch,
                'count' => $this->participantQuery($branch->id)->count(),
            ]),
        ];

        return [$stats, $branchStats];
    }

    public function bulkDestroy(Request $request, AuditService $audit)
    {
        $data = $request->validate([
            'ids' => ['required','array','min:1'],
            'ids.*' => ['integer','exists:users,id'],
        ]);

        $users = $this->manageable(User::query()->whereKey($data['ids']))
            ->where('id', '!=', auth()->id())
            ->get()
            // Super administrator accounts can never be removed in bulk.
            ->reject(fn (User $user) => $user->isSuperAdmin());

        foreach ($users as $user) {
            $old = $user->load('roles')->toArray();
            $user->delete();
            $audit->log('users', 'deleted', null, $old, []);
        }

        $count = $users->count();

        return back()->with(
            $count > 0 ? 'success' : 'error',
            $count > 0
                ? $count.' user(s) deleted.'
                : 'No users were deleted.'
        );
    }

    /**
     * Put the selected users in a branch. A participant has one branch, so they
     * are moved; staff, mentors and employers can have several, so the branch
     * is added to the ones they already have. Enrolments are left unchanged.
     */
    public function bulkBranch(Request $request, AuditService $audit)
    {
        $data = $request->validate([
            'ids' => ['required','array','min:1'],
            'ids.*' => ['integer','exists:users,id'],
            'branch_id' => ['required','integer','exists:branches,id'],
        ]);

        abort_unless(BranchScope::coversBranch($request->user(), (int) $data['branch_id']), 403, 'You can only move people to a branch assigned to you.');
        $branch = Branch::findOrFail($data['branch_id']);
        $users = $this->manageable(User::query()->whereKey($data['ids']))->with(['profile', 'branches:id'])->get();
        $changed = 0;

        \Illuminate\Support\Facades\DB::transaction(function () use ($users, $branch, $audit, &$changed) {
            foreach ($users as $user) {
                $oldBranchIds = $user->branches->pluck('id')->map(fn ($id) => (int) $id)->sort()->values()->all();
                $oldProfileBranch = $user->profile?->branch_id ? (int) $user->profile->branch_id : null;

                if ($user->isParticipant()) {
                    if ($oldProfileBranch === (int) $branch->id && $oldBranchIds === [(int) $branch->id]) {
                        continue;
                    }
                    $user->profile()->updateOrCreate(['user_id' => $user->id], ['branch_id' => $branch->id]);
                    $user->branches()->sync([$branch->id]);
                } else {
                    if (in_array((int) $branch->id, $oldBranchIds, true)) {
                        continue;
                    }
                    $user->branches()->syncWithoutDetaching([$branch->id]);
                }

                $changed++;
                $audit->log('users', 'branch_updated', $user,
                    ['branches' => $oldBranchIds, 'profile_branch_id' => $oldProfileBranch],
                    ['branches' => $user->branches()->pluck('branches.id')->all(), 'profile_branch_id' => $user->profile()->value('branch_id')]
                );
            }
        });

        if ($changed === 0) {
            return back()->with('error', 'No users were changed. They are already in '.$branch->name.'.');
        }

        $skipped = $users->count() - $changed;

        return back()->with('success', $changed.' user(s) assigned to '.$branch->name.'.'
            .($skipped > 0 ? ' '.$skipped.' already there.' : ''));
    }

    /**
     * Place the selected staff in a department (or take them out of theirs).
     * They get that department's roles; other account types are skipped.
     */
    public function bulkDepartment(Request $request, AuditService $audit, EmployeeProvisioner $provisioner)
    {
        $data = $request->validate([
            'ids' => ['required','array','min:1'],
            'ids.*' => ['integer','exists:users,id'],
            'department_id' => ['required', function ($attribute, $value, $fail) {
                if ($value !== 'none' && ! Department::whereKey((int) $value)->where('is_active', true)->exists()) {
                    $fail('Choose an active department.');
                }
            }],
        ]);

        $departmentId = $data['department_id'] === 'none' ? null : (int) $data['department_id'];
        $candidates = $this->manageable(User::query()->whereKey($data['ids']))->with('employee')->get();
        $staff = $candidates->filter(fn (User $user) => $user->isStaff());
        $changed = 0;

        foreach ($staff as $user) {
            $old = $user->employee?->department_id;
            if ($user->employee && (int) $old === (int) $departmentId) {
                continue;
            }
            $provisioner->ensureFor($user, $departmentId, true);
            $audit->log('users', 'department_updated', $user, ['department_id' => $old], ['department_id' => $departmentId]);
            $changed++;
        }

        $name = $departmentId ? Department::find($departmentId)->name : null;
        $skipped = $candidates->count() - $staff->count();
        $note = $skipped > 0 ? ' '.$skipped.' non-staff account(s) skipped.' : '';

        if ($changed === 0) {
            return back()->with('error', 'No users were changed. They are already '.($name ? 'in '.$name : 'without a department').' or are not staff.'.$note);
        }

        return back()->with('success', $changed.' staff member(s) '.($name ? 'placed in '.$name.' and given its roles.' : 'removed from their department.').$note);
    }

    public function bulkStatus(Request $request, AuditService $audit)
    {
        $data = $request->validate([
            'ids' => ['required','array','min:1'],
            'ids.*' => ['integer','exists:users,id'],
            'status' => ['required','in:active,inactive,suspended,pending'],
        ]);

        $candidates = $this->manageable(User::query()->whereKey($data['ids']))->get();

        // An administrator cannot lock themselves out, and super administrator
        // accounts can only be deactivated one at a time from the edit form.
        $users = $data['status'] === 'active'
            ? $candidates
            : $candidates->reject(fn (User $user) =>
                (int) $user->id === (int) auth()->id() || $user->isSuperAdmin());

        $users = $users->reject(fn (User $user) => $user->status === $data['status']);

        foreach ($users as $user) {
            $old = $user->only(['id','status']);
            $user->update(['status' => $data['status']]);
            $audit->log('users', 'status_updated', $user, $old, $user->only(['id','status']));
        }

        $count = $users->count();
        $skipped = $candidates->count() - $count;
        $label = ucfirst($data['status']);

        if ($count === 0) {
            return back()->with('error', 'No users were changed. They are already '.$label.' or cannot be changed in bulk.');
        }

        return back()->with('success', $count.' user(s) set to '.$label.'.'
            .($skipped > 0 ? ' '.$skipped.' skipped (already '.$label.', your own account or a super administrator).' : ''));
    }

    public function create()
    {
        return redirect()
            ->route('admin.users.index')
            ->with('open_user_modal','create');
    }

    public function store(Request $request, AuditService $audit, EnrolmentService $enrolments)
    {
        $data = $this->validated($request);
        $data = $this->limitToOwnBranches($data);
        $details = PersonalDetails::validated($request);
        $roleIds = $this->validatedRoleIds($data['user_type'], $data['roles'] ?? []);

        // A blank password means "generate one": the user receives it by email as a
        // temporary password and is told to change it after signing in.
        $generated = blank($data['password'] ?? null);
        $password = $generated ? $this->temporaryPassword() : (string) $data['password'];

        $user = User::create([
            'name' => $data['name'],
            'email' => strtolower($data['email']),
            'phone' => $data['phone'] ?? null,
            'user_type' => $data['user_type'],
            'status' => $data['status'],
            'password' => Hash::make($password),
            'email_verified_at' => $data['user_type'] === 'staff' ? null : now(),
            'must_change_password' => true,
        ]);

        $user->roles()->sync($roleIds);
        $this->syncAssignments($user, $data, $request->boolean('sync_assignments'), $enrolments);
        $this->syncEmployee($user, $request, $data);
        PersonalDetails::save($user, $details);

        $emailed = $this->sendLoginDetails($user, $password);

        $audit->log(
            'users',
            'created',
            $user,
            [],
            $user->load('roles')->toArray()
        );

        $redirect = redirect()->route('admin.users.index');

        if ($emailed) {
            return $redirect->with('success', "User created. Login details with a temporary password were emailed to {$user->email}.");
        }

        // Email failed: show the password once so the administrator can pass it on.
        return $redirect
            ->with('success', 'User created.')
            ->with('error', "The login email to {$user->email} could not be sent (check Platform Configuration → Email). "
                .($generated ? "Give the user this temporary password: {$password}" : 'Give the user the password you entered.'));
    }

    public function importTemplate()
    {
        return \App\Services\Users\UserImporter::templateDownload('user_upload_template.csv');
    }

    /**
     * Add many users from a spreadsheet. Every row is checked first; nothing is created
     * if a row has a problem. Each account is set up like one added through the form:
     * temporary password emailed, roles, branches and (for staff) an employee record.
     */
    public function import(Request $request, \App\Services\Users\UserImporter $importer, AuditService $audit, EnrolmentService $enrolments)
    {
        $request->validate(['file' => ['required', 'file', 'mimes:csv,txt,xls,xlsx', 'max:10240']]);

        $rows = \Maatwebsite\Excel\Facades\Excel::toArray([], $request->file('file'))[0] ?? [];
        $result = $importer->check($rows, BranchScope::branchIds(auth()->user()));

        if ($result['errors']) {
            return back()->with('error', 'Nothing was imported. Fix these rows and upload the file again.')
                ->with('import_errors', $result['errors']);
        }

        $created = \Illuminate\Support\Facades\DB::transaction(function () use ($result, $audit, $enrolments) {
            $created = [];
            foreach ($result['records'] as $row) {
                $password = $this->temporaryPassword();
                $user = User::create([
                    'name' => $row['name'],
                    'email' => $row['email'],
                    'phone' => $row['phone'],
                    'user_type' => $row['user_type'],
                    'status' => $row['status'],
                    'password' => Hash::make($password),
                    'email_verified_at' => $row['user_type'] === 'staff' ? null : now(),
                    'must_change_password' => true,
                ]);
                $user->roles()->sync($row['roles']);
                if ($row['branches']) {
                    $this->syncAssignments($user, ['branches' => $row['branches'], 'courses' => []], true, $enrolments);
                }
                if ($user->isStaff() && ! BranchScope::isLimited(auth()->user())) {
                    app(EmployeeProvisioner::class)->ensureFor($user, $row['department_id'], $row['department_id'] !== null);
                }
                PersonalDetails::save($user, $row['details']);
                $audit->log('users', 'created', $user, [], $user->load('roles')->toArray() + ['source' => 'bulk upload']);
                $created[] = [$user, $password];
            }

            return $created;
        });

        // Emails go out after the accounts are saved; any that fail are listed with their password.
        $unsent = [];
        foreach ($created as [$user, $password]) {
            if (! $this->sendLoginDetails($user, $password)) {
                $unsent[] = "{$user->email}: {$password}";
            }
        }

        $redirect = redirect()->route('admin.users.index')
            ->with('success', count($created).' user(s) added. Login details with a temporary password were emailed to each.');

        return $unsent
            ? $redirect->with('error', 'Some login emails could not be sent (check Platform Configuration → Email). Give these users their temporary password:')
                ->with('import_errors', $unsent)
            : $redirect;
    }

    /** Readable temporary password that meets the mixed-case + number rule. */
    private function temporaryPassword(): string
    {
        $upper = 'ABCDEFGHJKLMNPQRSTUVWXYZ';
        $lower = 'abcdefghijkmnpqrstuvwxyz';
        $digits = '23456789';
        $all = $upper.$lower.$digits;

        $chars = [$upper[random_int(0, 23)], $lower[random_int(0, 23)], $digits[random_int(0, 7)]];
        while (count($chars) < 12) {
            $chars[] = $all[random_int(0, strlen($all) - 1)];
        }
        shuffle($chars);

        return implode('', $chars);
    }

    /** Email the new user their sign-in address and temporary password. Returns false when sending failed. */
    private function sendLoginDetails(User $user, string $password): bool
    {
        $app = config('app.name', 'ElevateHer360');
        $loginUrl = match ($user->user_type) {
            'staff' => route('admin.login'),
            'mentor', 'employer' => route('partners.'.$user->user_type.'.login'),
            default => route('login'),
        };
        $actionUrl = $loginUrl;
        $actionLabel = 'Sign in';
        $steps = 'Sign in at '.$loginUrl.'. You will be asked to choose your own password straight away.';

        if ($user->isStaff()) {
            $actionUrl = URL::temporarySignedRoute(
                'verification.verify',
                now()->addMinutes((int) config('auth.verification.expire', 60)),
                ['id' => $user->getKey(), 'hash' => sha1($user->getEmailForVerification())]
            );
            $actionLabel = 'Verify your email';
            $steps = 'First verify your email with the button below (the link expires in '.(int) config('auth.verification.expire', 60).' minutes), then '.lcfirst($steps);
        }

        app(\App\Services\NotificationDispatcher::class)->notify(
            $user,
            'account',
            $user->isStaff() ? 'Your staff account is ready' : 'Welcome to '.$app,
            'Your account has been created. Your login details, including a temporary password, were sent to '.$user->email.'.',
            $user->isStaff() ? '/admin/login' : parse_url($loginUrl, PHP_URL_PATH),
            ['user_id' => $user->id],
            false
        );

        try {
            Mail::to($user->email)->send(new SystemMail(
                subjectLine: 'Your '.$app.' login details',
                heading: 'Welcome to '.$app,
                lines: [
                    'An account has been created for you.',
                    'Login email: '.$user->email,
                    'Temporary password: '.$password,
                    $steps,
                    'Keep this password private. Our team will never ask you for it.',
                ],
                actionUrl: $actionUrl,
                actionLabel: $actionLabel,
                greeting: 'Hello '.strtok((string) $user->name, ' '),
            ));

            return true;
        } catch (\Throwable $e) {
            report($e);

            return false;
        }
    }

    public function edit(User $user)
    {
        $this->authoriseManage($user);

        return redirect()
            ->route('admin.users.index')
            ->with('open_user_modal','edit-'.$user->id);
    }

    public function syncParticipantCompulsory(User $user, EnrolmentService $enrolments)
    {
        abort_unless($user->isParticipant(), 404);
        $this->authoriseManage($user);

        $user->load(['enrolments.course.compulsoryFor', 'enrolments.course.compulsoryCourses']);
        $coreEnrolments = $user->enrolments->filter(fn ($enrolment) =>
            $enrolment->course
            && ! in_array($enrolment->status, EnrolmentService::INACTIVE_STATUSES, true)
            && $enrolment->course->compulsoryFor->isEmpty()
        );

        if ($coreEnrolments->isEmpty()) {
            return back()->with('info', 'This participant has no active core course to check.');
        }

        $before = $user->enrolments()->count();
        \Illuminate\Support\Facades\DB::transaction(function () use ($coreEnrolments, $user, $enrolments) {
            foreach ($coreEnrolments as $coreEnrolment) {
                $enrolments->enrolCompulsory($user, $coreEnrolment->course, $coreEnrolment->cohort_id);
            }
        });
        $created = max(0, $user->enrolments()->count() - $before);

        return back()->with('success', $created
            ? $created.' missing compulsory course enrolment(s) added for '.$user->name.'.'
            : 'All compulsory courses are already assigned to '.$user->name.'.');
    }

    public function update(Request $request, User $user, AuditService $audit, EnrolmentService $enrolments)
    {
        $this->authoriseManage($user);
        $old = $user->load(['roles', 'branches', 'instructedCourses'])->toArray();
        $data = $this->limitToOwnBranches($this->validated($request, $user), $user);
        $details = PersonalDetails::validated($request, $user->profile()->first());
        $roleIds = $this->validatedRoleIds($data['user_type'], $data['roles'] ?? []);

        if (
            $user->isSuperAdmin()
            && (int) $user->id === (int) auth()->id()
            && $data['status'] !== 'active'
        ) {
            throw ValidationException::withMessages([
                'status' => 'You cannot deactivate or suspend your own Super Administrator account.',
            ]);
        }

        $user->update([
            'name' => $data['name'],
            'email' => strtolower($data['email']),
            'phone' => $data['phone'] ?? null,
            'user_type' => $data['user_type'],
            'status' => $data['status'],
        ]);

        if (! empty($data['password'])) {
            // A password set by an administrator is temporary: the user must replace it.
            $user->forceFill([
                'password' => Hash::make($data['password']),
                'must_change_password' => true,
            ])->save();
            app(\App\Services\AccountSessions::class)->endOthers($user, (int) $user->id === (int) auth()->id() ? $request->session()->getId() : null);
        }

        $oldRoleIds = collect($old['roles'] ?? [])->pluck('id')->map(fn ($id) => (int) $id)->sort()->values()->all();
        $newRoleIds = collect($roleIds)->map(fn ($id) => (int) $id)->sort()->values()->all();

        $user->roles()->sync($roleIds);
        $this->syncAssignments($user, $data, $request->boolean('sync_assignments'), $enrolments);
        $this->syncEmployee($user, $request, $data);
        PersonalDetails::save($user, $details);

        if ($oldRoleIds !== $newRoleIds) {
            app(\App\Services\NotificationDispatcher::class)->notify(
                $user,
                'account_roles',
                'Your account roles were updated',
                'An administrator changed the roles assigned to your account. Review the areas you can now access.',
                '/notifications',
                ['user_id' => $user->id]
            );
        }

        $audit->log(
            'users',
            'updated',
            $user,
            $old,
            $user->fresh(['roles', 'branches', 'instructedCourses'])->toArray()
        );

        return redirect()
            ->route('admin.users.index')
            ->with('success','User updated.');
    }

    /** For someone who lost their phone and recovery codes: back to password only, and signed out everywhere. */
    public function resetTwoFactor(User $user, AuditService $audit)
    {
        $this->authoriseManage($user);
        abort_if((int) $user->id === (int) auth()->id(), 403, 'Turn off your own two-step sign-in from your profile.');
        abort_if($user->isSuperAdmin() && ! auth()->user()->isSuperAdmin(), 403, 'Only a Super Administrator can do this for another Super Administrator.');

        if ($user->hasTwoFactor()) {
            $method = $user->two_factor_method;
            app(\App\Services\TwoFactor::class)->disable($user, true);
            app(\App\Services\AccountSessions::class)->endOthers($user);
            $audit->log('users', 'two_factor_reset', $user, ['method' => $method]);
        }

        return back()->with('success', "Two-step sign-in was turned off for {$user->name}. They can sign in with their password and turn it on again.");
    }

    /**
     * Accounts the signed-in user may change. Program Officers manage the
     * participant accounts at their branches only (never staff accounts).
     */
    private function manageable($query)
    {
        $viewer = auth()->user();
        if (! BranchScope::isLimited($viewer)) {
            return $query;
        }

        return BranchScope::scopeUsers($query->where('user_type', 'participant'), $viewer);
    }

    private function authoriseManage(User $user): void
    {
        abort_unless(
            $this->manageable(User::query()->whereKey($user->getKey()))->exists(),
            403,
            'You can only manage participants at the branches assigned to you.'
        );
    }

    /**
     * A Program Officer creates and edits participant accounts at their own
     * branches: the type stays participant, the branch must be one of theirs,
     * and only participant roles can be given.
     */
    private function limitToOwnBranches(array $data, ?User $user = null): array
    {
        $own = BranchScope::branchIds(auth()->user());
        if ($own === null) {
            return $data;
        }

        if ($data['user_type'] !== 'participant') {
            throw ValidationException::withMessages(['user_type' => 'You can only create and manage participant accounts.']);
        }

        $branches = array_map('intval', $data['branches'] ?? []);
        if ($branches === [] && $user === null) {
            throw ValidationException::withMessages(['branches' => 'Choose one of your branches for this participant.']);
        }
        if (array_diff($branches, $own)) {
            throw ValidationException::withMessages(['branches' => 'You can only place participants in a branch assigned to you.']);
        }

        $participantRoles = Role::whereIn('slug', self::PARTICIPANT_ROLE_SLUGS)->pluck('id')->map(fn ($id) => (int) $id)->all();
        $data['roles'] = array_values(array_intersect(array_map('intval', $data['roles'] ?? []), $participantRoles));

        return $data;
    }

    private function validated(Request $request, ?User $user = null): array
    {
        $data = $request->validate([
            'name' => ['required','string','max:190'],
            'email' => [
                'required',
                'email',
                'max:190',
                Rule::unique('users','email')->ignore($user?->id),
            ],
            'phone' => ['nullable','string','max:30'],
            'user_type' => ['required', Rule::in(['participant', 'staff', 'mentor', 'employer'])],
            'status' => ['required','in:active,inactive,suspended,pending'],
            'password' => [
                'nullable',
                'confirmed',
                Password::min(8)->mixedCase()->numbers(),
            ],
            'roles' => ['nullable','array'],
            'roles.*' => ['integer','exists:roles,id'],
            'branches' => ['nullable','array'],
            'branches.*' => ['integer','exists:branches,id'],
            'courses' => ['nullable','array'],
            'courses.*' => ['integer','exists:courses,id'],
            // New placements need an active department; an edit may keep the current one.
            'department_id' => ['nullable', 'integer', Rule::exists('departments', 'id')->where(fn ($q) => $q->where('is_active', true)
                ->when($user?->employee?->department_id, fn ($w, $current) => $w->orWhere('id', $current)))],
        ]);

        if ($data['user_type'] === 'participant' && count($data['branches'] ?? []) > 1) {
            throw ValidationException::withMessages(['branches' => 'A participant can be assigned to one profile branch.']);
        }

        return $data;
    }

    /**
     * Persist the branch/course selections whenever the assignments tab is submitted.
     * The user type controls which areas can act on those associations; changing a
     * user's type must not silently discard the administrator's saved selections.
     */
    private function syncAssignments(User $user, array $data, bool $submitted, EnrolmentService $enrolments): void
    {
        // Forms without the Assignments tab must not wipe existing assignments.
        if (! $submitted) {
            return;
        }

        $branchIds = array_values(array_unique(array_map('intval', $data['branches'] ?? [])));
        $courseIds = array_values(array_unique(array_map('intval', $data['courses'] ?? [])));

        // The user editor is also the admin's quick assignment surface for participants:
        // their branch lives on the profile and their courses are enrolments, not courses taught.
        if ($user->isParticipant()) {
            DB::transaction(function () use ($user, $branchIds, $courseIds, $enrolments) {
                $user->branches()->sync($branchIds);
                $user->instructedCourses()->detach();
                $oldBranchId = $user->profile()->value('branch_id');
                $branchId = $branchIds[0] ?? null;
                $user->profile()->updateOrCreate(['user_id' => $user->id], ['branch_id' => $branchId]);
                $this->syncParticipantEnrolments($user, $courseIds, $branchId, $oldBranchId !== null && (int) $oldBranchId !== (int) $branchId, $enrolments);
            });

            return;
        }

        $user->branches()->sync($branchIds);

        // Keep the lead-instructor flag on courses the user was already assigned to.
        $leads = $user->instructedCourses()->wherePivot('is_lead', true)->pluck('courses.id')->all();

        $user->instructedCourses()->sync(collect($courseIds)
            ->mapWithKeys(fn ($courseId) => [$courseId => ['is_lead' => in_array($courseId, $leads, true)]])
            ->all());
    }

    /**
     * Make a participant's active enrolments match the ticked courses. Unticked
     * courses are withdrawn first (records and progress are kept; completed courses
     * are left alone), which frees the one-course-per-cohort slot for a new course.
     * Ticked courses are enrolled in the branch's cohort, or re-activated if they had
     * been withdrawn. When the branch changes, active courses move to that branch's
     * cohort where the course has one.
     *
     * @param  array<int>  $courseIds
     */
    private function syncParticipantEnrolments(User $user, array $courseIds, ?int $branchId, bool $branchChanged, EnrolmentService $enrolments): void
    {
        $existing = $user->enrolments()->get()->keyBy('course_id');

        foreach ($existing as $courseId => $enrolment) {
            if (! in_array((int) $courseId, $courseIds, true) && ! in_array($enrolment->status, ['withdrawn', 'completed'], true)) {
                $enrolment->update(['status' => 'withdrawn']);
            }
        }

        $courses = Course::query()->whereIn('id', $courseIds)->get();
        try {
            foreach ($courses as $course) {
                $cohortId = $this->branchCohortId($course, $branchId);
                $enrolment = $existing->get($course->id);

                if (! $enrolment) {
                    $enrolments->enrol($user, $course, ['cohort_id' => $cohortId]);
                } elseif ($enrolment->status === 'withdrawn') {
                    $target = $cohortId ?? $enrolment->cohort_id;
                    $enrolments->assertCanEnrol($user, $course, $target, $enrolment->id);
                    $enrolment->update(['status' => 'enrolled', 'cohort_id' => $target]);
                    $enrolments->enrolCompulsory($user, $course, $target);
                } elseif ($branchChanged && $cohortId && (int) $enrolment->cohort_id !== $cohortId && $enrolment->status !== 'completed') {
                    $enrolments->assertCanEnrol($user, $course, $cohortId, $enrolment->id);
                    $enrolment->update(['cohort_id' => $cohortId]);
                }
            }
        } catch (ValidationException $e) {
            // Shown on the Courses field of the form.
            throw ValidationException::withMessages(['courses' => collect($e->errors())->flatten()->first()]);
        }
    }

    /** The course's first cohort for the branch (its own branch or one of its branches). */
    private function branchCohortId(Course $course, ?int $branchId): ?int
    {
        return $course->cohorts()
            ->when($branchId, fn ($query) => $query->where(fn ($q) => $q->where('cohorts.branch_id', $branchId)
                ->orWhereHas('branches', fn ($branches) => $branches->where('branches.id', $branchId))))
            ->orderBy('cohorts.id')
            ->value('cohorts.id');
    }

    /**
     * Every staff account is an employee: make sure the directory record exists
     * (automatic employee number) and apply the department chosen on the form.
     */
    private function syncEmployee(User $user, Request $request, array $data): void
    {
        if (! $user->isStaff() || BranchScope::isLimited(auth()->user())) {
            return;
        }

        $departmentId = isset($data['department_id']) ? (int) $data['department_id'] : null;
        app(EmployeeProvisioner::class)->ensureFor($user, $departmentId, $request->has('department_id'));
    }

    private function validatedRoleIds(string $userType, array $roleIds): array
    {
        if ($roleIds === []) {
            return [];
        }

        $roles = Role::query()
            ->whereIn('id', $roleIds)
            ->get(['id','slug','name']);

        if ($roles->count() !== count(array_unique($roleIds))) {
            throw ValidationException::withMessages([
                'roles' => 'One or more selected roles do not exist.',
            ]);
        }

        foreach ($roles as $role) {
            $isParticipantRole = in_array(
                $role->slug,
                self::PARTICIPANT_ROLE_SLUGS,
                true
            );

            if ($userType !== 'staff' && ! $isParticipantRole) {
                throw ValidationException::withMessages([
                    'roles' => "The role '{$role->name}' is a staff/system role and cannot be assigned to a {$userType} account.",
                ]);
            }

            if ($userType === 'staff' && $isParticipantRole) {
                throw ValidationException::withMessages([
                    'roles' => "The role '{$role->name}' is a partner/participant role and cannot be assigned to a staff account.",
                ]);
            }
        }

        return $roles->pluck('id')->map(fn ($id) => (int) $id)->all();
    }
}
