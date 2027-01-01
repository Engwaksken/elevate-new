<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A complaint a staff member raises with HR or the Executive Director. */
class StaffComplaint extends Model
{
    use \App\Models\Concerns\HasMoreFiles;
    public const RECIPIENTS = [
        'hr' => 'HR',
        'executive_director' => 'Executive Director',
    ];

    public const CATEGORIES = [
        'Workplace conduct', 'Harassment or bullying', 'Discrimination', 'Pay and benefits',
        'Working conditions', 'Management or supervision', 'Health and safety', 'Other',
    ];

    public const STATUSES = [
        'submitted' => 'Submitted',
        'in_review' => 'Being looked into',
        'resolved' => 'Resolved',
        'closed' => 'Closed',
    ];

    protected $fillable = ['reference', 'user_id', 'recipient', 'category', 'subject', 'details', 'attachment_path', 'status', 'response', 'responded_by', 'responded_at'];

    protected $casts = ['responded_at' => 'datetime'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function responder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'responded_by');
    }

    public function recipientLabel(): string
    {
        return self::RECIPIENTS[$this->recipient] ?? $this->recipient;
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? ucfirst($this->status);
    }

    public function isOpen(): bool
    {
        return in_array($this->status, ['submitted', 'in_review'], true);
    }
}
