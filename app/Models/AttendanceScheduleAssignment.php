<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** The working pattern of one person from a date on. */
class AttendanceScheduleAssignment extends Model
{
    protected $fillable = ['employee_id', 'attendance_schedule_id', 'starts_on'];

    protected $casts = ['starts_on' => 'date'];

    public function employee(): BelongsTo { return $this->belongsTo(Employee::class); }
    public function schedule(): BelongsTo { return $this->belongsTo(AttendanceSchedule::class, 'attendance_schedule_id'); }
}
