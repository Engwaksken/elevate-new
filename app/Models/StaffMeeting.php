<?php

namespace App\Models;

use App\Support\OperationsAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** A staff meeting and its minutes. Its action points are operations records of the kind "action". */
class StaffMeeting extends Model
{
    public const TYPES = ['All staff', 'Management', 'Department', 'Project', 'Committee', 'Board', 'Other'];

    public const ATTENDANCE = ['present' => 'Present', 'apology' => 'Apology', 'absent' => 'Absent'];

    protected $guarded = ['id'];

    protected $casts = ['starts_at' => 'datetime', 'ends_at' => 'datetime', 'minutes_shared_at' => 'datetime', 'cancelled_at' => 'datetime'];

    public function chair(): BelongsTo { return $this->belongsTo(User::class, 'chair_user_id'); }
    public function secretary(): BelongsTo { return $this->belongsTo(User::class, 'secretary_user_id'); }
    public function actions(): HasMany { return $this->hasMany(OperationsRecord::class)->orderBy('due_date'); }

    public function booking(): HasOne { return $this->hasOne(RoomBooking::class)->whereNull('cancelled_at'); }

    public function attendees(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'staff_meeting_attendees')->withPivot('attendance')->withTimestamps();
    }

    public function hasMinutes(): bool { return filled($this->minutes) || filled($this->minutes_path); }

    public function hasStarted(): bool { return $this->starts_at->lte(now()); }

    /** [label, chip style] */
    public function state(): array
    {
        return match (true) {
            $this->cancelled_at !== null => ['Cancelled', 'background:#f2f4f7;color:#475467'],
            $this->minutes_shared_at !== null => ['Minutes shared', 'background:#dcfae6;color:#05603a'],
            $this->hasMinutes() => ['Minutes in draft', 'background:#fef0c7;color:#93370d'],
            $this->hasStarted() => ['Minutes needed', 'background:#fee4e2;color:#b42318'],
            default => ['Upcoming', 'background:#d1e9ff;color:#1849a9'],
        };
    }

    public function scopeUpcoming(Builder $query): Builder { return $query->whereNull('cancelled_at')->where('starts_at', '>', now()); }

    /** Held, but the minutes are not with the attendees yet. */
    public function scopeMinutesDue(Builder $query): Builder { return $query->whereNull('cancelled_at')->whereNull('minutes_shared_at')->where('starts_at', '<=', now()); }

    /** Operations managers keep every meeting; other staff see the ones they are invited to. */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return OperationsAccess::manages($user) ? $query : $query->whereHas('attendees', fn ($q) => $q->where('users.id', $user->id));
    }

    public function canRecord(User $user): bool
    {
        return in_array((int) $user->id, [(int) $this->chair_user_id, (int) $this->secretary_user_id], true) || OperationsAccess::manages($user);
    }

    /** Draft minutes stay with the people who write them. */
    public function canReadMinutes(User $user): bool { return $this->hasMinutes() && ($this->minutes_shared_at !== null || $this->canRecord($user)); }
}
