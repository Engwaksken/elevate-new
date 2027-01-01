@php
    use Illuminate\Support\Facades\Route;

    $sidebarUser = auth()->user();

    $sidebarName = $sidebarUser?->name
        ?: trim(($sidebarUser?->first_name ?? '') . ' ' . ($sidebarUser?->last_name ?? ''))
        ?: 'Administrator';

    $sidebarEmail = $sidebarUser?->email ?? '';
    $sidebarInitial = strtoupper(mb_substr(trim($sidebarName), 0, 1));

    $isSuperAdmin = $sidebarUser
        && method_exists($sidebarUser, 'isSuperAdmin')
        && $sidebarUser->isSuperAdmin();

    $isInstructor = $sidebarUser
        && ! $isSuperAdmin
        && method_exists($sidebarUser, 'hasAnyRole')
        && $sidebarUser->hasAnyRole(['instructor', 'trainer']);

    $brandSettings = app(\App\Services\SettingsService::class);
    $brandLogoPath = $brandSettings->get('branding.logo_path');

    $brandLogoUrl = $brandLogoPath && Route::has('branding.asset')
        ? route('branding.asset', [
            'type' => 'logo',
            'v' => md5((string) $brandLogoPath),
        ])
        : null;

    // HR self-service badges: policies to acknowledge and interviews still to score.
    $hrPolicyPending = 0;
    $hrPanelPending = 0;
    $hrHasPanels = false;
    if ($sidebarUser && \Illuminate\Support\Facades\Schema::hasTable('hr_policy_assignments')) {
        try {
            $hrPolicyPending = \App\Models\HrPolicyAssignment::where('user_id', $sidebarUser->id)->whereNull('acknowledged_at')
                ->whereHas('policy', fn ($q) => $q->where('is_active', true)->where('requires_acknowledgement', true))->count();
            $hrPanelPending = \App\Models\RecruitmentInterviewPanelist::where('user_id', $sidebarUser->id)->whereNull('submitted_at')
                ->whereHas('interview', fn ($q) => $q->where('status', 'scheduled'))->count();
            $hrHasPanels = $hrPanelPending > 0 || \App\Models\RecruitmentInterviewPanelist::where('user_id', $sidebarUser->id)->exists();
        } catch (\Throwable) {
        }
    }

    // Changes to approved plans waiting for this person's decision.
    $planChangesPending = 0;
    $planningWorkplans = \App\Support\PlanningAccess::opensWorkplans($sidebarUser);
    if ($planningWorkplans) {
        try {
            $planChangeService = app(\App\Services\Planning\PlanChangeService::class);
            $planChangesPending = $planChangeService->planChanges()->where('status', 'pending')->limit(100)->get()->filter(fn ($change) => $planChangeService->canDecide($sidebarUser, $change))->count();
        } catch (\Throwable) {
        }
    }

    // Weekly reports waiting for this person's review.
    $weeklyReady = \App\Services\WeeklyReportService::ready();
    $weeklyPending = 0;
    if ($sidebarUser && $weeklyReady) {
        try {
            $weeklyPending = \App\Models\WeeklyReport::where('status', 'submitted')->whereIn('user_id', app(\App\Services\WeeklyReportService::class)->reviewedUserIds($sidebarUser))->count();
        } catch (\Throwable) {
        }
    }

    // E-signatures waiting for this person's signature.
    $signaturePending = 0;
    if ($sidebarUser && \Illuminate\Support\Facades\Schema::hasTable('signature_requests')) {
        try {
            $signaturePending = \App\Models\SignatureRequest::awaiting($sidebarUser->id)->count();
        } catch (\Throwable) {
        }
    }

    // Pending appointment requests addressed to this instructor (sidebar badge).
    $appointmentPending = 0;
    if ($sidebarUser && ($isInstructor || $isSuperAdmin) && Route::has('instructor.appointments.index')) {
        try {
            $appointmentPending = \App\Models\InstructorAppointment::query()
                ->where('instructor_user_id', $sidebarUser->id)
                ->where('status', \App\Models\InstructorAppointment::PENDING)
                ->count();
        } catch (\Throwable) {
            $appointmentPending = 0;
        }
    }

    $routeExists = static fn (?string $name): bool =>
        filled($name) && Route::has($name);

    $userHasAnyRole = static function (array $roles) use ($sidebarUser, $isSuperAdmin): bool {
        if (! $sidebarUser || $roles === [] || $isSuperAdmin) {
            return true;
        }

        return method_exists($sidebarUser, 'hasAnyRole')
            && $sidebarUser->hasAnyRole($roles);
    };

    $userHasAnyPermission = static function (array $permissions) use ($sidebarUser, $isSuperAdmin): bool {
        if (! $sidebarUser || ! $sidebarUser->isActive()) {
            return false;
        }

        if ($isSuperAdmin || $permissions === []) {
            return true;
        }

        try {
            if (method_exists($sidebarUser, 'hasAnyPermission')) {
                return $sidebarUser->hasAnyPermission($permissions);
            }

            foreach ($permissions as $permission) {
                if ($sidebarUser->can($permission)) {
                    return true;
                }
            }
        } catch (\Throwable) {
            return false;
        }

        return false;
    };

    $canAccess = static function (array $item) use (
        $sidebarUser,
        $isSuperAdmin,
        $userHasAnyRole,
        $userHasAnyPermission
    ): bool {
        if (! $sidebarUser || ! $sidebarUser->isActive()) {
            return false;
        }

        // Items can carry their own precomputed rule (e.g. "supervises staff").
        if (array_key_exists('visible', $item) && ! $item['visible']) {
            return false;
        }

        if ($isSuperAdmin) {
            return true;
        }

        $roles = array_values(array_filter($item['roles'] ?? []));
        $excludeRoles = array_values(array_filter($item['exclude_roles'] ?? []));
        $permissions = array_values(array_filter($item['permissions'] ?? []));

        if (
            $excludeRoles !== []
            && ! $isSuperAdmin
            && method_exists($sidebarUser, 'hasAnyRole')
            && $sidebarUser->hasAnyRole($excludeRoles)
        ) {
            return false;
        }

        if ($roles !== [] && ! $userHasAnyRole($roles)) {
            return false;
        }

        return $userHasAnyPermission($permissions);
    };

    /*
     * Navigation groups, organised by what people come to do:
     *   Home          - dashboard, calendar, chat (everyone)
     *   My Work       - personal self-service every staff member uses (open by default)
     *   Approvals     - queues people act on for others
     *   then one group per area of the organisation, and System Administration last.
     * 'keywords' feed the "Find a page" box, so people can search by the words they use.
     */
    // Only people who supervise staff set KPIs, and only for those staff.
    $staffKpisVisible = false;
    try {
        $staffKpisVisible = $sidebarUser && app(\App\Services\StaffKpiService::class)->canManageStaffTargets($sidebarUser);
    } catch (\Throwable $e) {
        report($e);
    }

    // Exit clearances waiting for this user (their turn) and complaints they handle.
    $exitClearancesPending = 0;
    $exitClearancesVisible = false;
    $complaintRecipients = [];
    $complaintsOpen = 0;
    try {
        if ($sidebarUser && \Illuminate\Support\Facades\Schema::hasColumn('exit_clearances', 'position')) {
            $myClearances = \App\Models\ExitClearance::with('staffExit.clearances')->where('responsible_user_id', $sidebarUser->id)
                ->whereHas('staffExit', fn ($q) => $q->where('status', '!=', 'completed'))->get();
            $exitClearancesVisible = $myClearances->isNotEmpty() || \App\Models\ExitClearance::where('cleared_by', $sidebarUser->id)->exists();
            $exitClearancesPending = $myClearances->filter(fn ($c) => $c->status !== 'cleared' && $c->staffExit?->currentClearance()?->id === $c->id)->count();
        }
        if ($sidebarUser && \Illuminate\Support\Facades\Schema::hasTable('staff_complaints')) {
            $complaintRecipients = \App\Support\ComplaintAccess::recipientsFor($sidebarUser);
            $complaintsOpen = $complaintRecipients ? \App\Models\StaffComplaint::whereIn('recipient', $complaintRecipients)->where('status', 'submitted')->count() : 0;
        }
    } catch (\Throwable $e) {
        report($e);
    }

    // Hidden until its tables are migrated.
    $operationsReady = \Illuminate\Support\Facades\Schema::hasTable('operations_records');

    $myWorkItems = [
        ['route' => 'staff.tasks.index', 'label' => 'My Tasks', 'icon' => 'fa-list-check', 'permissions' => [], 'active' => ['staff.tasks.*'], 'keywords' => 'to do work assignments'],
        ['route' => $weeklyPending ? 'staff.weekly.team' : 'staff.weekly.index', 'label' => 'Weekly Report', 'icon' => 'fa-calendar-week', 'permissions' => [], 'active' => ['staff.weekly.*'], 'visible' => $weeklyReady, 'badge' => $weeklyPending, 'keywords' => 'weekly work plan report achievements evidence hours review'],
        ['route' => 'staff.kpis.index', 'label' => 'My KPIs', 'icon' => 'fa-bullseye', 'permissions' => [], 'active' => ['staff.kpis.index'], 'keywords' => 'targets indicators contract'],
        ['route' => 'staff.kpis.staff.index', 'label' => 'Staff KPIs', 'icon' => 'fa-users-viewfinder', 'permissions' => [], 'active' => ['staff.kpis.staff.*'], 'visible' => $staffKpisVisible, 'keywords' => 'set team kpis targets supervisor'],
        ['route' => 'staff.kpis.executive', 'label' => 'Executive Director KPIs', 'icon' => 'fa-user-lock', 'permissions' => [], 'active' => ['staff.kpis.executive'], 'visible' => \App\Support\ExecutiveKpis::isChair($sidebarUser), 'keywords' => 'board chair approve executive director kpis'],
        ['route' => 'staff.org-chart', 'label' => 'Org Chart', 'icon' => 'fa-sitemap', 'permissions' => [], 'active' => ['staff.org-chart'], 'keywords' => 'org chart organogram structure reporting lines supervisor team'],
        ['route' => 'staff.performance.index', 'label' => 'My Appraisals', 'icon' => 'fa-clipboard-check', 'permissions' => [], 'active' => ['staff.performance.*', 'staff.appraisals.*'], 'keywords' => 'performance review evaluation kra'],
        ['route' => 'staff.interviews.index', 'label' => 'My Interview Panels', 'icon' => 'fa-user-tie', 'permissions' => [], 'active' => ['staff.interviews.*'], 'badge' => $hrPanelPending, 'visible' => $hrHasPanels, 'keywords' => 'recruitment score candidates'],
        ['route' => 'staff.signatures.index', 'label' => 'E-Signatures', 'icon' => 'fa-file-signature', 'permissions' => [], 'active' => ['staff.signatures.*'], 'badge' => $signaturePending, 'keywords' => 'sign signature approve review pdf document adobe acrobat docusign'],
        ['route' => 'admin.operations.index', 'label' => 'Operations', 'icon' => 'fa-gears', 'permissions' => [], 'active' => ['admin.operations.*'], 'visible' => $operationsReady, 'keywords' => 'administration request facilities repair maintenance travel utilities security logistics compliance obligation permit calendar board'],
        ['route' => 'admin.meetings.index', 'label' => 'Staff Meetings', 'icon' => 'fa-people-group', 'permissions' => [], 'active' => ['admin.meetings.*'], 'visible' => $operationsReady, 'keywords' => 'meeting minutes agenda attendance action points'],
        ['route' => 'admin.rooms.index', 'label' => 'Book a Room', 'icon' => 'fa-calendar-plus', 'permissions' => [], 'active' => ['admin.rooms.*'], 'visible' => \App\Models\RoomBooking::ready() && $sidebarUser && ! \App\Support\OperationsAccess::boardOnly($sidebarUser), 'keywords' => 'meeting room boardroom booking reserve venue'],
        ['route' => 'staff.documents.index', 'label' => 'Document Libraries', 'icon' => 'fa-folder-tree', 'permissions' => [], 'active' => ['staff.documents.*'], 'keywords' => 'files sharepoint folders department shared'],
        ['route' => 'staff.exit-clearances.index', 'label' => 'Exit Clearances', 'icon' => 'fa-door-open', 'permissions' => [], 'active' => ['staff.exit-clearances.*'],
            'badge' => $exitClearancesPending, 'visible' => $exitClearancesVisible, 'keywords' => 'leaving staff sign department clearance'],
        // MEAL staff find Success Stories under Monitoring & Evaluation; everyone else records stories from here.
        ['route' => 'admin.meal.stories.index', 'label' => 'Success Stories', 'icon' => 'fa-star', 'permissions' => [], 'active' => ['admin.meal.stories.*'],
            'visible' => ! \App\Support\MealAccess::canView($sidebarUser), 'keywords' => 'stories of change testimonials case studies impact participant'],
    ];

    // Quotation evaluations waiting for this person's scores.
    $evaluationsPending = $sidebarUser && \Illuminate\Support\Facades\Schema::hasTable('procurement_evaluators')
        ? \App\Models\ProcurementEvaluator::where('user_id', $sidebarUser->id)
            ->where(fn ($q) => $q->where(fn ($o) => $o->whereNull('submitted_at')->whereHas('evaluation', fn ($e) => $e->where('status', 'open')))
                ->orWhere(fn ($o) => $o->whereNotNull('submitted_at')->whereNull('signed_at')))->count()
        : 0;

    $authorizationsPending = 0;
    if ($sidebarUser && \App\Support\FinanceRoles::isTeam($sidebarUser)) {
        try {
            $authorizationsPending = app(\App\Services\Finance\AuthorizationQueue::class)->counts($sidebarUser)['mine'];
        } catch (\Throwable) {
        }
    }

    $selfServiceItems = [
        ['route' => 'hr.leave.index', 'label' => 'My Leave', 'icon' => 'fa-umbrella-beach', 'permissions' => [], 'active' => ['hr.leave.*'], 'keywords' => 'holiday time off annual sick absence'],
        ['route' => 'hr.leave-calendar', 'label' => 'Leave Calendar', 'icon' => 'fa-calendar-week', 'permissions' => [], 'active' => ['hr.leave-calendar'],
            'visible' => $sidebarUser && ! \App\Support\OperationsAccess::boardOnly($sidebarUser), 'keywords' => 'who is away on leave approved time off absence'],
        ['route' => 'staff.hr.index', 'label' => 'My HR', 'icon' => 'fa-file-shield', 'permissions' => [], 'active' => ['staff.hr.*'], 'badge' => $hrPolicyPending, 'keywords' => 'policies acknowledge my documents national id certificates upload'],
        ['route' => 'staff.purchase-requests.index', 'label' => 'My Purchase Requests', 'icon' => 'fa-cart-plus', 'permissions' => [], 'active' => ['staff.purchase-requests.*'], 'keywords' => 'procurement buy requisition order'],
        ['route' => 'staff.requisitions.index', 'label' => 'My Requisitions', 'icon' => 'fa-money-check-dollar', 'permissions' => [], 'active' => ['staff.requisitions.*'], 'keywords' => 'finance cash advance reimbursement payment request money'],
        ['route' => 'staff.refunds.index', 'label' => 'My Refunds', 'icon' => 'fa-receipt', 'permissions' => [], 'active' => ['staff.refunds.*'], 'keywords' => 'refund reimbursement claim receipts expenses money spent'],
        ['route' => 'staff.attendance.index', 'label' => 'My Attendance', 'icon' => 'fa-clock', 'permissions' => [], 'active' => ['staff.attendance.*'], 'keywords' => 'biometric clock in out hours late absent'],
        ['route' => 'staff.concept-notes.index', 'label' => 'My Concept Notes', 'icon' => 'fa-file-lines', 'permissions' => [], 'active' => ['staff.concept-notes.*'], 'keywords' => 'concept note proposal activity plan budget'],
        ['route' => 'staff.evaluations.index', 'label' => 'My Evaluations', 'icon' => 'fa-scale-balanced', 'permissions' => [], 'active' => ['staff.evaluations.*'], 'badge' => $evaluationsPending, 'keywords' => 'quotation evaluation committee score procurement'],
        ['route' => 'admin.safeguarding.report', 'label' => 'Report a Safeguarding Concern', 'icon' => 'fa-shield-heart', 'permissions' => [], 'active' => ['admin.safeguarding.report'],
            'visible' => \App\Support\SafeguardingAccess::ready() && \App\Support\SafeguardingAccess::reports($sidebarUser) && ! \App\Support\OperationsAccess::boardOnly($sidebarUser), 'keywords' => 'safeguarding abuse child protection harassment exploitation concern psea'],
        ['route' => 'staff.complaints.index', 'label' => 'My Complaints', 'icon' => 'fa-comment-dots', 'permissions' => [], 'active' => ['staff.complaints.index'], 'keywords' => 'grievance complaint concern hr executive director report'],
        ['route' => 'staff.support.index', 'label' => 'Help & Support', 'icon' => 'fa-life-ring', 'permissions' => [], 'active' => ['staff.support.*'], 'keywords' => 'it ticket laptop problem request helpdesk'],
    ];

    $accountGroup = [
        'label' => 'Account',
        'colour' => 'overview',
        'items' => [
            ['route' => 'admin.profile.edit', 'label' => 'My Profile', 'icon' => 'fa-user', 'permissions' => [], 'keywords' => 'password account settings'],
        ],
    ];

    $navGroups = [
        [
            'label' => 'Overview',
            'colour' => 'overview',
            'section' => 'Workspace',
            'items' => [
                ['route' => 'admin.dashboard', 'label' => 'Dashboard', 'icon' => 'fa-gauge-high', 'permissions' => [], 'active' => \App\Support\DashboardAreas::routes(), 'keywords' => 'home overview procurement finance meal learning projects executive'],
                ['route' => 'calendar.index', 'label' => 'Calendar', 'icon' => 'fa-calendar-days', 'permissions' => [], 'keywords' => 'schedule meetings'],
                ['route' => 'admin.chat.index', 'label' => 'Chat', 'icon' => 'fa-comments', 'permissions' => [], 'active' => ['admin.chat.*'], 'keywords' => 'messages colleagues'],
            ],
        ],
        [
            'label' => 'My Work',
            'colour' => 'people',
            'section' => 'Workspace',
            'open' => true,
            'items' => $myWorkItems,
        ],
        [
            'label' => 'Planning & Performance',
            'colour' => 'meal',
            'section' => 'Workspace',
            'items' => [
                ['route' => 'admin.planning.strategy.index', 'label' => 'Strategic Plan', 'icon' => 'fa-compass', 'permissions' => [], 'active' => ['admin.planning.strategy.*'],
                    'visible' => \App\Support\PlanningAccess::opens($sidebarUser), 'keywords' => 'strategy goals objectives outcomes indicators targets framework 2027'],
                ['route' => 'admin.planning.workplans.index', 'label' => 'Work Plans', 'icon' => 'fa-list-check', 'permissions' => [], 'active' => ['admin.planning.workplans.*'],
                    'visible' => $planningWorkplans, 'keywords' => 'organizational departmental annual work plan deliverables'],
                ['route' => 'admin.planning.actions.index', 'label' => 'Action Tracker', 'icon' => 'fa-clipboard-list', 'permissions' => [], 'active' => ['admin.planning.actions.*'],
                    'visible' => \App\Support\PlanningAccess::opens($sidebarUser) && ! \App\Support\OperationsAccess::boardOnly($sidebarUser), 'keywords' => 'management decisions follow up actions'],
                ['route' => 'admin.planning.changes.index', 'label' => 'Plan Changes', 'icon' => 'fa-code-compare', 'permissions' => [], 'active' => ['admin.planning.changes.*'],
                    'visible' => $planningWorkplans, 'badge' => $planChangesPending, 'keywords' => 'change request approve history'],
                ['route' => 'admin.planning.funding.index', 'label' => 'Fundraising', 'icon' => 'fa-seedling', 'permissions' => [], 'active' => ['admin.planning.funding.*'],
                    'visible' => \App\Support\FundingAccess::opens($sidebarUser), 'keywords' => 'donors grants proposals pipeline funding opportunities'],
                ['route' => 'admin.planning.income.index', 'label' => 'Income', 'icon' => 'fa-coins', 'permissions' => [], 'active' => ['admin.planning.income.*'],
                    'visible' => \App\Support\FundingAccess::sees($sidebarUser), 'keywords' => 'money received expected instalments income target'],
                ['route' => 'admin.operations.board', 'label' => 'Board Dashboard', 'icon' => 'fa-landmark', 'permissions' => ['operations.board'], 'active' => ['admin.operations.board'],
                    'keywords' => 'board performance quarterly snapshot'],
            ],
        ],
        [
            'label' => 'Self-Service',
            'colour' => 'people',
            'section' => 'Workspace',
            'items' => $selfServiceItems,
        ],
        [
            'label' => 'Approvals & Queues',
            'colour' => 'delivery',
            'section' => 'Workspace',
            'items' => [
                ['route' => 'admin.hr.leave.index', 'label' => 'Leave Approvals', 'icon' => 'fa-calendar-minus', 'permissions' => [],
                    // Supervisors (own team), HR and administrators only.
                    'visible' => \App\Support\LeaveApprovalAccess::canAccess($sidebarUser), 'keywords' => 'approve team leave requests'],
                ['route' => 'admin.authorizations.index', 'label' => 'Authorizations', 'icon' => 'fa-stamp', 'permissions' => [], 'active' => ['admin.authorizations.*'],
                    // Accountant, Head of Finance and Executive Director; administrators can look.
                    'visible' => \App\Support\FinanceRoles::isTeam($sidebarUser) || $isSuperAdmin, 'badge' => $authorizationsPending, 'keywords' => 'executive director authorize approve refund procurement concept note'],
                ['route' => 'admin.office-care.index', 'label' => 'Office Care', 'icon' => 'fa-broom', 'permissions' => [], 'active' => ['admin.office-care.*'],
                    'visible' => \App\Support\OfficeCareAccess::ready() && \App\Support\OfficeCareAccess::views($sidebarUser), 'keywords' => 'cleaning cleaners checklist office assistant rooms supplies'],
                ['route' => 'staff.complaints.inbox', 'label' => 'Complaints Inbox', 'icon' => 'fa-inbox', 'permissions' => [], 'active' => ['staff.complaints.inbox'],
                    'visible' => $complaintRecipients !== [], 'badge' => $complaintsOpen, 'keywords' => 'staff complaints grievances'],
                ['route' => 'it-support.tickets.index', 'label' => 'IT Support Queue', 'icon' => 'fa-headset', 'permissions' => [],
                    'roles' => [...\App\Services\ItSupportTicketService::SUPPORT_ROLES, 'administrator', 'Administrator'], 'active' => ['it-support.tickets.*'], 'keywords' => 'tickets helpdesk'],
                ['route' => 'certificates.recommendations.index', 'label' => 'Certificates', 'icon' => 'fa-award', 'permissions' => [],
                    'roles' => \App\Services\CertificateRecommendationService::RECOMMENDER_ROLES, 'active' => ['certificates.recommendations.*', 'admin.elearning.certificates.*'], 'keywords' => 'recommend approve issue'],
            ],
        ],
        [
            'label' => 'Programmes & Projects',
            'colour' => 'programme',
            'section' => 'Programme delivery',
            'items' => [
                ['route' => 'admin.programmes.index', 'label' => 'Programmes', 'icon' => 'fa-diagram-project', 'permissions' => ['programmes.manage']],
                ['route' => 'admin.projects.index', 'label' => 'Projects', 'icon' => 'fa-folder-tree', 'permissions' => ['programmes.manage']],
                ['route' => 'admin.cohorts.index', 'label' => 'Cohorts', 'icon' => 'fa-people-group', 'permissions' => ['cohorts.manage'], 'roles' => ['administrator', 'super-administrator', 'super-admin', 'programs-lead', 'program-manager'], 'keywords' => 'intake class group'],
                ['route' => 'admin.branches.index', 'label' => 'Branches', 'icon' => 'fa-building', 'permissions' => ['programmes.manage'], 'keywords' => 'locations offices'],
                ['route' => 'admin.branch-oversight.index', 'label' => 'Branch Oversight', 'icon' => 'fa-code-branch', 'permissions' => [], 'roles' => \App\Http\Controllers\Admin\ProgrammeManagement\BranchOversightController::ROLES, 'keywords' => 'branches instructors participants cohorts activity program officer'],
            ],
        ],
        [
            'label' => 'Learning',
            'colour' => 'delivery',
            'section' => 'Programme delivery',
            'items' => [
                ['route' => 'admin.workspace.learning', 'label' => 'Learning Workspace', 'icon' => 'fa-graduation-cap',
                    'permissions' => ['courses.view', 'courses.edit', 'students.view', 'students.edit', 'course_calls.view'], 'keywords' => 'courses elearning enrolment calls applications'],
                ['route' => 'admin.course-calls.index', 'label' => 'Course Calls', 'icon' => 'fa-bullhorn', 'permissions' => ['course_calls.view'], 'active' => ['admin.course-calls.*'], 'keywords' => 'intake applications admissions selection shortlist questions'],
                ['route' => 'admin.elearning.timetable.index', 'label' => 'Course Timetables', 'icon' => 'fa-calendar-week', 'permissions' => [], 'active' => ['admin.elearning.timetable.*'], 'keywords' => 'classes sessions schedule'],
                ['route' => 'instructor.appointments.index', 'label' => 'Appointments', 'icon' => 'fa-calendar-check', 'permissions' => [], 'roles' => ['instructor', 'trainer'],
                    'active' => ['instructor.appointments.*'], 'badge' => $appointmentPending, 'keywords' => 'bookings'],
                ['route' => 'admin.library.index', 'label' => 'Library', 'icon' => 'fa-book-open', 'permissions' => ['library.manage'], 'keywords' => 'books resources ebooks'],
            ],
        ],
        [
            'label' => 'Participants',
            'colour' => 'programme',
            'section' => 'Programme delivery',
            'items' => [
                ['route' => 'admin.participants.index', 'label' => 'Participants', 'icon' => 'fa-user-graduate', 'permissions' => ['users.view'], 'keywords' => 'students beneficiaries learners'],
                ['route' => 'admin.participant-goals.index', 'label' => 'Participant Goals', 'icon' => 'fa-flag', 'permissions' => ['users.view']],
                ['route' => 'admin.workspace.mentorship', 'label' => 'Mentorship', 'icon' => 'fa-handshake', 'permissions' => ['mentors.manage', 'mentorship.match'], 'keywords' => 'mentors mentees matching'],
                ['route' => 'admin.placement.dashboard', 'label' => 'Placement Dashboard', 'icon' => 'fa-user-tie', 'permissions' => [], 'active' => ['admin.placement.*'],
                    'visible' => \App\Support\RoleDashboards::placement($sidebarUser), 'keywords' => 'jobs placement employment hired interviews offers employers outcomes'],
                ['route' => 'admin.workspace.jobs', 'label' => 'Jobs & Opportunities', 'icon' => 'fa-briefcase', 'permissions' => ['jobs.manage', 'hr.view', 'hr.manage'], 'keywords' => 'job board placements outcomes'],
            ],
        ],
        [
            'label' => 'MEAL & Reporting',
            'colour' => 'meal',
            'section' => 'Monitoring & evaluation',
            'items' => [
                ['route' => 'admin.meal.reports.index', 'label' => 'MEAL Reports', 'icon' => 'fa-file-lines', 'permissions' => \App\Support\MealAccess::VIEW, 'active' => ['admin.meal.reports.*'], 'keywords' => 'monthly quarterly annual course call report donor generate pdf'],
                ['route' => 'admin.meal.stories.index', 'label' => 'Success Stories', 'icon' => 'fa-star', 'permissions' => \App\Support\MealAccess::VIEW, 'active' => ['admin.meal.stories.*'], 'keywords' => 'stories of change testimonials case studies impact'],
                ['route' => 'admin.workspace.planning-meal', 'label' => 'Workplans & Indicators', 'icon' => 'fa-chart-line',
                    'permissions' => ['workplans.view', 'workplans.edit', 'workplans.approve', 'tasks.manage', 'indicators.view', 'meal.view', 'meal.manage', 'reports.view'],
                    'keywords' => 'workplans indicators milestones activities results framework monitoring evaluation'],
                ['route' => 'admin.workspace.reports', 'label' => 'Analytics & Exports', 'icon' => 'fa-chart-column', 'permissions' => ['reports.view', 'meal.view', 'meal.manage'], 'keywords' => 'analytics export statistics'],
            ],
        ],
        [
            'label' => 'Communications',
            'colour' => 'programme',
            'section' => 'Communications & safeguarding',
            'items' => [
                ['route' => 'admin.communications.dashboard', 'label' => 'Communications Dashboard', 'icon' => 'fa-bullhorn', 'permissions' => [], 'active' => ['admin.communications.*'],
                    'visible' => \App\Support\RoleDashboards::communications($sidebarUser), 'keywords' => 'communications content website stories publicity media'],
                ['route' => 'admin.greetings.index', 'label' => 'Birthday & Holiday Messages', 'icon' => 'fa-cake-candles', 'permissions' => [], 'active' => ['admin.greetings.*'],
                    'visible' => \App\Support\GreetingAccess::manages($sidebarUser), 'keywords' => 'birthdays greetings public holidays wishes automatic messages'],
                ['route' => 'admin.participant-announcement.index', 'label' => 'Email Imported Participants', 'icon' => 'fa-envelope-open-text', 'permissions' => [], 'active' => ['admin.participant-announcement.*'],
                    'visible' => \App\Support\GreetingAccess::manages($sidebarUser), 'keywords' => 'old learning site announcement password batches email'],
                ['route' => 'admin.events.index', 'label' => 'Events', 'icon' => 'fa-calendar-plus', 'permissions' => ['calendar.manage'], 'keywords' => 'workshops invitations registrations check-in'],
                ['route' => 'admin.participant-feedback.index', 'label' => 'Participant Feedback', 'icon' => 'fa-comment-dots', 'permissions' => [], 'roles' => \App\Support\ParticipantFeedbackAccess::ROLES, 'keywords' => 'evaluation survey responses'],
            ],
        ],
        [
            'label' => 'Safeguarding',
            'colour' => 'hr',
            'section' => 'Communications & safeguarding',
            'items' => [
                ['route' => 'admin.safeguarding.dashboard', 'label' => 'Safeguarding Dashboard', 'icon' => 'fa-shield-heart', 'permissions' => [], 'active' => ['admin.safeguarding.dashboard'],
                    'visible' => \App\Support\SafeguardingAccess::ready() && \App\Support\SafeguardingAccess::handles($sidebarUser), 'keywords' => 'safeguarding protection psea dashboard'],
                ['route' => 'admin.safeguarding.cases.index', 'label' => 'Safeguarding Cases', 'icon' => 'fa-folder-open', 'permissions' => [], 'active' => ['admin.safeguarding.cases.*'],
                    'visible' => \App\Support\SafeguardingAccess::ready() && \App\Support\SafeguardingAccess::handles($sidebarUser),
                    'badge' => \App\Support\SafeguardingAccess::ready() && \App\Support\SafeguardingAccess::handles($sidebarUser) ? \App\Models\SafeguardingCase::where('status', 'reported')->count() : 0, 'keywords' => 'safeguarding concerns cases referrals'],
            ],
        ],
        [
            'label' => 'HR & People',
            'colour' => 'hr',
            'section' => 'Organisation',
            'items' => [
                ['route' => 'admin.hr.dashboard', 'label' => 'HR Operations', 'icon' => 'fa-people-roof', 'permissions' => ['hr.view', 'hr.manage'],
                    'active' => ['admin.hr.dashboard', 'admin.hr.policies.*', 'admin.hr.compliance.*', 'admin.hr.appraisals.*', 'admin.hr.kpi-templates.*', 'admin.hr.exits.*'],
                    'keywords' => 'policies compliance staff documents reminders appraisals exits'],
                ['route' => 'admin.hr.employees.index', 'label' => 'Employee Directory', 'icon' => 'fa-id-badge', 'permissions' => ['hr.view', 'hr.manage', 'employees.view', 'employees.manage'], 'active' => ['admin.hr.employees.*'], 'keywords' => 'staff list contracts'],
                ['route' => 'admin.payroll.index', 'label' => 'Payroll', 'icon' => 'fa-money-check-dollar', 'permissions' => \App\Support\PayrollAccess::VIEW, 'active' => ['admin.payroll.*'], 'keywords' => 'salaries paye nssf net pay wages'],
                ['route' => 'admin.hr.attendance.index', 'label' => 'Staff Attendance', 'icon' => 'fa-clock', 'permissions' => [], 'active' => ['admin.hr.attendance.*'],
                    'visible' => \App\Support\AttendanceAccess::opens($sidebarUser), 'keywords' => 'biometric ngteco clock import hours advisory late absent'],
                ['route' => 'admin.hr.job-titles.index', 'label' => 'Job Titles', 'icon' => 'fa-user-tie', 'permissions' => ['hr.manage', 'employees.manage'], 'active' => ['admin.hr.job-titles.*'], 'keywords' => 'positions posts roles grades designations'],
                ['route' => 'admin.hr.recruitment.index', 'label' => 'Recruitment', 'icon' => 'fa-user-plus', 'permissions' => ['hr.view', 'hr.manage'], 'active' => ['admin.hr.recruitment.*'], 'keywords' => 'vacancies hiring applicants shortlist interviews careers embed'],
                ['route' => 'admin.hr.leave-settings.index', 'label' => 'Leave Settings', 'icon' => 'fa-sliders', 'permissions' => [],
                    'visible' => \App\Support\LeaveApprovalAccess::isHr($sidebarUser), 'active' => ['admin.hr.leave-settings.*'], 'keywords' => 'leave types holidays balances working days annual sick'],
                ['route' => 'admin.departments.index', 'label' => 'Departments', 'icon' => 'fa-sitemap', 'permissions' => [],
                    // HR and administrators (App\Support\MasterListAccess).
                    'visible' => \App\Support\MasterListAccess::canManageDepartments($sidebarUser)],
            ],
        ],
        [
            'label' => 'Procurement',
            'colour' => 'procurement',
            'section' => 'Organisation',
            'items' => [
                ['route' => 'admin.procurement.requests.index', 'label' => 'Purchase Requests', 'icon' => 'fa-cart-shopping', 'permissions' => ['procurement.view'], 'active' => ['admin.procurement.requests.*', 'admin.procurement.quotations.*', 'admin.procurement.report'], 'keywords' => 'procurement quotations evaluation award contract sourcing rfq'],
                ['route' => 'admin.procurement.suppliers.index', 'label' => 'Suppliers', 'icon' => 'fa-truck-field', 'permissions' => ['procurement.view'], 'active' => ['admin.procurement.suppliers.*'], 'keywords' => 'vendors pre-qualify'],
                ['route' => 'admin.procurement.purchase-orders.index', 'label' => 'Purchase Orders', 'icon' => 'fa-file-invoice', 'permissions' => ['procurement.view'], 'active' => ['admin.procurement.purchase-orders.*'], 'keywords' => 'lpo receipts goods received delivery'],
                ['route' => 'admin.procurement.payments.index', 'label' => 'Supplier Payments', 'icon' => 'fa-money-check-dollar', 'permissions' => ['procurement.view'], 'active' => ['admin.procurement.payments.*'], 'keywords' => 'proof of payment pop receipt reminder paid'],
            ],
        ],
        [
            'label' => 'Finance & Operations',
            'colour' => 'assets',
            'section' => 'Organisation',
            'items' => [
                ['route' => 'admin.finance.budget-lines.index', 'label' => 'Budget Lines', 'icon' => 'fa-scale-unbalanced', 'permissions' => ['finance.view', 'finance.manage', 'finance.approve'], 'active' => ['admin.finance.budget-lines.*'], 'keywords' => 'activity budget workplan costing available spent committed'],
                ['route' => 'admin.finance.requisitions.index', 'label' => 'Requisitions', 'icon' => 'fa-file-invoice-dollar', 'permissions' => ['finance.view', 'finance.manage', 'finance.approve'], 'active' => ['admin.finance.requisitions.*'], 'keywords' => 'finance cash advance reimbursement payment request approve'],
                ['route' => 'admin.finance.refunds.index', 'label' => 'Staff Refunds', 'icon' => 'fa-hand-holding-dollar', 'permissions' => [], 'active' => ['admin.finance.refunds.*'],
                    'visible' => \App\Support\FinanceRoles::isTeam($sidebarUser) || $isSuperAdmin, 'keywords' => 'refund reimbursement claims receipts pay'],
                ['route' => 'admin.finance.vouchers.index', 'label' => 'Payment Vouchers', 'icon' => 'fa-receipt', 'permissions' => ['finance.view', 'finance.manage', 'finance.approve'], 'active' => ['admin.finance.vouchers.*'], 'keywords' => 'finance pay payment voucher pv cheque bank'],
                ['route' => 'admin.finance.reports.budget-vs-actual', 'label' => 'Finance Reports', 'icon' => 'fa-chart-column', 'permissions' => ['finance.view', 'finance.manage', 'finance.approve'], 'active' => ['admin.finance.reports.*', 'admin.finance.acknowledgements.*'], 'keywords' => 'audit monthly finance budget monitoring budget vs actual variance burn rate expenditure acknowledgement'],
                ['route' => 'admin.finance.reconciliations.index', 'label' => 'Reconciliation', 'icon' => 'fa-building-columns', 'permissions' => ['finance.view', 'finance.manage', 'finance.approve'], 'active' => ['admin.finance.reconciliations.*'], 'keywords' => 'bank statement monthly reconcile balance'],
                ['route' => 'admin.finance.concept-notes.index', 'label' => 'Concept Notes', 'icon' => 'fa-file-lines', 'permissions' => ['concept_notes.approve', 'finance.view', 'finance.manage', 'finance.approve'], 'active' => ['admin.finance.concept-notes.*'], 'keywords' => 'concept note approve proposal'],
                ['route' => 'admin.assets.index', 'label' => 'Assets', 'icon' => 'fa-laptop-file', 'permissions' => ['assets.view', 'assets.manage', 'assets.dispose'], 'active' => ['admin.assets.index', 'admin.assets.verification.*'], 'keywords' => 'equipment inventory laptops maintenance verification stocktake'],
                ['route' => 'admin.stock.index', 'label' => 'Stock', 'icon' => 'fa-boxes-stacked', 'permissions' => [], 'active' => ['admin.stock.*'],
                    'visible' => \App\Support\AdministrationAccess::ready() && \App\Support\AdministrationAccess::viewsStock($sidebarUser), 'keywords' => 'stores inventory stationery supplies issue receive movements'],
                ['route' => 'admin.funding-sources.index', 'label' => 'Funding Sources', 'icon' => 'fa-hand-holding-dollar', 'permissions' => [],
                    // Procurement, finance and administrators.
                    'visible' => \App\Support\MasterListAccess::canManageFundingSources($sidebarUser), 'keywords' => 'donors grants'],
                ['route' => 'admin.gl-accounts.index', 'label' => 'GL Codes', 'icon' => 'fa-book', 'permissions' => [],
                    'visible' => \App\Support\MasterListAccess::canManageGlAccounts($sidebarUser), 'keywords' => 'general ledger chart of accounts account codes'],
            ],
        ],
        [
            'label' => 'Users & Access',
            'colour' => 'assets',
            'section' => 'Administration',
            'items' => [
                ['route' => 'admin.users.index', 'label' => 'Users', 'icon' => 'fa-users', 'permissions' => ['users.edit'], 'keywords' => 'accounts logins staff create user'],
                ['route' => 'admin.roles.index', 'label' => 'Roles & Permissions', 'icon' => 'fa-user-shield', 'permissions' => ['roles.manage', 'permissions.manage'], 'keywords' => 'access rights'],
                ['route' => 'admin.account-deletions.index', 'label' => 'Account Deletions', 'icon' => 'fa-user-xmark', 'permissions' => ['users.delete'], 'keywords' => 'delete requests privacy'],
                ['route' => 'admin.security-log.index', 'label' => 'Security Log', 'icon' => 'fa-shield-halved', 'permissions' => [], 'roles' => \App\Services\ItSupportTicketService::SUPPORT_ROLES, 'keywords' => 'failed sign-ins hackers blocked attacks login attempts'],
                ['route' => 'admin.audit-logs.index', 'label' => 'Audit Logs', 'icon' => 'fa-clock-rotate-left', 'permissions' => [], 'roles' => \App\Services\ItSupportTicketService::SUPPORT_ROLES, 'keywords' => 'activity logs history security'],
            ],
        ],
        [
            'label' => 'Platform & Settings',
            'colour' => 'assets',
            'section' => 'Administration',
            'items' => [
                ['route' => 'admin.cms.index', 'label' => 'Frontend Pages', 'icon' => 'fa-file-pen', 'permissions' => ['cms.manage'], 'active' => ['admin.cms.*'], 'keywords' => 'website pages public site'],
                ['route' => 'admin.notifications.index', 'label' => 'Send Notifications', 'icon' => 'fa-bullhorn', 'permissions' => ['notifications.send'], 'keywords' => 'announcements send messages'],
                ['route' => 'admin.import-centre.index', 'label' => 'Import Centre', 'icon' => 'fa-file-import', 'permissions' => ['settings.manage'], 'keywords' => 'upload excel csv bulk migrate'],
                ['route' => 'admin.platform-settings.index', 'label' => 'Platform Configuration', 'icon' => 'fa-sliders', 'permissions' => ['settings.manage'], 'keywords' => 'branding ai email login guides links'],
                ['route' => 'admin.settings.index', 'label' => 'System Settings', 'icon' => 'fa-gears', 'permissions' => ['settings.manage'], 'keywords' => 'backup maintenance configuration change overview holidays support contacts'],
            ],
        ],
        $accountGroup,
    ];

    if ($isInstructor) {
        $assignedCourses = $sidebarUser->instructedCourses()
            ->orderBy('title')
            ->get();

        $routeCourse = request()->route('course');

        $activeCourse = $routeCourse instanceof \App\Models\Course
            ? $routeCourse
            : $assignedCourses->first();

        $navGroups = [
            [
                'label' => 'Teaching',
                'colour' => 'delivery',
                'open' => true,
                'items' => [
                    ['route' => 'admin.dashboard', 'label' => 'Dashboard', 'icon' => 'fa-gauge-high', 'permissions' => [], 'active' => \App\Support\DashboardAreas::routes(), 'keywords' => 'home overview procurement finance meal learning projects executive'],
                    ['route' => 'admin.my-courses', 'label' => 'My Courses', 'icon' => 'fa-chalkboard-user', 'permissions' => [], 'keywords' => 'classes teaching'],
                    ['route' => 'instructor.appointments.index', 'label' => 'Appointments', 'icon' => 'fa-calendar-check', 'permissions' => [], 'active' => ['instructor.appointments.*'], 'badge' => $appointmentPending, 'keywords' => 'bookings'],
                    ['route' => 'admin.elearning.timetable.index', 'label' => 'Course Timetables', 'icon' => 'fa-calendar-week', 'permissions' => [], 'keywords' => 'classes sessions schedule'],
                    ['route' => 'calendar.index', 'label' => 'Calendar', 'icon' => 'fa-calendar-days', 'permissions' => []],
                    ['route' => 'admin.chat.index', 'label' => 'Chat', 'icon' => 'fa-comments', 'permissions' => [], 'active' => ['admin.chat.*'], 'keywords' => 'messages participants colleagues'],
                    ['route' => 'certificates.recommendations.index', 'label' => 'Certificate Recommendations', 'icon' => 'fa-award', 'permissions' => [], 'active' => ['certificates.recommendations.*']],
                ],
            ],
        ];

        if ($activeCourse && Route::has('instructor.courses.manage')) {
            $manageUrl = route('instructor.courses.manage', $activeCourse);

            $navGroups[] = [
                'label' => 'Course Delivery',
                'colour' => 'programme',
                'items' => [
                    ['url' => $manageUrl.'?tab=modules', 'label' => 'Modules', 'icon' => 'fa-layer-group'],
                    ['url' => $manageUrl.'?tab=timetable', 'label' => 'Timetable', 'icon' => 'fa-calendar-days'],
                    ['url' => $manageUrl.'?tab=lessons', 'label' => 'Lessons', 'icon' => 'fa-book-open'],
                    ['url' => $manageUrl.'?tab=materials', 'label' => 'Learning Materials', 'icon' => 'fa-folder-open'],
                    ['url' => $manageUrl.'?tab=assignments', 'label' => 'Assignments', 'icon' => 'fa-list-check'],
                    ['url' => $manageUrl.'?tab=quizzes', 'label' => 'Quizzes', 'icon' => 'fa-circle-question'],
                    ['url' => $manageUrl.'?tab=exams', 'label' => 'Exams', 'icon' => 'fa-file-signature'],
                    ['url' => $manageUrl.'?tab=announcements', 'label' => 'Announcements', 'icon' => 'fa-bullhorn'],
                    ['url' => $manageUrl.'?tab=participants', 'label' => 'Course Participants', 'icon' => 'fa-users'],
                    ['url' => $manageUrl.'?tab=progress', 'label' => 'Participant Progress', 'icon' => 'fa-chart-line'],
                    ['url' => route('certificates.recommendations.create', ['course_id' => $activeCourse->id]), 'label' => 'Recommend Certificates', 'icon' => 'fa-award'],
                ],
            ];
        }

        $navGroups[] = [
            'label' => 'My Work',
            'colour' => 'people',
            'items' => $myWorkItems,
        ];

        $navGroups[] = [
            'label' => 'Opportunities',
            'colour' => 'meal',
            'items' => [
                // Instructors use mentorship as mentees (find mentors, sessions, goals).
                ['route' => 'mentorship.dashboard', 'label' => 'Mentorship', 'icon' => 'fa-handshake', 'permissions' => [], 'active' => ['mentorship.dashboard', 'mentorship.mentors.*']],
                ['route' => 'library.index', 'label' => 'Library', 'icon' => 'fa-book-open', 'permissions' => []],
                ['route' => 'jobs.index', 'label' => 'Jobs', 'icon' => 'fa-briefcase', 'permissions' => []],
                ['route' => 'it-support.tickets.index', 'label' => 'IT Support Queue', 'icon' => 'fa-headset', 'permissions' => [],
                    'roles' => [...\App\Services\ItSupportTicketService::SUPPORT_ROLES, 'administrator', 'Administrator'], 'active' => ['it-support.tickets.*']],
            ],
        ];

        $navGroups[] = $accountGroup;
    }

    $isActiveItem = static function (array $item): bool {
        if (! empty($item['active']) && is_array($item['active'])) {
            foreach ($item['active'] as $pattern) {
                if (request()->routeIs($pattern)) {
                    return true;
                }
            }
        }

        if (! empty($item['route'])) {
            return request()->routeIs($item['route']);
        }

        return false;
    };
@endphp

<aside class="eh-admin-sidebar" data-admin-sidebar="true">
    <div class="eh-admin-sidebar__brand">
        <a href="{{ route('admin.dashboard') }}" class="eh-admin-sidebar__logo" aria-label="ElevateHer360 dashboard">
            @if($brandLogoUrl)
                <img
                    src="{{ $brandLogoUrl }}"
                    alt="ElevateHer360 logo"
                    class="eh-dynamic-brand-logo"
                >
            @else
                <span>E360</span>
            @endif
        </a>

        <div class="eh-admin-sidebar__brand-copy">
            <strong>ElevateHer360</strong>
            <small>{{ $isInstructor ? 'Instructor / Trainer' : 'Administration' }}</small>
        </div>
    </div>

    @if($sidebarUser)
        <a
            href="{{ Route::has('admin.profile.edit') ? route('admin.profile.edit') : '#' }}"
            class="eh-admin-sidebar__user-card"
            aria-label="Open profile"
        >
            <span class="eh-admin-sidebar__avatar">{{ $sidebarInitial }}</span>

            <span class="eh-admin-sidebar__user-copy">
                <strong>{{ $sidebarName }}</strong>

                @if($sidebarEmail !== '')
                    <small title="{{ $sidebarEmail }}">{{ $sidebarEmail }}</small>
                @endif
            </span>

            @if(Route::has('admin.profile.edit'))
                <i class="fas fa-chevron-right" aria-hidden="true"></i>
            @endif
        </a>
    @endif

    <div class="eh-admin-sidebar__search" role="search">
        <i class="fas fa-magnifying-glass" aria-hidden="true"></i>
        <input type="search" placeholder="Find a page..." aria-label="Find a page in the menu" autocomplete="off" data-admin-sidebar-search>
    </div>
    <p class="eh-admin-sidebar__no-match" data-admin-sidebar-no-match hidden>No page matches. Try another word.</p>

    <nav class="eh-admin-sidebar__nav" aria-label="Administration navigation">
        @php $lastSection = null; @endphp
        @foreach($navGroups as $group)
            @php
                $visibleItems = collect($group['items'])
                    ->filter(function (array $item) use ($routeExists, $canAccess): bool {
                        if (! empty($item['url'])) {
                            return true;
                        }

                        return $routeExists($item['route'] ?? null)
                            && $canAccess($item);
                    })
                    ->values();
            @endphp

            @php
                $groupActive = $visibleItems->contains(fn (array $item): bool => $isActiveItem($item));
                $groupOpen = $groupActive || ! empty($group['open']);
                $groupId = 'admin-sidebar-group-' . \Illuminate\Support\Str::slug($group['label']);
            @endphp
            @if($visibleItems->isNotEmpty())
                @if(! empty($group['section']) && $group['section'] !== $lastSection)
                    @php $lastSection = $group['section']; @endphp
                    <p class="eh-admin-sidebar__section" data-admin-sidebar-section="{{ \Illuminate\Support\Str::slug($group['section']) }}">{{ $group['section'] }}</p>
                @endif
                <section class="eh-admin-sidebar__group eh-admin-sidebar__group--{{ $group['colour'] }}" data-admin-sidebar-group="{{ $groupId }}" @if(! empty($group['section'])) data-section="{{ \Illuminate\Support\Str::slug($group['section']) }}" @endif @if($groupActive) data-has-active @endif>
                    <h3><button type="button" class="eh-admin-sidebar__group-toggle" aria-expanded="{{ $groupOpen ? 'true' : 'false' }}" aria-controls="{{ $groupId }}" data-admin-sidebar-group-toggle>{{ $group['label'] }}<i class="fas fa-chevron-down" aria-hidden="true"></i></button></h3>

                    <div id="{{ $groupId }}" class="eh-admin-sidebar__links" @if(! $groupOpen) hidden @endif>
                        @foreach($visibleItems as $item)
                            @php
                                $href = $item['url'] ?? route($item['route']);
                                $active = $isActiveItem($item);
                            @endphp

                            <a
                                href="{{ $href }}"
                                class="{{ $active ? 'active' : '' }}"
                                title="{{ $item['label'] }}"
                                data-admin-sidebar-item
                                data-search="{{ \Illuminate\Support\Str::lower($item['label'].' '.($item['keywords'] ?? '').' '.$group['label']) }}"
                                @if($active) aria-current="page" @endif
                            >
                                <i class="fas {{ $item['icon'] }}" aria-hidden="true"></i>
                                <span>{{ $item['label'] }}</span>
                                @if(! empty($item['badge']))
                                    <span class="eh-admin-sidebar__badge" style="flex:0 0 auto;width:auto;margin-left:auto;min-width:20px;padding:1px 7px;border-radius:999px;background:#b42318;color:#fff;font-size:.68rem;font-weight:800;line-height:18px;text-align:center" aria-label="{{ $item['badge'] }} pending">{{ $item['badge'] > 99 ? '99+' : $item['badge'] }}</span>
                                @endif
                            </a>
                        @endforeach
                    </div>
                </section>
            @endif
        @endforeach
    </nav>

    @if(Route::has('admin.logout'))
        <div class="eh-admin-sidebar__footer">
            <form method="POST" action="{{ route('admin.logout') }}">
                @csrf

                <button type="submit" class="eh-admin-sidebar__logout" title="Sign out">
                    <i class="fas fa-right-from-bracket" aria-hidden="true"></i>
                    <span>Sign out</span>
                </button>
            </form>
        </div>
    @endif
</aside>

<style>
.eh-admin-sidebar__search{position:relative;margin:4px 14px 8px}
.eh-admin-sidebar__search i{position:absolute;left:11px;top:50%;transform:translateY(-50%);font-size:.75rem;color:rgba(255,255,255,.7);pointer-events:none}
.eh-admin-sidebar__search input{width:100%;height:36px;min-height:36px;padding:0 10px 0 30px;border:1px solid rgba(255,255,255,.28);border-radius:8px;background:rgba(255,255,255,.12);color:#fff;font-size:.8rem}
.eh-admin-sidebar__search input::placeholder{color:rgba(255,255,255,.72)}
.eh-admin-sidebar__search input:focus{outline:2px solid #d4af37;outline-offset:1px;background:rgba(255,255,255,.2)}
.eh-admin-sidebar__no-match{margin:0 16px 8px;color:rgba(255,255,255,.85);font-size:.76rem}
.eh-admin-sidebar__section{margin:16px 18px 4px;color:rgba(255,255,255,.62);font-size:.64rem;font-weight:700;letter-spacing:.12em;text-transform:uppercase;line-height:1.2}
.eh-admin-sidebar__section:first-child{margin-top:6px}
.admin-sidebar-collapsed .eh-admin-sidebar__search,.admin-sidebar-collapsed .eh-admin-sidebar__no-match,.admin-sidebar-collapsed .eh-admin-sidebar__section{display:none}
</style>
<script>
(function () {
    // Remember which groups each person opened or closed, and let them search the menu.
    var KEY = 'eh-admin-sidebar-groups';
    var groups = Array.prototype.slice.call(document.querySelectorAll('[data-admin-sidebar-group]'));
    var saved = {};
    try { saved = JSON.parse(localStorage.getItem(KEY) || '{}') || {}; } catch (e) { saved = {}; }

    function setOpen(group, open) {
        var button = group.querySelector('[data-admin-sidebar-group-toggle]');
        var panel = document.getElementById(button.getAttribute('aria-controls'));
        button.setAttribute('aria-expanded', String(open));
        if (panel) panel.hidden = !open;
    }

    groups.forEach(function (group) {
        var id = group.dataset.adminSidebarGroup;
        // The group holding the current page always starts open.
        if (!group.hasAttribute('data-has-active') && Object.prototype.hasOwnProperty.call(saved, id)) setOpen(group, !!saved[id]);
        group.querySelector('[data-admin-sidebar-group-toggle]').addEventListener('click', function () {
            // The layout's handler flips the state first; store the result.
            setTimeout(function () {
                saved[id] = group.querySelector('[data-admin-sidebar-group-toggle]').getAttribute('aria-expanded') === 'true';
                try { localStorage.setItem(KEY, JSON.stringify(saved)); } catch (e) {}
            }, 0);
        });
    });

    var input = document.querySelector('[data-admin-sidebar-search]');
    var noMatch = document.querySelector('[data-admin-sidebar-no-match]');
    if (!input) return;
    var before = null;
    input.addEventListener('input', function () {
        var q = input.value.trim().toLowerCase();
        if (q && before === null) before = groups.map(function (g) { return g.querySelector('[data-admin-sidebar-group-toggle]').getAttribute('aria-expanded') === 'true'; });
        var total = 0;
        groups.forEach(function (group, i) {
            var shown = 0;
            group.querySelectorAll('[data-admin-sidebar-item]').forEach(function (link) {
                var hit = !q || q.split(/\s+/).every(function (w) { return link.dataset.search.indexOf(w) !== -1; });
                link.hidden = !hit;
                if (hit) shown++;
            });
            group.hidden = q !== '' && shown === 0;
            if (q) setOpen(group, shown > 0); else if (before) setOpen(group, before[i]);
            total += shown;
        });
        if (!q) before = null;
        if (noMatch) noMatch.hidden = !q || total > 0;
        // Hide a section heading when none of its groups has a matching page.
        document.querySelectorAll('[data-admin-sidebar-section]').forEach(function (heading) {
            var id = heading.dataset.adminSidebarSection;
            heading.hidden = q !== '' && !groups.some(function (g) { return g.dataset.section === id && !g.hidden; });
        });
    });
    input.addEventListener('keydown', function (e) {
        if (e.key === 'Enter') {
            var first = document.querySelector('[data-admin-sidebar-item]:not([hidden])');
            if (first && input.value.trim()) { e.preventDefault(); window.location = first.href; }
        } else if (e.key === 'Escape') {
            input.value = ''; input.dispatchEvent(new Event('input'));
        }
    });
})();
</script>
