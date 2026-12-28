<?php

namespace App\Models;

use App\Support\OperationsAccess;
use App\Support\PlanningAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One piece of operations work that has no register of its own: an administration request, a
 * compliance obligation, a follow-up action or an IT check. Purchases, leave, assets, IT tickets
 * and risks stay in their own modules.
 *
 * submitted -> in_progress -> completed -> closed; returned and rejected at the decision; cancelled keeps its history.
 */
class OperationsRecord extends Model
{
    /** kind => [label, reference prefix, categories] */
    public const KINDS = [
        'admin' => ['Administration request', 'ADM', ['Facilities', 'Utilities', 'Security', 'Maintenance', 'Travel', 'Logistics', 'Other']],
        'obligation' => ['Compliance obligation', 'CMP', ['Permit or licence', 'Statutory return', 'Donor report', 'Contract or agreement', 'Insurance', 'Policy review', 'Audit action', 'Other']],
        'action' => ['Management action', 'ACT', ['Management decision', 'Meeting action', 'Board decision', 'Corrective action', 'Audit action', 'Other']],
        'it' => ['IT check', 'ITC', ['Backup check', 'Restore test', 'Outage', 'Security check']],
    ];

    public const PRIORITIES = ['low' => 'Low', 'normal' => 'Normal', 'high' => 'High', 'urgent' => 'Urgent'];

    public const STATUSES = ['submitted' => 'Awaiting decision', 'returned' => 'Returned', 'in_progress' => 'In progress', 'completed' => 'Awaiting check', 'closed' => 'Closed', 'rejected' => 'Rejected', 'cancelled' => 'Cancelled'];

    public const OPEN = ['submitted', 'returned', 'in_progress'];

    public const RECURRENCE = ['monthly' => 1, 'quarterly' => 3, 'yearly' => 12];

    protected $guarded = ['id'];

    protected $attributes = ['status' => 'submitted', 'priority' => 'normal', 'currency' => 'UGX', 'needs_approval' => false, 'escalation_level' => 0];

    protected $casts = ['due_date' => 'date', 'travel_from' => 'date', 'travel_to' => 'date', 'needs_approval' => 'boolean', 'estimated_cost' => 'decimal:2', 'actual_cost' => 'decimal:2',
        'approved_at' => 'datetime', 'completed_at' => 'datetime', 'closed_at' => 'datetime', 'reminded_at' => 'datetime', 'escalation_level' => 'integer', 'downtime_minutes' => 'integer'];

    public function owner(): BelongsTo { return $this->belongsTo(User::class, 'owner_user_id'); }
    public function requester(): BelongsTo { return $this->belongsTo(User::class, 'requester_user_id'); }
    public function branch(): BelongsTo { return $this->belongsTo(Branch::class); }
    public function department(): BelongsTo { return $this->belongsTo(Department::class); }
    public function meeting(): BelongsTo { return $this->belongsTo(StaffMeeting::class, 'staff_meeting_id'); }
    /** The work plan deliverable an action serves. */
    public function deliverable(): BelongsTo { return $this->belongsTo(Activity::class, 'activity_id'); }
    public function events(): HasMany { return $this->hasMany(OperationsRecordEvent::class)->latest('id'); }

    public function kindLabel(): string { return self::KINDS[$this->kind][0] ?? $this->kind; }

    public function isOpen(): bool { return in_array($this->status, self::OPEN, true); }

    public function isOverdue(): bool { return $this->isOpen() && $this->due_date->lt(today()); }

    public function statusLabel(): string { return $this->isOverdue() ? 'Overdue' : (self::STATUSES[$this->status] ?? $this->status); }

    public function scopeOpen(Builder $query): Builder { return $query->whereIn('status', self::OPEN); }

    public function scopeOverdue(Builder $query): Builder { return $query->whereIn('status', self::OPEN)->whereDate('due_date', '<', today()); }

    /** Managers see everything, the IT lead all IT checks, department leads their department, plan monitors the actions linked to a plan, everyone else their own. */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if (OperationsAccess::manages($user)) {
            return $query;
        }

        return $query->where(function ($q) use ($user) {
            $q->where('owner_user_id', $user->id)->orWhere('requester_user_id', $user->id)
                ->orWhereIn('department_id', OperationsAccess::headedDepartments($user));
            if (OperationsAccess::handlesIt($user)) {
                $q->orWhere('kind', 'it');
            }
            // People who follow the plans read the actions that serve them.
            if (PlanningAccess::monitors($user) && ! OperationsAccess::boardOnly($user)) {
                $q->orWhere(fn ($w) => $w->where('kind', 'action')->whereNotNull('activity_id'));
            }
        });
    }

    /** Decides, assigns and checks: a manager, the IT lead for IT checks, or the lead of the record's department. */
    public function handledBy(User $user): bool
    {
        return OperationsAccess::manages($user)
            || ($this->kind === 'it' && OperationsAccess::handlesIt($user))
            || ($this->department_id && in_array((int) $this->department_id, OperationsAccess::headedDepartments($user), true));
    }

    /** Nobody approves their own request. */
    public function canDecide(User $user): bool
    {
        return $this->status === 'submitted' && $this->handledBy($user) && ! ($this->needs_approval && (int) $this->requester_user_id === (int) $user->id);
    }

    /** Nobody checks work they completed themselves. */
    public function canVerify(User $user): bool
    {
        return $this->status === 'completed' && (int) $this->completed_by !== (int) $user->id && (int) $this->owner_user_id !== (int) $user->id
            && ($this->handledBy($user) || (int) $this->requester_user_id === (int) $user->id);
    }

    public function canWork(User $user): bool
    {
        return $this->status === 'in_progress' && ((int) $this->owner_user_id === (int) $user->id || $this->handledBy($user));
    }

    /** Reading a record is not enough to write on it. */
    public function canNote(User $user): bool
    {
        return ! in_array($this->status, ['closed', 'rejected', 'cancelled'], true)
            && ($this->handledBy($user) || in_array((int) $user->id, [(int) $this->owner_user_id, (int) $this->requester_user_id], true));
    }

    public function canLink(User $user): bool
    {
        return $this->kind === 'action' && $this->canNote($user) && ($this->handledBy($user) || (int) $this->requester_user_id === (int) $user->id);
    }

    public static function nextReference(string $kind): string
    {
        $stem = self::KINDS[$kind][1].'-'.now()->year.'-';
        $highest = self::where('reference', 'like', $stem.'%')->pluck('reference')->map(fn ($r) => (int) substr($r, strlen($stem)))->max() ?? 0;

        return $stem.str_pad((string) ($highest + 1), 4, '0', STR_PAD_LEFT);
    }

    public function log(?User $by, string $action, ?string $note = null, array $file = []): OperationsRecordEvent
    {
        return $this->events()->create(['user_id' => $by?->id, 'action' => $action, 'note' => $note] + $file);
    }
}
