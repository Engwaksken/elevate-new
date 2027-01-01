<?php

namespace App\Http\Controllers\Api\V1\Workspace;

use App\Http\Controllers\Controller;
use App\Http\Requests\HR\StoreLeaveRequest;
use App\Models\Department;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Services\LeaveCalendarService;
use App\Services\LeaveService;
use App\Services\NotificationDispatcher;
use App\Support\LeaveApprovalAccess;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * My leave in the app (balances, requests, applying and withdrawing), and
 * leave approvals for supervisors and HR. Rules match the website.
 */
class LeaveController extends Controller
{
    private const ATTACHMENT_DISK = 'local';
    private const ATTACHMENT_DIR = 'leave-attachments';

    public function index(Request $request, LeaveService $service)
    {
        $employee = Employee::where('user_id', $request->user()->id)->first();
        $types = $service->availableTypes($employee);
        $year = now()->year;
        $balances = $employee ? $types->mapWithKeys(fn (LeaveType $t) => [$t->id => $service->remaining($employee, $t, $year)]) : collect();

        return response()->json([
            'has_staff_record' => (bool) $employee,
            'can_see_calendar' => LeaveCalendarService::opens($request->user()),
            'notice' => $employee ? $service->genderNotice($employee) : null,
            'types' => $types->map(fn (LeaveType $t) => [
                'id' => $t->id,
                'name' => $t->name,
                'requires_attachment' => (bool) $t->requires_attachment,
                'is_paid' => (bool) $t->is_paid,
                'remaining' => $balances->get($t->id),
            ])->values(),
            'stats' => $employee ? $this->stats($service->yearStats($employee, $types, $balances, $year)) : null,
            'requests' => $employee
                ? $employee->leaveRequests()->with('leaveType')->latest()->limit(50)->get()->map(fn ($l) => $this->leave($l))->values()
                : [],
        ]);
    }

    /** Who is on approved leave in a month, with the same privacy rules as the website. */
    public function calendar(Request $request, LeaveCalendarService $calendar)
    {
        abort_unless(LeaveCalendarService::opens($request->user()), 403, 'The leave calendar is for staff.');
        $filters = $request->validate([
            'month' => ['nullable', 'date_format:Y-m'],
            'department_id' => ['nullable', 'integer', 'exists:departments,id'],
        ]);
        $data = $calendar->month($request->user(), $filters['month'] ?? null, isset($filters['department_id']) ? (int) $filters['department_id'] : null);

        $days = [];
        for ($date = $data['start']; $date->lte($data['end']); $date = $date->addDay()) {
            $key = $date->toDateString();
            $days[] = ['date' => $key, 'holiday' => $data['holidays'][$key] ?? null, 'away' => array_column($data['days'][$key] ?? [], 'id')];
        }

        return response()->json([
            'month' => $data['start']->format('Y-m'),
            'title' => $data['start']->format('F Y'),
            'today' => today()->toDateString(),
            'days' => $days,
            'entries' => $data['entries']->map(fn (array $e) => [
                'id' => $e['id'],
                'name' => $e['name'],
                'department' => $e['department'],
                'type' => $e['type'],
                'start_date' => $e['start']->toDateString(),
                'end_date' => $e['end']->toDateString(),
                'days' => $e['days'],
            ]),
            'departments' => Department::orderBy('name')->get(['id', 'name']),
        ]);
    }

    /** The cards at the top of My leave. */
    private function stats(array $stats): array
    {
        $next = $stats['next'];

        return [
            'main_type' => $stats['main']?->name,
            'left' => $stats['left'],
            'pending' => $stats['pending'],
            'pending_days' => $stats['pending_days'],
            'approved' => $stats['approved'],
            'days' => $stats['days'],
            'days_used' => $stats['started_days'],
            'rejected' => $stats['rejected'],
            'next' => $next ? [
                'type' => $next->leaveType?->name,
                'on_leave' => $next->start_date->lte(today()),
                'start_date' => $next->start_date->toDateString(),
                'end_date' => $next->end_date->toDateString(),
            ] : null,
        ];
    }

    public function store(StoreLeaveRequest $request, LeaveService $service)
    {
        $employee = Employee::where('user_id', $request->user()->id)->first();
        abort_unless($employee, 422, 'Your staff record is not set up yet, so leave cannot be requested. Please ask HR to add you as an employee.');

        $data = $request->validated();
        $data['days_requested'] = $service->workingDays($data['start_date'], $data['end_date']);
        $service->assertRequestAllowed($employee, $data);

        $type = LeaveType::find($data['leave_type_id']);
        if ($type?->requires_attachment && ! $request->hasFile('attachment')) {
            throw ValidationException::withMessages(['attachment' => "{$type->name} needs a supporting document, such as a medical certificate or letter. Please attach it."]);
        }

        unset($data['attachment'], $data['remove_attachment']);
        $files = \App\Support\ManyFiles::from($request, 'attachment');
        if ($files) {
            $data['attachment_path'] = $files[0]->store(self::ATTACHMENT_DIR, self::ATTACHMENT_DISK);
        }

        $leave = $employee->leaveRequests()->create($data + ['status' => 'submitted']);
        $leave->keepMoreFiles(array_slice($files, 1), self::ATTACHMENT_DIR);

        return response()->json(['message' => 'Leave request submitted for approval.', 'request' => $this->leave($leave->load('leaveType'))], 201);
    }

    /** Withdraw a request still waiting for approval. */
    public function withdraw(Request $request, LeaveRequest $leave, NotificationDispatcher $notifier)
    {
        $employeeId = Employee::where('user_id', $request->user()->id)->value('id');
        abort_unless($employeeId && (int) $leave->employee_id === (int) $employeeId, 403, 'You can only change your own leave requests.');
        abort_unless($leave->isWithdrawableByEmployee(), 422, 'This leave has been approved. Ask HR to cancel it on the website.');

        $wasSupervisorApproved = $leave->status === LeaveRequest::STATUS_SUPERVISOR_APPROVED;
        $leave->loadMissing(['employee.user', 'employee.supervisor', 'leaveType']);
        $leave->update(['status' => 'cancelled', 'decision_notes' => 'Withdrawn by employee.']);

        $reviewers = $wasSupervisorApproved ? LeaveApprovalAccess::hrUsers() : collect([$leave->employee?->supervisor])->filter();
        $notifier->notifyMany(
            $reviewers->reject(fn ($u) => (int) $u->id === (int) $request->user()->id),
            'leave_withdrawn',
            'Leave request withdrawn',
            ($leave->employee?->user?->name ?? 'A staff member').' withdrew their request for '.($leave->leaveType?->name ?? 'leave')
                .' from '.$leave->start_date->format('d M').' to '.$leave->end_date->format('d M Y').'.',
            route('admin.hr.leave.index'),
            ['leave_request_id' => $leave->id],
            false,
        );

        return response()->json(['message' => 'Leave request withdrawn.', 'request' => $this->leave($leave->fresh('leaveType'))]);
    }

    /* ------------------------------------------------------------ approvals */

    public function approvals(Request $request)
    {
        $user = $request->user();
        abort_unless(LeaveApprovalAccess::canAccess($user), 403, 'Leave approvals are for supervisors, HR and administrators.');

        $items = LeaveApprovalAccess::scope(LeaveRequest::query(), $user)
            ->with(['employee.user', 'leaveType'])
            ->whereIn('status', [...LeaveApprovalAccess::AWAITING_SUPERVISOR, 'supervisor_approved'])
            ->oldest('start_date')->limit(100)->get()
            ->filter(fn ($l) => LeaveApprovalAccess::canSupervisorApprove($user, $l) || LeaveApprovalAccess::canHrApprove($user, $l))
            ->map(fn ($l) => $this->leave($l, $user))
            ->values();

        return response()->json(['is_hr' => LeaveApprovalAccess::isHr($user), 'requests' => $items]);
    }

    public function approve(Request $request, LeaveRequest $leave, LeaveService $service)
    {
        $user = $request->user();

        if (LeaveApprovalAccess::canHrApprove($user, $leave)) {
            try {
                $service->approveFinal($leave);
            } catch (\RuntimeException $e) {
                abort(422, $e->getMessage());
            }

            return response()->json(['message' => 'Leave approved.']);
        }

        abort_unless(LeaveApprovalAccess::canSupervisorApprove($user, $leave), 403, 'This request is not waiting for your approval.');
        $leave->update(['status' => 'supervisor_approved', 'supervisor_approved_by' => $user->id, 'supervisor_approved_at' => now()]);

        return response()->json(['message' => 'Approved. HR gives the final approval.']);
    }

    public function reject(Request $request, LeaveRequest $leave)
    {
        abort_unless(LeaveApprovalAccess::canReject($request->user(), $leave), 403, 'This request is not waiting for your decision.');
        $data = $request->validate(['decision_notes' => ['nullable', 'string', 'max:2000']]);
        $leave->update(['status' => 'rejected', 'decision_notes' => $data['decision_notes'] ?? null]);

        return response()->json(['message' => 'Leave rejected.']);
    }

    private function leave(LeaveRequest $l, ?\App\Models\User $reviewer = null): array
    {
        return [
            'id' => $l->id,
            'type' => $l->leaveType?->name,
            'start_date' => $l->start_date?->toDateString(),
            'end_date' => $l->end_date?->toDateString(),
            'days' => (float) $l->days_requested,
            'reason' => $l->reason,
            'status' => $l->status,
            'status_label' => match ($l->status) {
                'pending', 'submitted' => 'Waiting for supervisor',
                'supervisor_approved' => 'Waiting for HR',
                'hr_approved' => $l->hasCancellationRequest() ? 'Approved (cancellation asked)' : 'Approved',
                'rejected' => 'Rejected',
                'cancelled' => 'Cancelled',
                default => ucfirst(str_replace('_', ' ', (string) $l->status)),
            },
            'decision_notes' => $l->decision_notes,
            'has_attachment' => (bool) $l->attachment_path,
            'can_withdraw' => $reviewer === null && $l->isWithdrawableByEmployee(),
            'employee' => $reviewer ? $l->employee?->user?->name : null,
            'approve_label' => $reviewer ? (LeaveApprovalAccess::canHrApprove($reviewer, $l) ? 'Give final approval' : 'Approve') : null,
            'submitted_at' => $l->created_at?->toIso8601String(),
        ];
    }
}
