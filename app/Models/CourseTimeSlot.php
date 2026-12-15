<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CourseTimeSlot extends Model
{
    protected $fillable = [
        'course_id', 'cohort_id', 'created_by', 'title', 'starts_at', 'ends_at', 'timezone',
        'venue', 'meeting_link', 'notes', 'status',
    ];

    protected $casts = ['starts_at' => 'immutable_datetime', 'ends_at' => 'immutable_datetime'];

    protected function asDateTime($value)
    {
        // Timetable timestamps are always stored in UTC, independently of the
        // server's configured timezone. Convert only when presenting a session.
        return $value instanceof \DateTimeInterface
            ? CarbonImmutable::instance($value)->utc()
            : CarbonImmutable::parse($value, 'UTC');
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    /** Set when the session is for one cohort only; null means the whole course. */
    public function cohort(): BelongsTo
    {
        return $this->belongsTo(Cohort::class);
    }

    /**
     * Sessions a participant in the given cohort attends: whole-course ones plus their
     * cohort's, set by an instructor of the participant's branch (or by staff with no
     * branch). Pass the participant's id so their own branch is used.
     */
    public function scopeVisibleToCohort($query, ?int $cohortId, ?int $userId = null)
    {
        $query->where(fn ($q) => $q->whereNull('course_time_slots.cohort_id')
            ->when($cohortId, fn ($q) => $q->orWhere('course_time_slots.cohort_id', $cohortId)));

        return \App\Support\LearningBranches::applyAuthorRule($query, 'course_time_slots.created_by',
            \App\Support\LearningBranches::forParticipant($userId, $cohortId));
    }

    /** Whether a participant (in this cohort on the course) attends this session. */
    public function isForParticipant(int $userId, ?int $cohortId): bool
    {
        return ($this->cohort_id === null || ($cohortId !== null && (int) $this->cohort_id === $cohortId))
            && \App\Support\LearningBranches::reaches($this->created_by ? (int) $this->created_by : null,
                \App\Support\LearningBranches::forParticipant($userId, $cohortId));
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
