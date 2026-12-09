<?php
namespace App\Http\Controllers\HR;

use App\Http\Controllers\Concerns\ExportsTables;
use App\Http\Controllers\Controller;
use App\Http\Requests\HR\StoreLeaveRequest;
use App\Models\Employee;
use App\Models\LeaveBalance;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Services\LeaveService;
use App\Services\NotificationDispatcher;
use App\Support\LeaveApprovalAccess;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class LeaveRequestController extends Controller
{
    use ExportsTables;
    public function index(Request $request)
    {
        $employee=Employee::where('user_id',auth()->id())->first();

        if($employee && $format=$this->exportFormat($request)){
            return $this->exportTable($format,'My Leave Requests',$employee->leaveRequests()->with('leaveType')->latest(),[
                'Leave Type'=>'leaveType.name',
                'Start Date'=>'start_date',
                'End Date'=>'end_date',
                'Days'=>'days_requested',
                'Reason'=>'reason',
                'Status'=>fn($r)=>str_replace('_',' ',(string)$r->status),
                'Decision Notes'=>'decision_notes',
                'Submitted'=>'created_at',
            ],['Employee'=>$employee->employee_number]);
        }

        $leaveTypes=LeaveType::where('is_active',true)->orderBy('name')->get();
        $year=now()->year;

        // Days left per leave type this year: the HR balance when one is set,
        // otherwise the type's default allowance minus approved/pending days.
        $balances=collect();
        if($employee){
            $recorded=LeaveBalance::where('employee_id',$employee->id)->where('year',$year)->get()->keyBy('leave_type_id');
            $taken=$employee->leaveRequests()
                ->whereYear('start_date',$year)
                ->whereNotIn('status',['rejected','cancelled'])
                ->selectRaw('leave_type_id, sum(days_requested) as days')
                ->groupBy('leave_type_id')->pluck('days','leave_type_id');
            $balances=$leaveTypes->mapWithKeys(fn($type)=>[$type->id=>$recorded->has($type->id)
                ? (float)$recorded[$type->id]->remaining
                : ($type->default_days === null ? null : max(0,(float)$type->default_days-(float)($taken[$type->id] ?? 0)))]);
        }

        return view('hr.leave',[
            'employee'=>$employee,
            'leaveTypes'=>$leaveTypes,
            'balances'=>$balances,
            'requests'=>$employee
                ? $employee->leaveRequests()->with('leaveType')->latest()->paginate(15)
                : null,
            'stats'=>$employee ? [
                'pending'=>$employee->leaveRequests()->whereIn('status',['pending','submitted','supervisor_approved'])->count(),
                'approved'=>$employee->leaveRequests()->where('status','hr_approved')->whereYear('start_date',$year)->count(),
                'days'=>(float)$employee->leaveRequests()->where('status','hr_approved')->whereYear('start_date',$year)->sum('days_requested'),
            ] : null,
        ]);
    }

    public function store(StoreLeaveRequest $request, LeaveService $service)
    {
        $employee=Employee::where('user_id',auth()->id())->first();

        if(!$employee){
            return back()->withInput()->with('error','Your staff record is not set up yet, so leave cannot be requested. Please ask HR to add you as an employee.');
        }

        $data=$request->validated();

        $data['days_requested']=$service->workingDays($data['start_date'],$data['end_date']);

        $employee->leaveRequests()->create($data+['status'=>'submitted']);

        return redirect()->route('hr.leave.index')->with('success','Leave request submitted for approval.');
    }

    /** The employee changes a request nobody has approved yet. */
    public function update(StoreLeaveRequest $request, LeaveRequest $leave, LeaveService $service)
    {
        $this->authoriseOwn($leave);

        if (! $leave->isEditableByEmployee()) {
            return back()->with('error', 'This request has already been reviewed, so it can no longer be edited.');
        }

        $data = $request->validated();
        $data['days_requested'] = $service->workingDays($data['start_date'], $data['end_date']);

        if ($data['days_requested'] <= 0) {
            throw ValidationException::withMessages(['end_date' => 'The leave must include at least one working day.']);
        }

        $leave->update($data);

        return redirect()->route('hr.leave.index')->with('success', 'Leave request updated.');
    }

    /**
     * Withdraw a request that is still waiting for approval, or ask HR to
     * cancel one that has been approved (HR decides; the leave stays approved
     * until then).
     */
    public function cancel(Request $request, LeaveRequest $leave, NotificationDispatcher $notifier)
    {
        $this->authoriseOwn($leave);

        $data = $request->validate(['cancellation_reason' => ['nullable', 'string', 'max:2000']]);
        $reason = trim((string) ($data['cancellation_reason'] ?? '')) ?: null;
        $leave->loadMissing(['employee.user', 'employee.supervisor', 'leaveType']);
        $name = $leave->employee?->user?->name ?? 'A staff member';
        $what = ($leave->leaveType?->name ?? 'Leave').' from '.$leave->start_date->format('d M').' to '.$leave->end_date->format('d M Y');

        if ($leave->isWithdrawableByEmployee()) {
            $wasSupervisorApproved = $leave->status === LeaveRequest::STATUS_SUPERVISOR_APPROVED;
            $leave->update(['status' => 'cancelled', 'decision_notes' => $reason ? 'Withdrawn by employee: '.$reason : 'Withdrawn by employee.']);

            // Whoever was going to review it next no longer needs to.
            $reviewers = $wasSupervisorApproved ? LeaveApprovalAccess::hrUsers() : collect([$leave->employee?->supervisor])->filter();
            $notifier->notifyMany(
                $reviewers->reject(fn ($u) => (int) $u->id === (int) auth()->id()),
                'leave_withdrawn',
                'Leave request withdrawn',
                "{$name} withdrew their request for {$what}.",
                route('admin.hr.leave.index'),
                ['leave_request_id' => $leave->id],
                false,
            );

            return redirect()->route('hr.leave.index')->with('success', 'Leave request withdrawn.');
        }

        if (! $leave->canRequestCancellation()) {
            return back()->with('error', $leave->hasCancellationRequest()
                ? 'You have already asked HR to cancel this leave.'
                : 'This leave can no longer be cancelled.');
        }

        $leave->update(['cancellation_requested_at' => now(), 'cancellation_reason' => $reason]);

        $recipients = LeaveApprovalAccess::hrUsers()
            ->push($leave->employee?->supervisor)
            ->filter()
            ->unique('id')
            ->reject(fn ($u) => (int) $u->id === (int) auth()->id());

        $notifier->notifyMany(
            $recipients,
            'leave_cancellation_requested',
            'Leave cancellation requested',
            "{$name} asked to cancel their approved {$what}.".($reason ? " Reason: {$reason}" : ''),
            route('admin.hr.leave.index', ['status' => 'cancellation_requested']),
            ['leave_request_id' => $leave->id],
        );

        return redirect()->route('hr.leave.index')->with('success', 'Cancellation request sent to HR. Your leave stays approved until HR responds.');
    }

    private function authoriseOwn(LeaveRequest $leave): void
    {
        $employeeId = Employee::where('user_id', auth()->id())->value('id');
        abort_unless($employeeId && (int) $leave->employee_id === (int) $employeeId, 403, 'You can only change your own leave requests.');
    }
}
