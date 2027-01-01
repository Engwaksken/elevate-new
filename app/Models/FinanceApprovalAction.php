<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use LogicException;

/** One step in the approval history of a refund, purchase request or concept note. Never edited or deleted. */
class FinanceApprovalAction extends Model
{
    public const UPDATED_AT = null;

    public const LABELS = [
        'submitted' => 'Submitted', 'reviewed' => 'Reviewed and recommended', 'approved' => 'Approved by Finance',
        'authorized' => 'Authorized by the Executive Director', 'returned' => 'Returned for correction', 'rejected' => 'Rejected',
        'department_reviewed' => 'Department review', 'renewal_requested' => 'New authorization requested',
        'paid' => 'Payment recorded', 'payment_reversed' => 'Payment reversed', 'discrepancy_justified' => 'Difference explained by Finance',
    ];

    protected $fillable = ['subject_type', 'subject_id', 'terms_version', 'action', 'stage', 'from_status', 'to_status', 'user_id', 'actor_name', 'actor_role', 'comments', 'visible_to_requester', 'amount', 'currency'];

    protected $casts = ['visible_to_requester' => 'boolean', 'amount' => 'decimal:2'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Approval history cannot be changed.'));
        static::deleting(fn () => throw new LogicException('Approval history cannot be deleted.'));
    }

    public function subject(): MorphTo { return $this->morphTo(); }
    public function user(): BelongsTo { return $this->belongsTo(User::class); }

    public function label(): string
    {
        return self::LABELS[$this->action] ?? ucfirst(str_replace('_', ' ', $this->action));
    }
}
