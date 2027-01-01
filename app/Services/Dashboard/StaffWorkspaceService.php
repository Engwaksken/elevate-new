<?php

namespace App\Services\Dashboard;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Role-specific dashboard workspaces for staff.
 *
 * Each staff role maps to a workspace (HR, programmes, MEAL, ...). A workspace leads with
 * its "priorities": the four figures that person should act on first, in order of
 * importance for that role. Then come the headline figures, a "needs attention" list
 * (sorted most urgent first), upcoming items and shortcuts. Administrators get an
 * organisation-wide approvals workspace above the organisation overview.
 *
 * Every figure is computed defensively: a missing table, column or route simply
 * yields 0 / no link instead of breaking the dashboard.
 */
final class StaffWorkspaceService
{
    /** Role slug => workspace key. Order decides tab order for users with several roles. */
    public const ROLE_WORKSPACES = [
        'super-administrator' => 'admin',
        'super-admin' => 'admin',
        'administrator' => 'admin',
        'executive-director' => 'admin',
        'hr' => 'hr',
        'programs-lead' => 'programmes',
        'program-manager' => 'programmes',
        'program-officer' => 'programmeOfficer',
        'meal-lead' => 'meal',
        'me-officer' => 'meal',
        'operations-lead' => 'operations',
        'operations-officer' => 'operations',
        'procurement-officer' => 'procurement',
        'finance' => 'finance',
        'accountant' => 'finance',
        'asset-stores-officer' => 'assets',
        'mentorship-coordinator' => 'mentorship',
        'career-coach' => 'mentorship',
        'placement-officer' => 'jobs',
        'communications-lead' => 'communications',
        'safeguarding-officer' => 'safeguarding',
        'office-assistant' => 'officeCare',
        'it-lead' => 'it',
        'it-assistant' => 'it',
        'library-administrator' => 'library',
        'instructor' => 'teaching',
        'trainer' => 'teaching',
    ];

    /** Tone order for sorting: most urgent first. */
    private const TONE_WEIGHT = ['danger' => 0, 'warning' => 1, 'default' => 2];

    /** Workspace keys for the user, in a stable order. */
    public function keysFor(User $user): array
    {
        $slugs = $user->effectiveRolesQuery()->pluck('slug')->all();
        $keys = [];
        foreach (self::ROLE_WORKSPACES as $slug => $key) {
            if (in_array($slug, $slugs, true) && ! in_array($key, $keys, true)) {
                $keys[] = $key;
            }
        }
        // A programme lead already sees everything a programme officer does.
        if (in_array('programmes', $keys, true)) {
            $keys = array_values(array_diff($keys, ['programmeOfficer']));
        }

        return $keys;
    }

    /** Built workspaces for the user. */
    public function for(User $user): array
    {
        $workspaces = [];
        foreach ($this->keysFor($user) as $key) {
            $workspaces[$key] = $this->clean($this->{$key}($user));
        }

        return $workspaces;
    }

    /** The signed-in member's own work, shown to every staff member. */
    public function myWork(User $user): array
    {
        $employeeId = $this->safe(fn () => (int) DB::table('employees')->where('user_id', $user->id)->value('id'));

        $planning = app(\App\Services\Planning\PlanningWorkItems::class);

        return $this->clean(['items' => [
            $this->item('My leave awaiting approval', $employeeId ? $this->safe(fn () => DB::table('leave_requests')->where('employee_id', $employeeId)->whereIn('status', ['pending', 'submitted', 'supervisor_approved'])->count()) : 0, 'fa-calendar-minus', 'staff.hr.index'),
            $this->item('My team\'s leave to approve', $this->safe(fn () => DB::table('leave_requests')->join('employees', 'employees.id', '=', 'leave_requests.employee_id')->where('employees.supervisor_user_id', $user->id)->whereIn('leave_requests.status', ['pending', 'submitted'])->count()), 'fa-user-clock', 'admin.hr.leave.index', 'warning'),
            $this->item('Requests waiting for my decision', $this->safe(fn () => \App\Support\FinanceRoles::isTeam($user) ? app(\App\Services\Finance\AuthorizationQueue::class)->counts($user)['mine'] : 0), 'fa-stamp', 'admin.authorizations.index', 'warning'),
            $this->item('My refund claims to finish', $this->count('staff_refunds', fn ($q) => $q->where('user_id', $user->id)->whereIn('status', ['draft', 'returned'])), 'fa-receipt', 'staff.refunds.index', 'warning'),
            $this->item('Documents to sign', $this->safe(fn () => DB::table('signature_request_recipients')->join('signature_requests', 'signature_requests.id', '=', 'signature_request_recipients.signature_request_id')->where('signature_request_recipients.user_id', $user->id)->where('signature_request_recipients.status', 'pending')->where('signature_requests.status', 'in_progress')->count()), 'fa-file-signature', 'staff.signatures.index', 'warning'),
            $this->item('Exit clearances to sign', $this->safe(fn () => $this->exitClearancesFor($user)), 'fa-door-open', 'staff.exit-clearances.index', 'warning'),
            $this->item('Complaints to respond to', $this->safe(fn () => ($r = \App\Support\ComplaintAccess::recipientsFor($user)) ? DB::table('staff_complaints')->whereIn('recipient', $r)->where('status', 'submitted')->count() : 0), 'fa-inbox', 'staff.complaints.inbox', 'warning'),
            $this->item('Appraisals to review', $this->safe(fn () => DB::table('appraisals')->where('manager_user_id', $user->id)->whereNull('manager_submitted_at')->whereNotNull('employee_submitted_at')->count()), 'fa-clipboard-check', 'staff.appraisals.team', 'warning'),
            $this->item('My weekly report late or returned', $this->safe(fn () => $planning->myWeeklyReports($user)), 'fa-calendar-week', 'staff.weekly.index', 'warning'),
            $this->item('Weekly reports to review', $this->safe(fn () => $planning->weeklyReportsToReview($user)), 'fa-user-check', 'staff.weekly.team', 'warning'),
            $this->item('Team weekly reports missing', $this->safe(fn () => $planning->teamReportsMissing($user)), 'fa-calendar-xmark', 'staff.weekly.team', 'warning'),
            $this->item('Team KPIs to approve', $this->safe(fn () => $planning->kpisToApprove($user)), 'fa-bullseye', 'staff.kpis.index', 'warning'),
            $this->item('Plan changes to decide', $this->safe(fn () => $planning->planChangesToDecide($user)), 'fa-code-compare', 'admin.planning.changes.index', 'warning'),
            $this->item('KPI changes to decide', $this->safe(fn () => $planning->kpiChangesToDecide($user)), 'fa-code-compare', 'staff.kpis.index', 'warning'),
            $this->item('Plans waiting for my approval', $this->safe(fn () => $planning->plansToApprove($user)), 'fa-stamp', 'admin.planning.workplans.index', 'warning'),
            $this->item('Board report to approve', $this->safe(fn () => $planning->boardReportsToApprove($user)), 'fa-landmark', 'admin.operations.board', 'warning'),
            $this->item('My funding deadlines late or within 14 days', $this->safe(fn () => $planning->fundingDeadlines($user)), 'fa-seedling', 'admin.planning.funding.index', 'warning'),
            $this->item('Income to record or follow up', $this->safe(fn () => $planning->incomeToRecord($user)), 'fa-coins', 'admin.planning.income.index', 'warning'),
            $this->item('Work plan deliverables late or due this week', $this->safe(fn () => $planning->deliverablesDue($user)), 'fa-list-check', 'admin.planning.workplans.index', 'warning'),
            $this->item('My appraisals to complete or confirm', $this->safe(fn () => $planning->myAppraisals($user)), 'fa-clipboard-user', 'staff.performance.index', 'warning'),
            $this->item('Appraisal meetings and confirmations to do', $this->safe(fn () => $planning->appraisalsToFinish($user)), 'fa-handshake', 'staff.performance.index', 'warning'),
            $this->item('Staff appraisals past their due date', $this->safe(fn () => $planning->appraisalsOverdue($user)), 'fa-hourglass-end', 'admin.hr.appraisals.index', 'warning'),
            $this->item('Meeting minutes to write', $this->count('staff_meetings', fn ($q) => $q->where('secretary_user_id', $user->id)->whereNull('cancelled_at')->whereNull('minutes_shared_at')->where('starts_at', '<=', now())), 'fa-pen-to-square', 'admin.meetings.index', 'warning'),
            $this->item('Operations work due or overdue', $this->count('operations_records', fn ($q) => $q->where('owner_user_id', $user->id)->where('status', 'in_progress')->whereDate('due_date', '<=', today())), 'fa-gears', 'admin.operations.index', 'warning'),
            $this->item('Risks I own due for review', $this->count('risk_register', fn ($q) => $q->where('owner_user_id', $user->id)->where('status', '!=', 'closed')->whereDate('review_date', '<=', today())), 'fa-shield-halved', 'admin.risks.index', 'warning'),
            $this->item('New safeguarding concerns', \App\Support\SafeguardingAccess::ready() && \App\Support\SafeguardingAccess::handles($user) ? $this->count('safeguarding_cases', fn ($q) => $q->where('status', 'reported')) : 0, 'fa-shield-heart', 'admin.safeguarding.cases.index', 'danger'),
            $this->item('Cleaning checks left today', $this->safe(fn () => $this->cleaningLeftToday($user)), 'fa-broom', 'admin.office-care.index', 'warning'),
            $this->item('New job applications', \App\Support\RoleDashboards::placement($user) ? $this->count('job_applications', fn ($q) => $q->where('status', 'submitted')) : 0, 'fa-briefcase', 'admin.placement.dashboard', 'warning'),
            $this->item('IT tickets assigned to me', $this->count('it_support_tickets', fn ($q) => $q->where('assignee_id', $user->id)->whereIn('status', ['open', 'in_progress'])), 'fa-headset', 'it-support.tickets.index', 'warning'),
            $this->item('Unassigned IT tickets', $user->hasAnyRole([...\App\Services\ItSupportTicketService::SUPPORT_ROLES]) ? $this->count('it_support_tickets', fn ($q) => $q->whereNull('assignee_id')->whereIn('status', ['open', 'in_progress'])) : 0, 'fa-ticket', 'it-support.tickets.index', 'warning'),
            $this->item('Operations requests to decide', $this->safe(fn () => \App\Models\OperationsRecord::where('status', 'submitted')->get()->filter(fn ($r) => $r->canDecide($user))->count()), 'fa-stamp', 'admin.operations.index', 'warning'),
            $this->item('Completed operations work to check', $this->safe(fn () => \App\Models\OperationsRecord::where('status', 'completed')->get()->filter(fn ($r) => $r->canVerify($user))->count()), 'fa-clipboard-check', 'admin.operations.index', 'warning'),
            $this->item('Asset checks to approve', $user->hasPermission('assets.manage') ? $this->safe(fn () => \App\Models\AssetStocktake::where('status', 'completed')->whereNull('approved_at')->get()->filter(fn ($c) => $c->canApprove($user))->count()) : 0, 'fa-list-check', 'admin.assets.verification.index', 'warning'),
            $this->item('Stock items at or below reorder level', $this->safe(fn () => \App\Support\AdministrationAccess::ready() && \App\Support\AdministrationAccess::managesStock($user) ? $this->lowStock() : 0), 'fa-boxes-stacked', 'admin.stock.index', 'warning'),
            $this->item('Office register items due this week', $this->safe(fn () => $this->registerItemsDue($user)), 'fa-building', 'admin.administration.dashboard', 'warning'),
            $this->item('Upcoming events not yet published', \App\Support\RoleDashboards::communications($user) ? $this->count('events', fn ($q) => $q->whereNull('deleted_at')->where('is_published', false)->where('starts_at', '>=', now())) : 0, 'fa-bullhorn', 'admin.communications.dashboard', 'warning'),
        ]])['items'];
    }

    /** Active stock items whose balance (the sum of movements) is at or below the reorder level. */
    private function lowStock(): int
    {
        return DB::table('stock_items')->where('stock_items.is_active', true)->where('stock_items.reorder_level', '>', 0)
            ->leftJoin('stock_movements', 'stock_movements.stock_item_id', '=', 'stock_items.id')
            ->groupBy('stock_items.id', 'stock_items.reorder_level')
            ->havingRaw('COALESCE(SUM(stock_movements.quantity), 0) <= stock_items.reorder_level')
            ->select('stock_items.id')->get()->count();
    }

    /** Office register entries this person looks after that fall due within a week and still need attention. */
    private function registerItemsDue(User $user): int
    {
        if (! Schema::hasTable('administration_entries')) {
            return 0;
        }
        $done = collect(config('administration.registers', []))->flatMap(fn ($r) => $r['done'] ?? [])->unique()->values()->all();

        return DB::table('administration_entries')->where('responsible_user_id', $user->id)->whereNotNull('due_date')
            ->whereDate('due_date', '<=', today()->addDays(7))->when($done, fn ($q) => $q->whereNotIn('status', $done))->count();
    }

    /** Office assistants: today's active cleaning tasks of theirs (or nobody's) not yet ticked. */
    private function cleaningLeftToday(User $user): int
    {
        if (! \App\Support\OfficeCareAccess::ready() || ! \App\Support\OfficeCareAccess::isAssistant($user)) {
            return 0;
        }

        return \App\Models\CleaningTask::active()->where(fn ($q) => $q->whereNull('assigned_user_id')->orWhere('assigned_user_id', $user->id))
            ->whereDoesntHave('checks', fn ($q) => $q->whereDate('check_date', today()))->get()
            ->filter(fn ($task) => $task->isDueOn(today()))->count();
    }

    private function exitClearancesFor(User $user): int
    {
        return \App\Models\ExitClearance::with('staffExit.clearances')->where('responsible_user_id', $user->id)->where('status', '!=', 'cleared')
            ->whereHas('staffExit', fn ($q) => $q->where('status', '!=', 'completed'))->get()
            ->filter(fn ($c) => $c->staffExit?->currentClearance()?->id === $c->id)->count();
    }

    /* -------------------------------------------------------------- workspaces */

    private function admin(User $user): array
    {
        return [
            'title' => 'Organisation',
            'icon' => 'fa-building-columns',
            'intro' => 'Approvals waiting across the organisation, then the figures that matter most.',
            'hub' => ['admin.executive-dashboard', 'Open executive dashboard'],
            'priorities' => [
                $this->item('Leave requests awaiting a decision', $this->count('leave_requests', fn ($q) => $q->whereIn('status', ['pending', 'submitted', 'supervisor_approved'])), 'fa-calendar-minus', 'admin.hr.leave.index', 'warning'),
                $this->item('Purchase requests awaiting approval', $this->count('purchase_requests', fn ($q) => $q->where('status', 'submitted')), 'fa-stamp', 'admin.procurement.requests.index', 'warning'),
                $this->item('Workplans awaiting approval', $this->count('workplans', fn ($q) => $q->whereIn('status', ['submitted', 'under_review'])), 'fa-list-check', 'admin.workplans.index', 'warning'),
                $this->item('Unassigned IT tickets', $this->count('it_support_tickets', fn ($q) => $q->where('status', '!=', 'resolved')->whereNull('assignee_id')), 'fa-headset', 'it-support.tickets.index', 'danger'),
            ],
            'stats' => [
                $this->item('Participants', $this->count('users', fn ($q) => $q->where('user_type', 'participant')), 'fa-users', 'admin.participants.index'),
                $this->item('Active enrolments', $this->count('enrolments', fn ($q) => $q->whereIn('status', ['enrolled', 'in_progress'])), 'fa-user-check', 'admin.elearning.enrolments.index'),
                $this->item('Active programmes', $this->count('programmes', fn ($q) => $q->where('status', 'active')), 'fa-diagram-project', 'admin.programmes.index'),
                $this->item('Active employees', $this->count('employees', fn ($q) => $q->where('status', '!=', 'exited')), 'fa-id-badge', 'admin.hr.employees.index'),
            ],
            'attention' => [
                $this->item('Course applications to review', $this->count('course_applications', fn ($q) => $q->where('status', 'submitted')), 'fa-inbox', 'admin.course-calls.index', 'warning'),
                $this->item('MEAL reports awaiting approval', $this->count('meal_reports', fn ($q) => $q->where('status', 'draft')), 'fa-file-lines', 'admin.meal.reports.index'),
                $this->item('Indicator results to verify', $this->count('indicator_results', fn ($q) => $q->where('verification_status', 'submitted')), 'fa-clipboard-check', 'admin.indicators.index'),
                $this->item('Success stories to review', $this->count('success_stories', fn ($q) => $q->where('status', 'submitted')->whereNull('deleted_at')), 'fa-star', 'admin.meal.stories.index'),
                $this->item('Jobs awaiting review', $this->count('jobs', fn ($q) => $q->whereIn('status', ['pending', 'pending_approval'])->whereNull('deleted_at')), 'fa-briefcase', 'admin.jobs.index'),
                $this->item('Employers awaiting approval', $this->count('employers', fn ($q) => $q->where('status', 'pending')), 'fa-building-circle-check', 'admin.jobs.employers.index'),
                $this->item('Mentor applications to review', $this->count('mentor_profiles', fn ($q) => $q->where('status', 'pending')), 'fa-user-plus', 'admin.mentorship.mentors.index'),
                $this->item('Contracts ending in 60 days', $this->count('employment_contracts', fn ($q) => $q->where('status', 'active')->whereNotNull('end_date')->whereBetween('end_date', [today()->toDateString(), today()->addDays(60)->toDateString()])), 'fa-file-contract', 'admin.hr.employees.index', 'danger'),
            ],
            'links' => [
                ['admin.users.index', 'Users', 'fa-users'],
                ['admin.roles.index', 'Roles & permissions', 'fa-user-shield'],
                ['admin.meal.dashboard', 'MEAL dashboard', 'fa-chart-line'],
                ['admin.hr.dashboard', 'HR operations', 'fa-people-roof'],
                ['admin.procurement.requests.index', 'Procurement', 'fa-cart-shopping'],
                ['admin.settings.index', 'System settings', 'fa-gears'],
            ],
        ];
    }

    private function hr(User $user): array
    {
        $today = today()->toDateString();

        return [
            'title' => 'Human Resources',
            'icon' => 'fa-users-gear',
            'intro' => 'Your people, leave, recruitment and compliance at a glance.',
            'hub' => ['admin.hr.dashboard', 'Open HR Operations'],
            'priorities' => [
                $this->item('Leave requests awaiting a decision', $this->count('leave_requests', fn ($q) => $q->whereIn('status', ['pending', 'submitted', 'supervisor_approved'])), 'fa-calendar-minus', 'admin.hr.leave.index', 'warning'),
                $this->item('Contracts ending in 60 days', $this->count('employment_contracts', fn ($q) => $q->where('status', 'active')->whereNotNull('end_date')->whereBetween('end_date', [$today, today()->addDays(60)->toDateString()])), 'fa-file-contract', 'admin.hr.employees.index', 'danger'),
                $this->item('New applicants to screen', $this->count('recruitment_applicants', fn ($q) => $q->where('status', 'new')), 'fa-inbox', 'admin.hr.recruitment.index', 'warning'),
                $this->item('Staff documents to review', $this->count('staff_documents', fn ($q) => $q->where('status', 'submitted')), 'fa-file-circle-check', 'admin.hr.compliance.index', 'warning'),
            ],
            'stats' => [
                $this->item('Employees', $this->count('employees', fn ($q) => $q->where('status', '!=', 'exited')), 'fa-users', 'admin.hr.employees.index'),
                $this->item('On leave today', $this->count('leave_requests', fn ($q) => $q->where('status', 'hr_approved')->whereDate('start_date', '<=', $today)->whereDate('end_date', '>=', $today)), 'fa-person-walking-luggage', 'admin.hr.dashboard'),
                $this->item('Open vacancies', $this->count('recruitment_vacancies', fn ($q) => $q->where('status', 'open')->whereNull('deleted_at')), 'fa-briefcase', 'admin.hr.recruitment.index'),
                $this->item('On probation', $this->count('employees', fn ($q) => $q->where('status', 'probation')), 'fa-hourglass-half', 'admin.hr.employees.index'),
            ],
            'attention' => [
                $this->item('Attendance corrections to decide', $this->count('attendance_corrections', fn ($q) => $q->where('status', 'pending')), 'fa-clock', 'admin.hr.attendance.index', 'warning'),
                $this->item('Attendance reports to verify', $this->count('attendance_reports', fn ($q) => $q->where('status', 'draft')), 'fa-clipboard-list', 'admin.hr.attendance.index', 'warning'),
                $this->item('Appraisals awaiting HR sign-off', $this->count('appraisals', fn ($q) => $q->whereNotNull('manager_submitted_at')->whereNull('hr_finalised_at')->whereNull('locked_at')), 'fa-clipboard-check', 'admin.hr.appraisals.index', 'warning'),
                $this->item('Probation ending in 30 days', $this->count('employees', fn ($q) => $q->where('status', 'probation')->whereBetween('probation_end_date', [$today, today()->addDays(30)->toDateString()])), 'fa-user-check', 'admin.hr.employees.index'),
                $this->item('Staff exits in progress', $this->count('staff_exits', fn ($q) => $q->whereIn('status', ['initiated', 'cleared'])), 'fa-door-open', 'admin.hr.exits.index'),
            ],
            'upcoming' => [
                'title' => 'Upcoming interviews',
                'route' => 'admin.hr.recruitment.index',
                'rows' => $this->rows(fn () => DB::table('recruitment_interviews')
                    ->join('recruitment_applicants', 'recruitment_applicants.id', '=', 'recruitment_interviews.applicant_id')
                    ->leftJoin('recruitment_vacancies', 'recruitment_vacancies.id', '=', 'recruitment_interviews.vacancy_id')
                    ->where('recruitment_interviews.status', 'scheduled')->where('recruitment_interviews.scheduled_at', '>=', now()->startOfDay())
                    ->orderBy('recruitment_interviews.scheduled_at')->limit(5)
                    ->get(['recruitment_applicants.name', 'recruitment_vacancies.title', 'recruitment_interviews.scheduled_at'])
                    ->map(fn ($r) => [$r->name, $r->title ?: 'Interview', $this->when($r->scheduled_at)])),
            ],
            'links' => [
                ['admin.hr.employees.index', 'Employees', 'fa-id-badge'],
                ['admin.hr.leave.index', 'Leave', 'fa-calendar-minus'],
                ['admin.hr.recruitment.index', 'Recruitment', 'fa-user-plus'],
                ['admin.hr.appraisals.index', 'Appraisals', 'fa-clipboard-check'],
                ['admin.hr.attendance.index', 'Staff Attendance', 'fa-clock'],
                ['admin.hr.compliance.index', 'Compliance', 'fa-shield-halved'],
                ['admin.hr.policies.index', 'Policies', 'fa-scale-balanced'],
                ['admin.hr.exits.index', 'Exits', 'fa-door-open'],
            ],
        ];
    }

    /** Programmes lead / manager: the whole portfolio. */
    private function programmes(User $user): array
    {
        $today = today()->toDateString();

        return [
            'title' => 'Programmes',
            'icon' => 'fa-diagram-project',
            'intro' => 'Approvals and delivery risks across every programme, then the portfolio figures.',
            'hub' => ['admin.projects.dashboard', 'Open projects dashboard'],
            'priorities' => [
                $this->item('Workplans awaiting approval', $this->count('workplans', fn ($q) => $q->whereIn('status', ['submitted', 'under_review'])), 'fa-list-check', 'admin.workplans.index', 'warning'),
                $this->item('Overdue activities', $this->count('activities', fn ($q) => $q->whereNotIn('status', ['completed', 'cancelled'])->whereDate('end_date', '<', $today)), 'fa-triangle-exclamation', 'admin.workplans.index', 'danger'),
                $this->item('Course applications to review', $this->count('course_applications', fn ($q) => $q->where('status', 'submitted')), 'fa-inbox', 'admin.course-calls.index', 'warning'),
                $this->item('Milestones due in 14 days', $this->count('milestones', fn ($q) => $q->whereNotIn('status', ['completed', 'cancelled'])->whereBetween('due_date', [$today, today()->addDays(14)->toDateString()])), 'fa-flag-checkered', 'admin.workplans.index', 'warning'),
            ],
            'stats' => [
                $this->item('Active programmes', $this->count('programmes', fn ($q) => $q->where('status', 'active')), 'fa-diagram-project', 'admin.programmes.index'),
                $this->item('Active enrolments', $this->count('enrolments', fn ($q) => $q->whereIn('status', ['enrolled', 'in_progress'])), 'fa-user-check', 'admin.elearning.enrolments.index'),
                $this->item('Participants', $this->count('users', fn ($q) => $q->where('user_type', 'participant')), 'fa-users', 'admin.participants.index'),
                $this->item('Cohorts', $this->count('cohorts'), 'fa-people-group', 'admin.cohorts.index'),
            ],
            'attention' => [
                $this->item('Open risks and issues', $this->count('risks', fn ($q) => $q->whereNotIn('status', ['closed', 'resolved'])) + $this->count('issues', fn ($q) => $q->whereNotIn('status', ['closed', 'resolved'])), 'fa-bug', 'admin.projects.index'),
                $this->item('Indicator results to verify', $this->count('indicator_results', fn ($q) => $q->where('verification_status', 'submitted')), 'fa-clipboard-check', 'admin.indicators.index'),
            ],
            'upcoming' => $this->activitiesStartingSoon(),
            'links' => [
                ['admin.programmes.index', 'Programmes', 'fa-diagram-project'],
                ['admin.projects.index', 'Projects', 'fa-folder-tree'],
                ['admin.workplans.index', 'Workplans', 'fa-list-check'],
                ['admin.cohorts.index', 'Cohorts', 'fa-people-group'],
                ['admin.participants.index', 'Participants', 'fa-users'],
                ['admin.course-calls.index', 'Course calls', 'fa-bullhorn'],
            ],
        ];
    }

    /** Programme officer: their own activities first, then the programme picture. */
    private function programmeOfficer(User $user): array
    {
        $today = today()->toDateString();
        $mine = fn ($q) => $q->where('responsible_user_id', $user->id)->whereNotIn('status', ['completed', 'cancelled']);

        return [
            'title' => 'Programmes',
            'icon' => 'fa-diagram-project',
            'intro' => 'The activities you are responsible for, then the programme picture.',
            'hub' => ['admin.workplans.index', 'Open workplans'],
            'priorities' => [
                $this->item('My overdue activities', $this->count('activities', fn ($q) => $mine($q)->whereDate('end_date', '<', $today)), 'fa-triangle-exclamation', 'admin.workplans.index', 'danger'),
                $this->item('My activities due in 7 days', $this->count('activities', fn ($q) => $mine($q)->whereBetween('end_date', [$today, today()->addDays(7)->toDateString()])), 'fa-hourglass-half', 'admin.workplans.index', 'warning'),
                $this->item('Course applications to review', $this->count('course_applications', fn ($q) => $q->where('status', 'submitted')), 'fa-inbox', 'admin.course-calls.index', 'warning'),
                $this->item('Classes today', $this->count('course_time_slots', fn ($q) => $q->whereBetween('starts_at', [now()->startOfDay()->utc(), now()->endOfDay()->utc()])->where(fn ($w) => $w->whereNull('status')->orWhere('status', '!=', 'cancelled'))), 'fa-chalkboard', 'admin.elearning.timetable.index'),
            ],
            'stats' => [
                $this->item('My open activities', $this->count('activities', $mine), 'fa-list-check', 'admin.workplans.index'),
                $this->item('Active programmes', $this->count('programmes', fn ($q) => $q->where('status', 'active')), 'fa-diagram-project', 'admin.programmes.index'),
                $this->item('Active enrolments', $this->count('enrolments', fn ($q) => $q->whereIn('status', ['enrolled', 'in_progress'])), 'fa-user-check', 'admin.elearning.enrolments.index'),
                $this->item('Cohorts', $this->count('cohorts'), 'fa-people-group', 'admin.cohorts.index'),
            ],
            'attention' => [
                $this->item('Milestones due in 14 days', $this->count('milestones', fn ($q) => $q->whereNotIn('status', ['completed', 'cancelled'])->whereBetween('due_date', [$today, today()->addDays(14)->toDateString()])), 'fa-flag-checkered', 'admin.workplans.index'),
            ],
            'upcoming' => $this->activitiesStartingSoon($user->id),
            'links' => [
                ['admin.workplans.index', 'Workplans', 'fa-list-check'],
                ['admin.course-calls.index', 'Course calls', 'fa-bullhorn'],
                ['admin.cohorts.index', 'Cohorts', 'fa-people-group'],
                ['admin.participants.index', 'Participants', 'fa-users'],
                ['admin.elearning.timetable.index', 'Timetables', 'fa-calendar-week'],
            ],
        ];
    }

    private function activitiesStartingSoon(?int $userId = null): array
    {
        $today = today()->toDateString();

        return [
            'title' => $userId ? 'My activities starting soon' : 'Activities starting soon',
            'route' => 'admin.workplans.index',
            'rows' => $this->rows(fn () => DB::table('activities')
                ->when($userId, fn ($q) => $q->where('responsible_user_id', $userId))
                ->whereNotIn('status', ['completed', 'cancelled'])->whereBetween('start_date', [$today, today()->addDays(14)->toDateString()])
                ->orderBy('start_date')->limit(5)->get(['title', 'location', 'start_date'])
                ->map(fn ($r) => [$r->title, $r->location ?: 'Activity', $this->when($r->start_date, false)])),
        ];
    }

    private function meal(User $user): array
    {
        return [
            'title' => 'Monitoring, Evaluation & Learning',
            'icon' => 'fa-chart-line',
            'intro' => 'Results and stories waiting for verification, then the impact figures.',
            'hub' => ['admin.meal.dashboard', 'Open MEAL dashboard'],
            'priorities' => [
                $this->item('Indicator results to verify', $this->count('indicator_results', fn ($q) => $q->where('verification_status', 'submitted')), 'fa-clipboard-check', 'admin.indicators.index', 'warning'),
                $this->item('Outcomes to verify', $this->count('participant_outcomes', fn ($q) => $q->where('verification_status', 'submitted')), 'fa-user-check', 'admin.jobs.outcomes.index', 'warning'),
                $this->item('MEAL reports awaiting approval', $this->count('meal_reports', fn ($q) => $q->where('status', 'draft')), 'fa-file-lines', 'admin.meal.reports.index', 'warning'),
                $this->item('Success stories to review', $this->count('success_stories', fn ($q) => $q->where('status', 'submitted')->whereNull('deleted_at')), 'fa-star', 'admin.meal.stories.index', 'warning'),
            ],
            'stats' => [
                $this->item('Active indicators', $this->count('indicators', fn ($q) => $q->where('status', 'active')), 'fa-bullseye', 'admin.indicators.index'),
                $this->item('Verified outcomes', $this->count('participant_outcomes', fn ($q) => $q->where('verification_status', 'verified')), 'fa-circle-check', 'admin.jobs.outcomes.index'),
                $this->item('Completed learners', $this->count('enrolments', fn ($q) => $q->where('status', 'completed')), 'fa-graduation-cap', 'admin.elearning.enrolments.index'),
                $this->item('Certificates issued', $this->count('certificates'), 'fa-award', 'admin.elearning.certificates.index'),
            ],
            'attention' => [
                $this->item('Indicators with no results yet', $this->safe(fn () => DB::table('indicators')->where('status', 'active')->whereNotExists(fn ($q) => $q->from('indicator_results')->whereColumn('indicator_results.indicator_id', 'indicators.id'))->count()), 'fa-circle-question', 'admin.indicators.index'),
            ],
            'links' => [
                ['admin.meal.dashboard', 'MEAL dashboard', 'fa-chart-line'],
                ['admin.meal.reports.index', 'MEAL reports', 'fa-file-lines'],
                ['admin.meal.stories.index', 'Success stories', 'fa-star'],
                ['admin.indicators.index', 'Indicators', 'fa-bullseye'],
                ['admin.results-framework.index', 'Results framework', 'fa-sitemap'],
                ['admin.jobs.outcomes.index', 'Outcomes', 'fa-circle-check'],
            ],
        ];
    }

    private function operations(User $user): array
    {
        $procurement = $this->procurement($user);
        $assets = $this->assets($user);
        $today = today()->toDateString();

        return [
            'title' => 'Operations',
            'icon' => 'fa-building',
            'intro' => 'Approvals and late deliveries first, then procurement, assets, leave and events.',
            'priorities' => [
                $procurement['priorities'][0], // purchase requests awaiting approval
                $procurement['priorities'][1], // deliveries overdue
                $assets['priorities'][0],      // assets overdue for return
                $this->item('Staff on leave today', $this->count('leave_requests', fn ($q) => $q->where('status', 'hr_approved')->whereDate('start_date', '<=', $today)->whereDate('end_date', '>=', $today)), 'fa-person-walking-luggage', 'admin.hr.leave.index'),
            ],
            'stats' => [
                $procurement['stats'][0],
                $procurement['stats'][3],
                $assets['stats'][0],
                $this->item('Events this month', $this->count('events', fn ($q) => $q->whereNull('deleted_at')->whereBetween('starts_at', [now()->startOfMonth(), now()->endOfMonth()])), 'fa-calendar-days', 'admin.events.index'),
            ],
            'attention' => array_merge(array_slice($procurement['priorities'], 2), $procurement['attention'], array_slice($assets['priorities'], 1), $assets['attention']),
            'links' => array_merge($procurement['links'], $assets['links'], [['admin.events.index', 'Events', 'fa-calendar-days']]),
        ];
    }

    private function procurement(User $user): array
    {
        $today = today()->toDateString();

        return [
            'title' => 'Procurement',
            'icon' => 'fa-cart-shopping',
            'intro' => 'Purchase requests, orders, deliveries and supplier receipts.',
            'hub' => ['admin.procurement.dashboard', 'Orders, delivery and payment'],
            'priorities' => [
                $this->item('Purchase requests awaiting approval', $this->count('purchase_requests', fn ($q) => $q->where('status', 'submitted')), 'fa-stamp', 'admin.procurement.requests.index', 'warning'),
                $this->item('Deliveries overdue', $this->count('purchase_orders', fn ($q) => $q->whereNotIn('status', ['received', 'closed', 'cancelled'])->whereDate('expected_delivery_date', '<', $today)), 'fa-truck-ramp-box', 'admin.procurement.purchase-orders.index', 'danger'),
                $this->item('Approved requests not yet ordered', $this->count('purchase_requests', fn ($q) => $q->where('status', 'approved')), 'fa-cart-arrow-down', 'admin.procurement.requests.index', 'warning'),
                $this->item('Supplier receipts to follow up', $this->count('payment_vouchers', self::receiptsAwaited(...)), 'fa-receipt', 'admin.procurement.payments.index', 'warning'),
            ],
            'stats' => [
                $this->item('Open purchase requests', $this->count('purchase_requests', fn ($q) => $q->whereNotIn('status', ['closed', 'cancelled', 'rejected', 'received'])), 'fa-cart-shopping', 'admin.procurement.requests.index'),
                $this->item('Open purchase orders', $this->count('purchase_orders', fn ($q) => $q->whereNotIn('status', ['received', 'closed', 'cancelled'])), 'fa-file-invoice', 'admin.procurement.purchase-orders.index'),
                $this->item('Concept notes approved this year', $this->count('concept_notes', fn ($q) => $q->where('status', 'approved')->whereYear('reviewed_at', now()->year)), 'fa-file-circle-check', 'admin.procurement.dashboard'),
                $this->item('Requested value (open)', (int) round($this->safe(fn () => (float) DB::table('purchase_requests')->whereNotIn('status', ['closed', 'cancelled', 'rejected', 'received'])->sum('estimated_total'))), 'fa-coins', 'admin.procurement.requests.index'),
            ],
            'attention' => [
                $this->item('Suppliers awaiting approval', $this->count('suppliers', fn ($q) => $q->where('status', 'pending')), 'fa-truck', 'admin.procurement.suppliers.index', 'warning'),
            ],
            'links' => [
                ['admin.procurement.requests.index', 'Purchase requests', 'fa-cart-shopping'],
                ['admin.procurement.purchase-orders.index', 'Purchase orders', 'fa-file-invoice'],
                ['admin.procurement.payments.index', 'Supplier payments', 'fa-money-check-dollar'],
                ['admin.procurement.suppliers.index', 'Suppliers', 'fa-truck'],
            ],
        ];
    }

    /** Suppliers who were paid and have not sent their receipt. */
    private static function receiptsAwaited($query)
    {
        return $query->where('status', 'paid')->whereNotNull('supplier_id')->whereNull('payroll_run_id')->whereNull('receipt_recorded_at');
    }

    private function finance(User $user): array
    {
        return [
            'title' => 'Finance',
            'icon' => 'fa-coins',
            'intro' => 'Payments, requisitions and payroll waiting on finance.',
            'hub' => ['admin.finance.reports.budget-vs-actual', 'Open finance reports'],
            'priorities' => [
                $this->item('Approved vouchers to pay', $this->count('payment_vouchers', fn ($q) => $q->where('status', 'approved')), 'fa-money-check-dollar', 'admin.finance.vouchers.index', 'warning'),
                $this->item('Vouchers awaiting approval', $this->count('payment_vouchers', fn ($q) => $q->where('status', 'draft')), 'fa-stamp', 'admin.finance.vouchers.index', 'warning'),
                $this->item('Requisitions awaiting a decision', $this->count('finance_requisitions', fn ($q) => $q->whereIn('status', ['submitted', 'reviewed'])), 'fa-file-invoice-dollar', 'admin.finance.requisitions.index', 'warning'),
                $this->item('Payrolls to check', $this->count('payroll_runs', fn ($q) => $q->where('status', 'submitted')), 'fa-users', 'admin.payroll.index', 'warning'),
            ],
            'stats' => [
                $this->item('Payments made this month', $this->count('payment_vouchers', fn ($q) => $q->where('status', 'paid')->where('paid_at', '>=', now()->startOfMonth())), 'fa-circle-check', 'admin.finance.vouchers.index'),
                $this->item('Paid this month (UGX)', (int) round($this->safe(fn () => (float) DB::table('payment_vouchers')->where('status', 'paid')->where('currency', 'UGX')->where('paid_at', '>=', now()->startOfMonth())->sum('amount'))), 'fa-coins', 'admin.finance.vouchers.index'),
                $this->item('Budget lines', $this->count('budget_lines'), 'fa-scale-unbalanced', 'admin.finance.budget-lines.index'),
                $this->item('Supplier receipts awaited', $this->count('payment_vouchers', self::receiptsAwaited(...)), 'fa-receipt', 'admin.finance.vouchers.index'),
            ],
            'attention' => [
                $this->item('Authorized staff refunds to pay', $this->count('staff_refunds', fn ($q) => $q->where('status', 'authorized')), 'fa-hand-holding-dollar', 'admin.finance.refunds.index', 'warning'),
                $this->item('Approved requisitions without a voucher', $this->count('finance_requisitions', fn ($q) => $q->where('status', 'approved')->whereNotExists(fn ($v) => $v->from('payment_vouchers')->whereColumn('payment_vouchers.finance_requisition_id', 'finance_requisitions.id')->where('payment_vouchers.status', '!=', 'cancelled'))), 'fa-receipt', 'admin.finance.vouchers.index', 'warning'),
                $this->item('Supplier payments without proof of payment', $this->count('payment_vouchers', fn ($q) => self::receiptsAwaited($q)->whereNull('proof_documents')), 'fa-paperclip', 'admin.finance.vouchers.index'),
            ],
            'links' => [
                ['admin.finance.vouchers.index', 'Payment vouchers', 'fa-receipt'],
                ['admin.authorizations.index', 'Authorizations', 'fa-stamp'],
                ['admin.finance.refunds.index', 'Staff refunds', 'fa-hand-holding-dollar'],
                ['admin.finance.requisitions.index', 'Requisitions', 'fa-file-invoice-dollar'],
                ['admin.finance.budget-lines.index', 'Budget lines', 'fa-scale-unbalanced'],
                ['admin.finance.reconciliations.index', 'Reconciliation', 'fa-building-columns'],
                ['admin.payroll.index', 'Payroll', 'fa-users'],
            ],
        ];
    }

    private function assets(User $user): array
    {
        $today = today()->toDateString();

        return [
            'title' => 'Assets & Stores',
            'icon' => 'fa-laptop',
            'intro' => 'Asset register, assignments, maintenance and disposals.',
            'priorities' => [
                $this->item('Assets overdue for return', $this->count('asset_assignments', fn ($q) => $q->whereNull('returned_date')->whereDate('expected_return_date', '<', $today)), 'fa-rotate-left', 'admin.assets.index', 'danger'),
                $this->item('Disposals awaiting approval', $this->count('asset_disposals', fn ($q) => $q->whereNull('approved_at')->whereNull('completed_at')), 'fa-trash-can', 'admin.assets.index', 'warning'),
                $this->item('Open maintenance jobs', $this->count('asset_maintenance', fn ($q) => $q->whereNull('completed_date')), 'fa-screwdriver-wrench', 'admin.assets.index', 'warning'),
                $this->item('Warranties ending in 60 days', $this->count('assets', fn ($q) => $q->whereNotIn('status', ['retired', 'disposed', 'lost'])->whereBetween('warranty_end_date', [$today, today()->addDays(60)->toDateString()])), 'fa-shield', 'admin.assets.index'),
            ],
            'stats' => [
                $this->item('Active assets', $this->count('assets', fn ($q) => $q->whereNotIn('status', ['retired', 'disposed', 'lost'])), 'fa-laptop', 'admin.assets.index'),
                $this->item('Assigned to staff', $this->count('asset_assignments', fn ($q) => $q->whereNull('returned_date')), 'fa-user-tag', 'admin.assets.index'),
            ],
            'attention' => [],
            'links' => [
                ['admin.assets.index', 'Asset register', 'fa-laptop'],
            ],
        ];
    }

    private function mentorship(User $user): array
    {
        return [
            'title' => 'Mentorship & Careers',
            'icon' => 'fa-handshake',
            'intro' => 'Requests and mentor applications first, then matches and sessions.',
            'priorities' => [
                $this->item('Match requests pending', $this->count('mentor_matches', fn ($q) => $q->where('status', 'pending')), 'fa-hourglass-half', 'admin.mentorship.matches.index', 'warning'),
                $this->item('Mentor applications to review', $this->count('mentor_profiles', fn ($q) => $q->where('status', 'pending')), 'fa-user-plus', 'admin.mentorship.mentors.index', 'warning'),
                $this->item('Participants without a mentor', $this->safe(fn () => DB::table('users')->where('user_type', 'participant')->where('status', 'active')->whereNotExists(fn ($q) => $q->from('mentor_matches')->whereColumn('mentor_matches.mentee_user_id', 'users.id')->whereIn('mentor_matches.status', ['active', 'pending']))->count()), 'fa-user-slash', 'admin.mentorship.matches.index'),
                $this->item('Sessions in the next 7 days', $this->count('mentorship_sessions', fn ($q) => $q->whereBetween('scheduled_at', [now(), now()->addDays(7)])->whereNotIn('status', ['cancelled', 'completed'])), 'fa-calendar-check', 'admin.mentorship.matches.index'),
            ],
            'stats' => [
                $this->item('Active matches', $this->count('mentor_matches', fn ($q) => $q->where('status', 'active')), 'fa-handshake', 'admin.mentorship.matches.index'),
                $this->item('Approved mentors', $this->count('mentor_profiles', fn ($q) => $q->where('status', 'approved')), 'fa-chalkboard-user', 'admin.mentorship.mentors.index'),
                $this->item('Sessions this month', $this->count('mentorship_sessions', fn ($q) => $q->whereBetween('scheduled_at', [now()->startOfMonth(), now()->endOfMonth()])), 'fa-calendar-days', 'admin.mentorship.matches.index'),
            ],
            'attention' => [],
            'upcoming' => [
                'title' => 'Upcoming sessions',
                'route' => 'admin.mentorship.matches.index',
                'rows' => $this->rows(fn () => DB::table('mentorship_sessions')
                    ->where('scheduled_at', '>=', now())->whereNotIn('status', ['cancelled', 'completed'])
                    ->orderBy('scheduled_at')->limit(5)->get(['title', 'scheduled_at'])
                    ->map(fn ($r) => [$r->title ?: 'Mentorship session', 'Session', $this->when($r->scheduled_at)])),
            ],
            'links' => [
                ['admin.mentorship.mentors.index', 'Mentors', 'fa-chalkboard-user'],
                ['admin.mentorship.matches.index', 'Matches', 'fa-handshake'],
                ['admin.reports.mentorship-tracking', 'Mentorship tracking', 'fa-chart-line'],
            ],
        ];
    }

    private function jobs(User $user): array
    {
        return [
            'title' => 'Jobs & Placement',
            'icon' => 'fa-briefcase',
            'intro' => 'Applications and approvals waiting on you, then placements.',
            'hub' => ['admin.placement.dashboard', 'Open placement dashboard'],
            'priorities' => [
                $this->item('New applications', $this->count('job_applications', fn ($q) => $q->where('status', 'submitted')), 'fa-inbox', 'admin.jobs.applications.index', 'warning'),
                $this->item('Jobs awaiting review', $this->count('jobs', fn ($q) => $q->whereIn('status', ['pending', 'pending_approval'])->whereNull('deleted_at')), 'fa-stamp', 'admin.jobs.index', 'warning'),
                $this->item('Employers awaiting approval', $this->count('employers', fn ($q) => $q->where('status', 'pending')), 'fa-building-circle-check', 'admin.jobs.employers.index', 'warning'),
                $this->item('Placements this month', $this->count('job_applications', fn ($q) => $q->where('status', 'hired')->where('updated_at', '>=', now()->startOfMonth())), 'fa-user-tie', 'admin.jobs.outcomes.index'),
            ],
            'stats' => [
                $this->item('Published jobs', $this->count('jobs', fn ($q) => $q->where('status', 'published')->whereNull('deleted_at')), 'fa-briefcase', 'admin.jobs.index'),
                $this->item('Applications this month', $this->count('job_applications', fn ($q) => $q->where('created_at', '>=', now()->startOfMonth())), 'fa-file-lines', 'admin.jobs.applications.index'),
                $this->item('Placements (hired)', $this->count('job_applications', fn ($q) => $q->where('status', 'hired')), 'fa-user-tie', 'admin.jobs.outcomes.index'),
                $this->item('Approved employers', $this->count('employers', fn ($q) => $q->where('status', 'approved')), 'fa-building', 'admin.jobs.employers.index'),
            ],
            'attention' => [
                $this->item('Jobs closing in 7 days', $this->count('jobs', fn ($q) => $q->where('status', 'published')->whereNull('deleted_at')->whereBetween('application_deadline', [today()->toDateString(), today()->addDays(7)->toDateString()])), 'fa-clock', 'admin.jobs.index'),
                $this->item('Outcomes to verify', $this->count('participant_outcomes', fn ($q) => $q->where('verification_status', 'submitted')), 'fa-user-check', 'admin.jobs.outcomes.index'),
            ],
            'links' => [
                ['admin.jobs.index', 'Jobs', 'fa-briefcase'],
                ['admin.jobs.applications.index', 'Applications', 'fa-file-lines'],
                ['admin.jobs.employers.index', 'Employers', 'fa-building'],
                ['admin.jobs.outcomes.index', 'Outcomes', 'fa-circle-check'],
                ['admin.reports.jobs-tracking', 'Jobs tracking', 'fa-chart-line'],
            ],
        ];
    }

    private function communications(User $user): array
    {
        return [
            'title' => 'Communications',
            'icon' => 'fa-bullhorn',
            'intro' => 'Content waiting to go out, then events and the website.',
            'hub' => ['admin.communications.dashboard', 'Open communications dashboard'],
            'priorities' => [
                $this->item('Unpublished upcoming events', $this->count('events', fn ($q) => $q->whereNull('deleted_at')->where('is_published', false)->where('starts_at', '>=', now())), 'fa-eye-slash', 'admin.events.index', 'warning'),
                $this->item('Stories cleared for public use', $this->count('success_stories', fn ($q) => $q->where('status', 'approved')->where('consent_obtained', true)->where('consent_scope', 'public')->whereNull('deleted_at')), 'fa-star', 'admin.meal.stories.index'),
                $this->item('Pages with unpublished changes', $this->safe(fn () => DB::table('cms_pages')->where(fn ($q) => $q->whereNull('published_at')->orWhereColumn('updated_at', '>', 'published_at'))->count()), 'fa-pen-to-square', 'admin.cms.index', 'warning'),
                $this->item('Events in the next 7 days', $this->count('events', fn ($q) => $q->whereNull('deleted_at')->whereBetween('starts_at', [now(), now()->addDays(7)])), 'fa-calendar-day', 'admin.events.index'),
            ],
            'stats' => [
                $this->item('Upcoming events', $this->count('events', fn ($q) => $q->whereNull('deleted_at')->where('starts_at', '>=', now())), 'fa-calendar-days', 'admin.events.index'),
                $this->item('Registrations this month', $this->count('event_registrations', fn ($q) => $q->where('created_at', '>=', now()->startOfMonth())), 'fa-ticket', 'admin.events.people'),
                $this->item('Website pages', $this->count('cms_pages'), 'fa-file-lines', 'admin.cms.index'),
            ],
            'attention' => [],
            'upcoming' => [
                'title' => 'Upcoming events',
                'route' => 'admin.events.index',
                'rows' => $this->rows(fn () => DB::table('events')->whereNull('deleted_at')->where('starts_at', '>=', now())
                    ->orderBy('starts_at')->limit(5)->get(['title', 'venue', 'delivery_mode', 'starts_at'])
                    ->map(fn ($r) => [$r->title, $r->venue ?: ucfirst((string) $r->delivery_mode), $this->when($r->starts_at)])),
            ],
            'links' => [
                ['admin.cms.index', 'Website content', 'fa-globe'],
                ['admin.events.index', 'Events', 'fa-calendar-days'],
                ['admin.events.calendar', 'Events calendar', 'fa-calendar'],
                ['admin.meal.stories.index', 'Success stories', 'fa-star'],
            ],
        ];
    }

    /** Safeguarding Officer: counts only, never what a concern says. */
    private function safeguarding(User $user): array
    {
        $open = fn ($q) => $q->where('status', '!=', 'closed');

        return [
            'title' => 'Safeguarding',
            'icon' => 'fa-shield-heart',
            'intro' => 'New concerns and urgent cases first, then reviews that are due.',
            'hub' => \App\Support\SafeguardingAccess::handles($user) ? ['admin.safeguarding.dashboard', 'Open safeguarding dashboard'] : null,
            'priorities' => [
                $this->item('New concerns to assess', $this->count('safeguarding_cases', fn ($q) => $q->where('status', 'reported')), 'fa-inbox', 'admin.safeguarding.cases.index', 'danger'),
                $this->item('High or critical, open', $this->count('safeguarding_cases', fn ($q) => $open($q)->whereIn('risk_level', ['High', 'Critical'])), 'fa-triangle-exclamation', 'admin.safeguarding.cases.index', 'danger'),
                $this->item('Reviews due', $this->count('safeguarding_cases', fn ($q) => $open($q)->whereDate('next_review_date', '<=', today())), 'fa-calendar-check', 'admin.safeguarding.cases.index', 'warning'),
                $this->item('Cases assigned to me', $this->count('safeguarding_cases', fn ($q) => $open($q)->where('handler_user_id', $user->id)), 'fa-user-shield', 'admin.safeguarding.cases.index'),
            ],
            'stats' => [
                $this->item('Open cases', $this->count('safeguarding_cases', $open), 'fa-folder-open', 'admin.safeguarding.cases.index'),
                $this->item('Reported this year', $this->count('safeguarding_cases', fn ($q) => $q->where('created_at', '>=', now()->startOfYear())), 'fa-chart-column', 'admin.safeguarding.dashboard'),
            ],
            'attention' => [],
            'links' => [
                ['admin.safeguarding.cases.index', 'Cases', 'fa-folder-open'],
                ['admin.safeguarding.report', 'Report a concern', 'fa-plus'],
                ['admin.hr.policies.index', 'Policies', 'fa-scale-balanced'],
            ],
        ];
    }

    /** Office assistants (cleaners): today's checklist, rooms and supplies. */
    private function officeCare(User $user): array
    {
        $today = today();
        $tasks = $this->safe(fn () => \App\Models\CleaningTask::active()->where(fn ($q) => $q->whereNull('assigned_user_id')->orWhere('assigned_user_id', $user->id))->get()->filter(fn ($t) => $t->isDueOn($today)), collect());
        $done = $tasks->isEmpty() ? 0 : $this->count('cleaning_checks', fn ($q) => $q->whereIn('cleaning_task_id', $tasks->pluck('id'))->whereDate('check_date', $today));

        return [
            'title' => 'Office care',
            'icon' => 'fa-broom',
            'intro' => 'Your cleaning list for today, then the rooms to set up.',
            'hub' => ['admin.office-care.index', 'Open today\'s checklist'],
            'priorities' => [
                $this->item('Cleaning jobs left today', max(0, $tasks->count() - $done), 'fa-broom', 'admin.office-care.index', 'warning'),
                $this->item('Rooms booked today', $this->count('room_bookings', fn ($q) => $q->whereNull('cancelled_at')->whereDate('starts_at', $today)), 'fa-door-open', 'admin.office-care.index'),
                $this->item('Supplies running low', (int) $this->safe(fn () => \App\Models\StockItem::low()->whereIn('category', \App\Http\Controllers\Admin\OfficeCareController::SUPPLY_CATEGORIES)->count()), 'fa-pump-soap', 'admin.office-care.index', 'danger'),
                $this->item('Visitors expected today', $this->count('administration_entries', fn ($q) => $q->where('register', 'visitors')->whereIn('status', ['Expected', 'Signed in'])->whereDate('entry_date', $today)), 'fa-address-card'),
            ],
            'stats' => [],
            'attention' => [],
            'links' => [
                ['admin.office-care.index', 'Today\'s checklist', 'fa-list-check'],
                ['admin.rooms.index', 'Room bookings', 'fa-calendar-plus'],
            ],
        ];
    }

    /** IT lead and IT assistants: the support queue. */
    private function it(User $user): array
    {
        $open = fn ($q) => $q->where('status', '!=', 'resolved');

        return [
            'title' => 'IT Support',
            'icon' => 'fa-headset',
            'intro' => 'Tickets nobody has picked up and urgent problems first, then your own queue.',
            'hub' => ['it-support.tickets.index', 'Open the support queue'],
            'priorities' => [
                $this->item('Unassigned tickets', $this->count('it_support_tickets', fn ($q) => $open($q)->whereNull('assignee_id')), 'fa-inbox', 'it-support.tickets.index', 'danger'),
                $this->item('Urgent or high priority', $this->count('it_support_tickets', fn ($q) => $open($q)->whereIn('priority', ['urgent', 'high'])), 'fa-fire', 'it-support.tickets.index', 'danger'),
                $this->item('Assigned to me', $this->count('it_support_tickets', fn ($q) => $open($q)->where('assignee_id', $user->id)), 'fa-user-gear', 'it-support.tickets.index', 'warning'),
                $this->item('Open for more than 3 days', $this->count('it_support_tickets', fn ($q) => $open($q)->where('created_at', '<', now()->subDays(3))), 'fa-hourglass-end', 'it-support.tickets.index', 'warning'),
            ],
            'stats' => [
                $this->item('Open tickets', $this->count('it_support_tickets', $open), 'fa-ticket', 'it-support.tickets.index'),
                $this->item('In progress', $this->count('it_support_tickets', fn ($q) => $q->where('status', 'in_progress')), 'fa-spinner', 'it-support.tickets.index'),
                $this->item('Waiting on the requester', $this->count('it_support_tickets', fn ($q) => $q->where('status', 'awaiting_requester')), 'fa-reply', 'it-support.tickets.index'),
                $this->item('Resolved this week', $this->count('it_support_tickets', fn ($q) => $q->where('status', 'resolved')->where('status_updated_at', '>=', now()->startOfWeek())), 'fa-circle-check', 'it-support.tickets.index'),
            ],
            'attention' => [],
            'links' => [
                ['it-support.tickets.index', 'Support queue', 'fa-headset'],
                ['admin.assets.index', 'Assets', 'fa-laptop'],
            ],
        ];
    }

    private function library(User $user): array
    {
        return [
            'title' => 'Library',
            'icon' => 'fa-book',
            'intro' => 'Library resources and download requests.',
            'priorities' => [
                $this->item('Download requests to decide', $this->count('library_download_requests', fn ($q) => $q->where('status', 'pending')), 'fa-inbox', 'admin.library.requests.index', 'warning'),
            ],
            'stats' => [
                $this->item('Active resources', $this->count('library_resources', fn ($q) => $q->where('is_active', true)->whereNull('deleted_at')), 'fa-book', 'admin.library.index'),
                $this->item('Downloads', (int) $this->safe(fn () => (int) DB::table('library_resources')->sum('downloads_count')), 'fa-download', 'admin.library.index'),
                $this->item('Views', (int) $this->safe(fn () => (int) DB::table('library_resources')->sum('views_count')), 'fa-eye', 'admin.library.index'),
            ],
            'attention' => [],
            'links' => [
                ['admin.library.index', 'Library resources', 'fa-book'],
                ['admin.library.requests.index', 'Download requests', 'fa-inbox'],
            ],
        ];
    }

    private function teaching(User $user): array
    {
        $courseIds = $this->safe(fn () => DB::table('course_instructors')->where('user_id', $user->id)->pluck('course_id')->all(), []);

        return [
            'title' => 'Teaching',
            'icon' => 'fa-chalkboard-user',
            'intro' => 'Work to mark and today\'s classes first, then your learners.',
            'hub' => ['admin.my-courses', 'Open My Courses'],
            'priorities' => [
                $this->item('Submissions to mark', $courseIds ? $this->safe(fn () => DB::table('assessment_attempts')->join('assessments', 'assessments.id', '=', 'assessment_attempts.assessment_id')->whereIn('assessments.course_id', $courseIds)->where('assessment_attempts.status', 'submitted')->count()) : 0, 'fa-pen-to-square', 'admin.elearning.assignments.index', 'warning'),
                $this->item('Extension requests to decide', $courseIds ? $this->safe(fn () => DB::table('assignment_extension_requests')->join('assessments', 'assessments.id', '=', 'assignment_extension_requests.assessment_id')->whereIn('assessments.course_id', $courseIds)->where('assignment_extension_requests.status', 'pending')->count()) : 0, 'fa-clock-rotate-left', 'admin.elearning.assignments.index', 'warning'),
                $this->item('Classes today', $courseIds ? $this->count('course_time_slots', fn ($q) => $q->whereIn('course_id', $courseIds)->whereBetween('starts_at', [now()->startOfDay()->utc(), now()->endOfDay()->utc()])->where(fn ($w) => $w->whereNull('status')->orWhere('status', '!=', 'cancelled'))) : 0, 'fa-chalkboard', 'admin.elearning.timetable.index'),
                $this->item('Learners not started', $courseIds ? $this->count('enrolments', fn ($q) => $q->whereIn('course_id', $courseIds)->where('status', 'enrolled')->where(fn ($w) => $w->whereNull('progress_percent')->orWhere('progress_percent', 0))) : 0, 'fa-user-clock', 'admin.my-courses'),
            ],
            'stats' => [
                $this->item('My courses', count($courseIds), 'fa-graduation-cap', 'admin.my-courses'),
                $this->item('Active learners', $courseIds ? $this->count('enrolments', fn ($q) => $q->whereIn('course_id', $courseIds)->whereIn('status', ['enrolled', 'in_progress'])) : 0, 'fa-user-graduate', 'admin.my-courses'),
                $this->item('Completed learners', $courseIds ? $this->count('enrolments', fn ($q) => $q->whereIn('course_id', $courseIds)->where('status', 'completed')) : 0, 'fa-circle-check', 'admin.my-courses'),
            ],
            'attention' => [],
            'upcoming' => [
                'title' => 'My next classes',
                'route' => 'admin.elearning.timetable.index',
                'rows' => $courseIds ? $this->rows(fn () => DB::table('course_time_slots')->join('courses', 'courses.id', '=', 'course_time_slots.course_id')
                    ->whereIn('course_time_slots.course_id', $courseIds)->where('course_time_slots.starts_at', '>=', now()->utc())
                    ->where(fn ($w) => $w->whereNull('course_time_slots.status')->orWhere('course_time_slots.status', '!=', 'cancelled'))
                    ->orderBy('course_time_slots.starts_at')->limit(5)
                    ->get(['courses.title as course', 'course_time_slots.title', 'course_time_slots.venue', 'course_time_slots.starts_at'])
                    ->map(fn ($r) => [$r->title ?: $r->course, $r->venue ?: $r->course, $this->when(\Illuminate\Support\Carbon::parse($r->starts_at, 'UTC')->setTimezone(config('app.timezone')))])) : [],
            ],
            'links' => [
                ['admin.my-courses', 'My courses', 'fa-chalkboard-user'],
                ['admin.elearning.assignments.index', 'Assignments', 'fa-file-pen'],
                ['admin.elearning.timetable.index', 'Timetable', 'fa-calendar-week'],
                ['calendar.index', 'Calendar', 'fa-calendar-days'],
            ],
        ];
    }

    /* ----------------------------------------------------------------- helpers */

    private function item(string $label, int|float $value, string $icon, ?string $route = null, string $tone = 'default'): array
    {
        return ['label' => $label, 'value' => (int) $value, 'icon' => $icon, 'url' => $this->url($route), 'tone' => $tone];
    }

    private function url(?string $route): ?string
    {
        return $route && Route::has($route) ? route($route) : null;
    }

    /**
     * Priorities keep all four cards (a zero shows as "all clear"); the attention list drops
     * zeros and is sorted most urgent first; links whose route does not exist are dropped.
     */
    private function clean(array $workspace): array
    {
        if (isset($workspace['priorities'])) {
            $workspace['priorities'] = array_map(
                fn ($i) => $i['value'] > 0 ? $i : ['tone' => 'success'] + $i,
                array_values($workspace['priorities'])
            );
        }
        if (isset($workspace['attention'])) {
            $workspace['attention'] = $this->byUrgency(array_filter($workspace['attention'], fn ($i) => $i['value'] > 0));
        }
        if (isset($workspace['items'])) {
            $workspace['items'] = $this->byUrgency(array_filter($workspace['items'], fn ($i) => $i['value'] > 0));
        }
        if (isset($workspace['links'])) {
            $workspace['links'] = array_values(array_filter(array_map(
                fn ($l) => ($url = $this->url($l[0])) ? ['url' => $url, 'label' => $l[1], 'icon' => $l[2]] : null,
                $workspace['links']
            )));
        }
        if (isset($workspace['hub'])) {
            $workspace['hub'] = ($url = $this->url($workspace['hub'][0])) ? ['url' => $url, 'label' => $workspace['hub'][1]] : null;
        }
        if (isset($workspace['upcoming']['route'])) {
            $workspace['upcoming']['url'] = $this->url($workspace['upcoming']['route']);
        }

        return $workspace;
    }

    /** Most urgent first (danger, warning, other), then the biggest number. Stable otherwise. */
    private function byUrgency(array $items): array
    {
        $items = array_values($items);
        $order = array_keys($items);
        usort($order, fn ($a, $b) => [self::TONE_WEIGHT[$items[$a]['tone']] ?? 2, -$items[$a]['value'], $a]
            <=> [self::TONE_WEIGHT[$items[$b]['tone']] ?? 2, -$items[$b]['value'], $b]);

        return array_map(fn ($i) => $items[$i], $order);
    }

    private function count(string $table, ?callable $scope = null): int
    {
        return (int) $this->safe(function () use ($table, $scope) {
            if (! Schema::hasTable($table)) {
                return 0;
            }
            $query = DB::table($table);
            if ($scope) {
                $scope($query);
            }

            return $query->count();
        });
    }

    private function rows(callable $fetch): array
    {
        return $this->safe(fn () => collect($fetch())->values()->all(), []);
    }

    private function when($value, bool $withTime = true): string
    {
        try {
            return \Illuminate\Support\Carbon::parse($value)->format($withTime ? 'D d M, H:i' : 'D d M Y');
        } catch (Throwable) {
            return '';
        }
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
