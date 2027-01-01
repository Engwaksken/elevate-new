<?php

namespace App\Http\Controllers\Admin\HR;

use App\Http\Controllers\Admin\Concerns\BulkDeletesRecords;
use App\Http\Controllers\Concerns\ExportsTables;
use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Services\LeaveService;
use App\Services\NotificationDispatcher;
use App\Support\LeaveApprovalAccess as Access;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Leave approvals: supervisors see and decide on their own team's requests;
 * HR and administrators see everything and give final approval, reject,
 * edit and cancel (rules in App\Support\LeaveApprovalAccess).
 */
class LeaveApprovalController extends Controller
{
    use ExportsTables;
    use BulkDeletesRecords;

    public const STATUSES = ['pending', 'submitted', 'supervisor_approved', 'hr_approved', 'rejected', 'cancelled'];

    protected function bulkDeleteModel(): string
    {
        return LeaveRequest::class;
    }

    public function index(Request $request)
    {
        $user = $request->user();
        abort_unless(Access::canAccess($user), 403, 'Leave approvals are for supervisors, HR and administrators.');

        $visible = fn () => Access::scope(LeaveRequest::query(), $user);
        $query = $visible()->with(['employee.user', 'employee.supervisor', 'leaveType'])
            ->orderBy(Employee::nameOf('leave_requests.employee_id'))->latest()->latest('id'); // by name, each person's newest first

        if ($search = trim((string) $request->get('search'))) {
            $query->whereHas('employee.user', fn ($u) => $u
                ->where('name', 'like', "%{$search}%")
                ->orWhere('email', 'like', "%{$search}%"));
        }

        if ($request->get('status') === 'cancellation_requested') {
            $query->where('status', 'hr_approved')->whereNotNull('cancellation_requested_at');
        } elseif (in_array($status = $request->get('status'), self::STATUSES, true)) {
            // "Awaiting supervisor" covers both stored values.
            in_array($status, Access::AWAITING_SUPERVISOR, true)
                ? $query->whereIn('status', Access::AWAITING_SUPERVISOR)
                : $query->where('status', $status);
        }

        if ($format = $this->exportFormat($request)) {
            $no = 0;

            return $this->exportTable($format, 'Leave Requests', $query, [
                'No.' => function () use (&$no) { return ++$no; },
                'Employee' => 'employee.user.name',
                'Employee No.' => 'employee.employee_number',
                'Leave Type' => 'leaveType.name',
                'Start Date' => 'start_date',
                'End Date' => 'end_date',
                'Days' => 'days_requested',
                'Reason' => 'reason',
                'Status' => fn ($r) => self::statusLabel($r->status).($r->hasCancellationRequest() ? ' (cancellation requested)' : ''),
                'Cancellation reason' => 'cancellation_reason',
                'Supervisor Approved' => 'supervisor_approved_at',
                'HR Approved' => 'hr_approved_at',
                'Decision Notes' => 'decision_notes',
                'Submitted' => 'created_at',
            ]);
        }

        $perPage = in_array((int) $request->get('per_page'), [10, 25, 50, 100], true) ? (int) $request->get('per_page') : 25;

        return view('admin.hr.leave.index', [
            'requests' => $query->paginate($perPage)->withQueryString(),
            'leaveTypes' => LeaveType::where('is_active', true)->orderBy('name')->get(),
            'isHr' => Access::isHr($user),
            'stats' => [
                'total' => $visible()->count(),
                'awaiting_supervisor' => $visible()->whereIn('status', Access::AWAITING_SUPERVISOR)->count(),
                'awaiting_hr' => $visible()->where('status', 'supervisor_approved')->count(),
                'approved' => $visible()->where('status', 'hr_approved')->count(),
                'cancellation_requested' => $visible()->where('status', 'hr_approved')->whereNotNull('cancellation_requested_at')->count(),
            ],
        ]);
    }

    public function supervisorApprove(Request $request, LeaveRequest $leave)
    {
        abort_unless(Access::canSupervisorApprove($request->user(), $leave), 403);

        $leave->update([
            'status' => 'supervisor_approved',
            'supervisor_approved_by' => $request->user()->id,
            'supervisor_approved_at' => now(),
        ]);

        return back()->with('success', 'Supervisor approval recorded. HR gives the final approval.');
    }

    public function hrApprove(Request $request, LeaveRequest $leave, LeaveService $service)
    {
        abort_unless(Access::canHrApprove($request->user(), $leave), 403);

        try {
            $service->approveFinal($leave);
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Leave approved.');
    }

    public function reject(Request $request, LeaveRequest $leave)
    {
        abort_unless(Access::canReject($request->user(), $leave), 403);

        $data = $request->validate(['decision_notes' => ['nullable', 'string', 'max:2000']]);

        $leave->update([
            'status' => 'rejected',
            'decision_notes' => $data['decision_notes'] ?? null,
        ]);

        return back()->with('success', 'Leave rejected.');
    }

    /** HR corrects type, dates, reason or notes before final approval. */
    public function update(Request $request, LeaveRequest $leave, LeaveService $service)
    {
        abort_unless(Access::canEdit($request->user(), $leave), 403);

        $data = $request->validate([
            'leave_type_id' => ['required', 'exists:leave_types,id'],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'reason' => ['nullable', 'string', 'max:2000'],
            'decision_notes' => ['nullable', 'string', 'max:2000'],
            'leave_id' => ['nullable'],
        ]);
        unset($data['leave_id']);

        $type = LeaveType::findOrFail($data['leave_type_id']);
        if ($type->excludes($leave->employee?->gender())) {
            throw ValidationException::withMessages(['leave_type_id' => "{$type->name} is for {$type->gender} staff only."]);
        }

        $data['days_requested'] = $service->workingDays($data['start_date'], $data['end_date']);
        if ($data['days_requested'] <= 0) {
            throw ValidationException::withMessages(['end_date' => 'The leave must include at least one working day.']);
        }

        $leave->update($data);

        return back()->with('success', 'Leave request updated.');
    }

    /** HR cancels an approved request; its days return to the balance. */
    public function cancel(Request $request, LeaveRequest $leave, LeaveService $service, NotificationDispatcher $notifier)
    {
        abort_unless(Access::canCancel($request->user(), $leave), 403);

        $data = $request->validate(['decision_notes' => ['nullable', 'string', 'max:2000']]);
        $requested = $leave->hasCancellationRequest();
        $service->cancelApproved($leave, $data['decision_notes'] ?? null);

        $this->tellEmployee($leave, $notifier, 'leave_cancelled',
            $requested ? 'Leave cancellation approved' : 'Your approved leave was cancelled',
            ($requested ? 'HR approved your request to cancel ' : 'HR cancelled your ').$this->describe($leave).'. The days are back in your balance.'
                .(! empty($data['decision_notes']) ? ' Note: '.$data['decision_notes'] : ''));

        return back()->with('success', $requested
            ? 'Cancellation approved and the days returned to the balance.'
            : 'Approved leave cancelled and the days returned to the balance.');
    }

    /** HR keeps the leave approved and turns down the employee's cancellation request. */
    public function declineCancellation(Request $request, LeaveRequest $leave, NotificationDispatcher $notifier)
    {
        abort_unless(Access::canDecideCancellation($request->user(), $leave), 403);

        $data = $request->validate(['decision_notes' => ['nullable', 'string', 'max:2000']]);
        $note = trim((string) ($data['decision_notes'] ?? ''));

        $leave->update([
            'cancellation_requested_at' => null,
            'cancellation_reason' => null,
            'decision_notes' => $note !== '' ? 'Cancellation declined: '.$note : $leave->decision_notes,
        ]);

        $this->tellEmployee($leave, $notifier, 'leave_cancellation_declined', 'Leave cancellation declined',
            'HR kept your '.$this->describe($leave).' approved.'.($note !== '' ? ' Note: '.$note : ''));

        return back()->with('success', 'Cancellation request declined. The leave stays approved.');
    }

    private function describe(LeaveRequest $leave): string
    {
        $leave->loadMissing('leaveType');

        return ($leave->leaveType?->name ?? 'leave').' from '.$leave->start_date->format('d M').' to '.$leave->end_date->format('d M Y');
    }

    private function tellEmployee(LeaveRequest $leave, NotificationDispatcher $notifier, string $type, string $title, string $message): void
    {
        $user = $leave->loadMissing('employee.user')->employee?->user;
        if ($user && (int) $user->id !== (int) auth()->id()) {
            $notifier->notify($user, $type, $title, $message, route('hr.leave.index'), ['leave_request_id' => $leave->id]);
        }
    }

    public static function statusLabel(?string $status): string
    {
        return match ($status) {
            'pending', 'submitted' => 'Awaiting supervisor',
            'supervisor_approved' => 'Awaiting HR',
            'hr_approved' => 'Approved',
            default => ucfirst(str_replace('_', ' ', (string) $status)),
        };
    }
}
