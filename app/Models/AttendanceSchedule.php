<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A working pattern: which days, from when to when. A pattern with no days means attendance is not measured. */
class AttendanceSchedule extends Model
{
    protected $fillable = ['name', 'days', 'grace_minutes', 'break_minutes', 'minimum_minutes', 'flexible', 'is_default'];

    protected $casts = ['days' => 'array', 'flexible' => 'boolean', 'is_default' => 'boolean'];

    public function assignments(): HasMany { return $this->hasMany(AttendanceScheduleAssignment::class); }
}
