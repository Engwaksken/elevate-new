<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class LeaveRequest extends Model
{
    use \App\Models\Concerns\HasMoreFiles;
    protected $fillable=['employee_id','leave_type_id','start_date','end_date','days_requested','reason','handover_user_id','attachment_path','status','supervisor_approved_by','supervisor_approved_at','hr_approved_by','hr_approved_at','decision_notes','cancellation_requested_at','cancellation_reason'];
    protected $casts=['start_date'=>'date','end_date'=>'date','days_requested'=>'decimal:2','supervisor_approved_at'=>'datetime','hr_approved_at'=>'datetime','cancellation_requested_at'=>'datetime'];
    public function employee(){ return $this->belongsTo(Employee::class); }
    public function leaveType(){ return $this->belongsTo(LeaveType::class); }
    public const STATUS_PENDING = 'pending';
    public const STATUS_SUBMITTED = 'submitted';
    public const STATUS_SUPERVISOR_APPROVED = 'supervisor_approved';
    public const STATUS_HR_APPROVED = 'hr_approved';
    public const STATUS_REJECTED = 'rejected';
    public const PENDING_STATUSES = ['pending', 'submitted'];
    public function scopePending($query) { return $query->whereIn('status', self::PENDING_STATUSES); }
    public function isPending(): bool { return in_array($this->status, self::PENDING_STATUSES, true); }

    /** The employee may still change dates, type and reason (nobody has approved yet). */
    public function isEditableByEmployee(): bool { return $this->isPending(); }

    /** The employee may withdraw it directly: no days have been taken from the balance yet. */
    public function isWithdrawableByEmployee(): bool
    {
        return in_array($this->status, [...self::PENDING_STATUSES, self::STATUS_SUPERVISOR_APPROVED], true);
    }

    /** Approved leave that has not ended yet can only be cancelled through HR. */
    public function canRequestCancellation(): bool
    {
        return $this->status === self::STATUS_HR_APPROVED
            && $this->cancellation_requested_at === null
            && $this->end_date !== null
            && $this->end_date->copy()->endOfDay()->isFuture();
    }

    public function hasCancellationRequest(): bool
    {
        return $this->status === self::STATUS_HR_APPROVED && $this->cancellation_requested_at !== null;
    }
}
