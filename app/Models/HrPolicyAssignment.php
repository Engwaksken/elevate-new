<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One staff member's copy of a policy: when they opened it, the signed copy
 * they returned (acknowledged_at = when they signed) and HR's decision on it.
 */
class HrPolicyAssignment extends Model
{
    public const STATUSES = [
        'pending' => 'Not signed',
        'submitted' => 'Awaiting HR approval',
        'approved' => 'Approved',
        'returned' => 'Sign again',
    ];

    private const CHIPS = ['pending' => 'draft', 'submitted' => 'on_hold', 'approved' => 'active', 'returned' => 'cancelled'];

    protected $fillable = [
        'policy_id', 'user_id', 'assigned_by', 'due_date', 'status', 'viewed_at', 'acknowledged_at', 'signed_path', 'signed_name',
        'reviewed_by', 'reviewed_at', 'review_note', 'reminders_sent', 'last_reminded_at',
    ];

    protected $attributes = ['status' => 'pending'];

    protected $casts = [
        'due_date' => 'date',
        'viewed_at' => 'datetime',
        'acknowledged_at' => 'datetime',
        'reviewed_at' => 'datetime',
        'last_reminded_at' => 'datetime',
    ];

    public function policy() { return $this->belongsTo(HrPolicy::class, 'policy_id'); }
    public function user() { return $this->belongsTo(User::class); }
    public function reviewer() { return $this->belongsTo(User::class, 'reviewed_by'); }

    public function statusLabel(): string { return self::STATUSES[$this->status] ?? ucfirst($this->status); }
    public function chip(): string { return self::CHIPS[$this->status] ?? 'draft'; }
    public function isOverdue(): bool { return ! $this->acknowledged_at && $this->due_date !== null && $this->due_date->endOfDay()->isPast(); }
}
