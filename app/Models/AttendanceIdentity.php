<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** The number a person has on the clocking device. */
class AttendanceIdentity extends Model
{
    protected $fillable = ['device_user_id', 'employee_id', 'starts_on', 'ends_on', 'created_by'];

    protected $casts = ['starts_on' => 'date', 'ends_on' => 'date'];

    public function employee(): BelongsTo { return $this->belongsTo(Employee::class); }
}
