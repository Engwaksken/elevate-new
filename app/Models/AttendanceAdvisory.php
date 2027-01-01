<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A supportive message to someone whose verified attendance was below the target. It is not a disciplinary record. */
class AttendanceAdvisory extends Model
{
    public const STATUS_LABELS = ['draft' => 'Draft', 'queued' => 'Being sent', 'sent' => 'Sent', 'failed' => 'Not delivered', 'withdrawn' => 'Withdrawn', 'cancelled' => 'Not sent'];

    protected $fillable = ['attendance_report_id', 'employee_id', 'previous_id', 'body', 'status', 'sent_in_app', 'sent_email', 'attempts', 'claimed_at', 'sent_at', 'read_at', 'withdrawn_at', 'note', 'edited_by'];

    protected $casts = ['sent_in_app' => 'boolean', 'sent_email' => 'boolean', 'claimed_at' => 'datetime', 'sent_at' => 'datetime', 'read_at' => 'datetime', 'withdrawn_at' => 'datetime'];

    public function report(): BelongsTo { return $this->belongsTo(AttendanceReport::class, 'attendance_report_id'); }
    public function employee(): BelongsTo { return $this->belongsTo(Employee::class); }
    public function previous(): BelongsTo { return $this->belongsTo(self::class, 'previous_id'); }

    /** What the staff member can read: everything that reached them, also after it was withdrawn. */
    public function scopeDelivered($query) { return $query->whereNotNull('sent_at'); }
}
