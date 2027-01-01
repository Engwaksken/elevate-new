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
    use \App\Models\Concerns\HasMoreFiles;
    public const TYPES = ['All staff', 'Management', 'Department', 'Project', 'Committee', 'Board', 'Other'];

    public const ATTENDANCE = ['present' => 'Present', 'apology' => 'Apology', 'absent' => 'Absent'];

    /** ISO weekday => short name, Monday first. */
    public const DAYS = [1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat', 7 => 'Sun'];

    /** The most dates one series may hold, and how far ahead it may run. */
    public const MAX_REPEATS = 100;

    public const MAX_REPEAT_DAYS = 366;

    protected $guarded = ['id'];

    protected $casts = ['starts_at' => 'datetime', 'ends_at' => 'datetime', 'minutes_shared_at' => 'datetime', 'cancelled_at' => 'datetime', 'repeat_until' => 'date', 'locks_calendar' => 'boolean'];

    public function chair(): BelongsTo { return $this->belongsTo(User::class, 'chair_user_id'); }
    public function secretary(): BelongsTo { return $this->belongsTo(User::class, 'secretary_user_id'); }
    public function actions(): HasMany { return $this->hasMany(OperationsRecord::class)->orderBy('due_date'); }

    public function booking(): HasOne { return $this->hasOne(RoomBooking::class)->whereNull('cancelled_at'); }

    public function attendees(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'staff_meeting_attendees')->withPivot('attendance')->withTimestamps();
    }

    /** The other dates of a weekly meeting, this one included. */
    public function series(): HasMany { return $this->hasMany(self::class, 'series_id', 'series_id'); }

    public function isRepeating(): bool { return filled($this->series_id); }

    /** @return list<int> ISO weekdays */
    public function repeatDays(): array
    {
        return array_values(array_filter(array_map('intval', explode(',', (string) $this->repeat_days)), fn ($d) => isset(self::DAYS[$d])));
    }

    /** "Every Mon and Thu until 31 Mar 2027" */
    public function repeatLabel(): ?string
    {
        if (! $this->isRepeating()) {
            return null;
        }
        $days = array_map(fn ($d) => self::DAYS[$d], $this->repeatDays());
        $last = array_pop($days);

        return 'Every '.($days ? implode(', ', $days).' and ' : '').$last.($this->repeat_until ? ' until '.$this->repeat_until->format('d M Y') : '');
    }

    /** A meeting without an end time holds the calendar for an hour. */
    public function endsAt(): \Carbon\CarbonInterface { return $this->ends_at ?? $this->starts_at->copy()->addHour(); }

    /**
     * Meetings that lock the calendar of any of these people during any of these times.
     *
     * @param  list<int>  $people
     * @param  list<array{0:\Carbon\CarbonInterface,1:\Carbon\CarbonInterface}>  $slots
     * @param  list<int>  $except  meetings being changed
     */
    public static function locking(array $people, array $slots, array $except = []): \Illuminate\Support\Collection
    {
        if (! $people || ! $slots || ! \Illuminate\Support\Facades\Schema::hasColumn('staff_meetings', 'locks_calendar')) {
            return collect();
        }
        $first = collect($slots)->map(fn ($s) => $s[0])->min();
        $last = collect($slots)->map(fn ($s) => $s[1])->max();

        return self::query()->where('locks_calendar', true)->whereNull('cancelled_at')->whereNotIn('id', $except)
            // A meeting without an end holds an hour, so look an hour back for those.
            ->where('starts_at', '<', $last)->where('starts_at', '>', $first->copy()->subDay())
            ->whereHas('attendees', fn ($q) => $q->whereIn('users.id', $people))
            ->with(['attendees' => fn ($q) => $q->whereIn('users.id', $people)->select('users.id', 'users.name')])
            ->orderBy('starts_at')->get()
            ->filter(fn (self $m) => collect($slots)->contains(fn ($s) => $m->starts_at->lt($s[1]) && $m->endsAt()->gt($s[0])))->values();
    }

    /**
     * Refuses a time that a locked meeting holds for this person. $mine words it for the person
     * themself; otherwise the meeting is not named, so a participant learns only that the time is taken.
     */
    public static function assertFree(int $userId, \Carbon\CarbonInterface $from, \Carbon\CarbonInterface $to, string $field, bool $mine = true): void
    {
        // Time already past is only being recorded, so it is never refused.
        $from = $from->max(now());
        if ($to->lte($from)) {
            return;
        }
        $clash = self::locking([$userId], [[$from, $to]])->first();
        if ($clash) {
            throw \Illuminate\Validation\ValidationException::withMessages([$field => $mine
                ? "You are expected at \"{$clash->title}\" on {$clash->starts_at->format('D d M, H:i')} to {$clash->endsAt()->format('H:i')}, a meeting that locks your calendar. Choose another time, or ask the organiser to excuse you."
                : 'That time is not available. Please pick another slot.']);
        }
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
