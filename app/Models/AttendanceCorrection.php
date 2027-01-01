<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A staff member's request to correct one of their days. */
class AttendanceCorrection extends Model
{
    protected $fillable = ['employee_id', 'date', 'kind', 'start_time', 'end_time', 'reason', 'status', 'decided_by', 'decided_at', 'decision_note'];

    protected $casts = ['date' => 'date', 'decided_at' => 'datetime'];

    public function employee(): BelongsTo { return $this->belongsTo(Employee::class); }
    public function decider(): BelongsTo { return $this->belongsTo(User::class, 'decided_by'); }
}
