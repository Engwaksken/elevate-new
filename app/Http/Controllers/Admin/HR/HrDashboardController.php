<?php

namespace App\Http\Controllers\Admin\HR;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\StaffDocument;
use App\Models\HrPolicy;
use App\Models\HrPolicyAssignment;
use App\Models\LeaveRequest;
use App\Models\LeaveBalance;
use App\Models\EmploymentContract;
use App\Models\RecruitmentApplicant;
use App\Models\RecruitmentInterview;
use App\Models\RecruitmentVacancy;
use App\Services\HR\HrComplianceService;
use Illuminate\Support\Facades\Schema;

/** HR operations hub: recruitment, people, compliance and leave at a glance. */
class HrDashboardController extends Controller
{
    public function __invoke(HrComplianceService $compliance)
    {
        $summary = $compliance->summary();

        return view('admin.hr.dashboard', [
            'stats' => [
                'employees' => Employee::whereNotIn('status', ['exited'])->count(),
                'probation' => Employee::where('status', 'probation')->count(),
                'open_vacancies' => RecruitmentVacancy::where('status', 'open')->count(),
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
            'leaveBalances' => LeaveBalance::with(['employee.user.profile', 'leaveType'])->where('year', (string) now()->year)
                ->whereHas('employee', fn ($q) => $q->whereNotIn('status', ['exited']))
                ->orderBy('employee_id')->orderBy('leave_type_id')->limit(100)->get()
                ->reject(fn ($b) => (float) $b->used === 0.0 && $b->leaveType?->excludes($b->employee?->gender())),
            'upcomingContracts' => EmploymentContract::with('employee.user')->where('status', 'active')
                ->whereNotNull('end_date')->whereBetween('end_date', [today(), today()->addMonths(3)])
                ->orderBy('end_date')->limit(10)->get(),
            'upcomingInterviews' => RecruitmentInterview::with(['applicant', 'vacancy'])
                ->where('status', 'scheduled')->where('scheduled_at', '>=', now()->startOfDay())
                ->orderBy('scheduled_at')->limit(8)->get(),
            'vacancies' => RecruitmentVacancy::withCount('applicants')->where('status', 'open')->orderByRaw('closing_date IS NULL')->orderBy('closing_date')->limit(6)->get(),
            'outstanding' => $summary->filter(fn ($r) => $r['documents'] + $r['policies'] > 0)->sortByDesc(fn ($r) => $r['documents'] + $r['policies'])->take(8)->values(),
        ]);
    }
}
