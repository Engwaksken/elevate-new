<?php

namespace App\Http\Controllers\Admin\HR;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\StaffDocument;
use App\Models\HrPolicy;
use App\Models\HrPolicyAssignment;
use App\Models\LeaveRequest;
use App\Models\LeaveBalance;
use App\Models\LeaveType;
use App\Models\User;
use App\Models\EmploymentContract;
use App\Models\RecruitmentApplicant;
use App\Models\RecruitmentInterview;
use App\Models\RecruitmentVacancy;
use App\Services\HR\HrComplianceService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

/** HR operations hub: recruitment, people, compliance and leave at a glance. */
class HrDashboardController extends Controller
{
    public function __invoke(Request $request, HrComplianceService $compliance)
    {
        $summary = $compliance->summary();

        return view('admin.hr.dashboard', [
            'stats' => [
                'employees' => Employee::whereNotIn('status', ['exited'])->count(),
                'probation' => Employee::where('status', 'probation')->count(),
                'open_vacancies' => RecruitmentVacancy::where('status', 'open')->count(),
                'interviews' => RecruitmentInterview::where('status', 'scheduled')->where('scheduled_at', '>=', now()->startOfDay())->count(),
                'new_applicants' => RecruitmentApplicant::where('status', 'new')->count(),
                'shortlisted' => RecruitmentApplicant::whereIn('status', ['shortlisted', 'interview'])->count(),
                'policies' => HrPolicy::where('is_active', true)->count(),
                'policies_to_approve' => HrPolicyAssignment::where('status', 'submitted')->whereHas('policy', fn ($q) => $q->where('is_active', true))->count(),
                'staff_outstanding' => $summary->filter(fn ($r) => $r['documents'] + $r['policies'] > 0)->count(),
                'documents_to_review' => StaffDocument::where('status', 'submitted')->count(),
                'leave_pending' => Schema::hasTable('leave_requests') ? LeaveRequest::pending()->count() : 0,
                'on_leave' => Schema::hasTable('leave_requests') ? LeaveRequest::where('status', 'hr_approved')->whereDate('start_date', '<=', today())->whereDate('end_date', '>=', today())->count() : 0,
            ],
            'currentLeave' => LeaveRequest::with(['employee.user', 'leaveType'])
                ->where('status', 'hr_approved')->whereDate('start_date', '<=', today())->whereDate('end_date', '>=', today())
                ->orderBy('end_date')->limit(30)->get(),
            ...$this->leaveBalances($request),
            'upcomingContracts' => EmploymentContract::with('employee.user')->where('status', 'active')
                ->whereNotNull('end_date')->whereBetween('end_date', [today(), today()->addMonths(3)])
                ->get()->sortBy('employee.user.name', SORT_NATURAL | SORT_FLAG_CASE)->values(),
            'upcomingInterviews' => RecruitmentInterview::with(['applicant', 'vacancy'])
                ->where('status', 'scheduled')->where('scheduled_at', '>=', now()->startOfDay())
                ->orderBy('scheduled_at')->limit(20)->get(),
            'vacancies' => RecruitmentVacancy::withCount('applicants')->where('status', 'open')->orderByRaw('closing_date IS NULL')->orderBy('closing_date')->limit(6)->get(),
            'outstanding' => $summary->filter(fn ($r) => $r['documents'] + $r['policies'] > 0)->sortByDesc(fn ($r) => $r['documents'] + $r['policies'])->take(8)->values(),
        ]);
    }

    /** This year's balances of current staff, filtered by staff member, leave type and search, a page at a time. */
    private function leaveBalances(Request $request): array
    {
        $search = trim((string) $request->query('search'));
        $perPage = in_array($request->integer('per_page'), [10, 25, 50, 100], true) ? $request->integer('per_page') : 10;

        $current = fn () => LeaveBalance::query()->where('year', (string) now()->year)
            ->whereHas('employee', fn ($q) => $q->whereNotIn('status', ['exited']))
            ->relevant();

        $balances = $current()->with(['employee.user', 'leaveType'])
            ->when($request->filled('staff'), fn ($q) => $q->where('employee_id', $request->integer('staff')))
            ->when($request->filled('leave_type'), fn ($q) => $q->where('leave_type_id', $request->integer('leave_type')))
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q
                ->whereHas('employee', fn ($e) => $e->where(fn ($e) => $e->where('employee_number', 'like', "%{$search}%")
                    ->orWhereHas('user', fn ($u) => $u->where(fn ($u) => $u->where('name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%")))))
                ->orWhereHas('leaveType', fn ($t) => $t->where('name', 'like', "%{$search}%"))))
            ->orderBy(User::select('users.name')->join('employees', 'employees.user_id', '=', 'users.id')->whereColumn('employees.id', 'leave_balances.employee_id')->limit(1))
            ->orderBy('employee_id')
            ->orderBy(LeaveType::select('name')->whereColumn('leave_types.id', 'leave_balances.leave_type_id')->limit(1))
            ->orderBy('id')
            ->paginate($perPage, ['*'], 'balances_page')->withQueryString()->fragment('hr-leave-balances');

        return [
            'leaveBalances' => $balances,
            'balanceSearch' => $search,
            'balancePerPage' => $perPage,
            'balancesFiltered' => $search !== '' || $request->filled('staff') || $request->filled('leave_type'),
            'balanceStaff' => Employee::with('user:id,name')->whereIn('id', $current()->select('employee_id'))->get()
                ->sortBy(fn ($e) => mb_strtolower($e->user?->name ?? ''))->values(),
            'balanceTypes' => LeaveType::whereIn('id', $current()->select('leave_type_id'))->orderBy('name')->get(['id', 'name']),
        ];
    }
}
