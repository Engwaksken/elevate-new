<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** HR's decision about one day. The clock times stay as they were; a decision is revoked, not edited. */
class AttendanceAdjustment extends Model
{
    public const KINDS = ['times' => 'Clock times', 'present' => 'At work, device problem', 'fieldwork' => 'Fieldwork', 'travel' => 'Official travel', 'excused' => 'Excused', 'absent' => 'Absent'];

    protected $fillable = ['employee_id', 'date', 'kind', 'start_time', 'end_time', 'reason', 'original', 'attendance_correction_id', 'created_by', 'revoked_by', 'revoked_at'];

    protected $casts = ['date' => 'date', 'original' => 'array', 'revoked_at' => 'datetime'];

    public function employee(): BelongsTo { return $this->belongsTo(Employee::class); }
    public function creator(): BelongsTo { return $this->belongsTo(User::class, 'created_by'); }
}
