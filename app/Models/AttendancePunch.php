<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;

/** A time the device recorded. The time itself is never changed; only whose it is can be set. */
class AttendancePunch extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['attendance_import_id', 'device_user_id', 'employee_id', 'punched_at', 'direction', 'device'];

    protected $casts = ['punched_at' => 'datetime'];

    protected static function booted(): void
    {
        static::updating(fn (self $punch) => $punch->isDirty(['device_user_id', 'punched_at', 'direction']) ? throw new LogicException('Clock times cannot be changed. Record a correction instead.') : null);
        static::deleting(fn () => throw new LogicException('Clock times cannot be deleted.'));
    }
}
