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
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class LeaveRequestController extends Controller
{
    private const ATTACHMENT_DISK = 'local';
    private const ATTACHMENT_DIR = 'leave-attachments';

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

        $leaveTypes=app(LeaveService::class)->availableTypes($employee);
        $year=now()->year;

        // Days left per leave type this year: the HR balance when one is set,
        // otherwise the type's default allowance minus approved/pending days.
        $balances=collect();
        if($employee){
            $service=app(LeaveService::class);
            $balances=$leaveTypes->mapWithKeys(fn($type)=>[$type->id=>$service->remaining($employee,$type,$year)]);
        }

        return view('hr.leave',[
            'employee'=>$employee,
            'leaveTypes'=>$leaveTypes,
            'genderNotice'=>$employee ? app(LeaveService::class)->genderNotice($employee) : null,
            'balances'=>$balances,
            'requests'=>$employee
                ? $employee->leaveRequests()->with('leaveType')->latest()->paginate(15)
                : null,
            'stats'=>$employee ? $this->stats($employee,$leaveTypes,$balances,$year) : null,
        ]);
    }

    /** Figures for the cards at the top of My Leave. */
    private function stats(Employee $employee,$leaveTypes,$balances,int $year): array
    {
        $thisYear=$employee->leaveRequests()->whereYear('start_date',$year)->get(['id','status','start_date','days_requested']);
        $approved=$thisYear->where('status','hr_approved');
        $pending=$employee->leaveRequests()->whereIn('status',['pending','submitted','supervisor_approved'])->get(['id','days_requested']);

        // Annual leave is the balance people ask about; otherwise the first type with a limit.
        $limited=$leaveTypes->filter(fn($type)=>($balances[$type->id] ?? null)!==null);
        $main=$limited->first(fn($type)=>str_contains(strtolower($type->name),'annual')) ?? $limited->first();

        return [
            'main'=>$main,
            'left'=>$main ? (float)$balances[$main->id] : null,
            'pending'=>$pending->count(),
            'pending_days'=>(float)$pending->sum('days_requested'),
            'approved'=>$approved->count(),
            'days'=>(float)$approved->sum('days_requested'),
            'started_days'=>(float)$approved->filter(fn($l)=>$l->start_date->lte(today()))->sum('days_requested'),
            'rejected'=>$thisYear->where('status','rejected')->count(),
            'next'=>$employee->leaveRequests()->with('leaveType')->where('status','hr_approved')
                ->whereDate('end_date','>=',today())->orderBy('start_date')->first(),
        ];
    }

    public function store(StoreLeaveRequest $request, LeaveService $service)
    {
        $employee=Employee::where('user_id',auth()->id())->first();

        if(!$employee){
            return back()->withInput()->with('error','Your staff record is not set up yet, so leave cannot be requested. Please ask HR to add you as an employee.');
        }

        $data=$request->validated();

        $data['days_requested']=$service->workingDays($data['start_date'],$data['end_date']);
        $service->assertRequestAllowed($employee,$data);
        $this->assertAttachment($request, $data);

        $data = $this->withoutFileFields($data);
        if ($request->hasFile('attachment')) {
            $data['attachment_path'] = $request->file('attachment')->store(self::ATTACHMENT_DIR, self::ATTACHMENT_DISK);
        }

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

        $service->assertRequestAllowed($leave->employee, $data, $leave->id);
        $removing = $request->boolean('remove_attachment') && ! $request->hasFile('attachment');
        $this->assertAttachment($request, $data, $removing ? null : $leave->attachment_path);

        $old = $leave->attachment_path;
        $data = $this->withoutFileFields($data);
        if ($request->hasFile('attachment')) {
            $data['attachment_path'] = $request->file('attachment')->store(self::ATTACHMENT_DIR, self::ATTACHMENT_DISK);
        } elseif ($removing) {
            $data['attachment_path'] = null;
        }

        $leave->update($data);

        if ($old && $old !== $leave->attachment_path) {
            Storage::disk(self::ATTACHMENT_DISK)->delete($old);
        }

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

    /** The supporting document: the employee, their supervisor, HR and administrators. */
    public function attachment(LeaveRequest $leave)
    {
        $user = auth()->user();
        $ownerId = $leave->employee?->user_id;
        abort_unless(
            (int) $ownerId === (int) $user->id || LeaveApprovalAccess::isHr($user) || LeaveApprovalAccess::supervises($user, $leave),
            403,
            'You cannot open this document.'
        );
        abort_unless($leave->attachment_path && Storage::disk(self::ATTACHMENT_DISK)->exists($leave->attachment_path), 404);

        $extension = pathinfo($leave->attachment_path, PATHINFO_EXTENSION);
        $name = \Illuminate\Support\Str::slug(($leave->employee?->user?->name ?? 'staff').' '.($leave->leaveType?->name ?? 'leave').' '.$leave->start_date->format('Y-m-d')).'.'.$extension;

        return Storage::disk(self::ATTACHMENT_DISK)->response($leave->attachment_path, $name, [
            'X-Content-Type-Options' => 'nosniff',
        ], in_array(strtolower($extension), ['pdf', 'jpg', 'jpeg', 'png'], true) ? 'inline' : 'attachment');
    }

    /** Leave types marked "needs a supporting document" must have one. */
    private function assertAttachment(Request $request, array $data, ?string $existing = null): void
    {
        $type = LeaveType::find($data['leave_type_id']);
        if ($type?->requires_attachment && ! $request->hasFile('attachment') && ! $existing) {
            throw ValidationException::withMessages([
                'attachment' => "{$type->name} needs a supporting document, such as a medical certificate or letter. Please attach it.",
            ]);
        }
    }

    private function withoutFileFields(array $data): array
    {
        unset($data['attachment'], $data['remove_attachment']);

        return $data;
    }

    private function authoriseOwn(LeaveRequest $leave): void
    {
        $employeeId = Employee::where('user_id', auth()->id())->value('id');
        abort_unless($employeeId && (int) $leave->employee_id === (int) $employeeId, 403, 'You can only change your own leave requests.');
    }
}
