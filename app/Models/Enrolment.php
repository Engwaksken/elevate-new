<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Enrolment extends Model
{
    protected static function booted(): void
    {
        static::creating(function (Enrolment $enrolment) {
            $enrolment->enrolment_code = app(\App\Services\EnrolmentIdentityService::class)->allocate($enrolment);
        });
        static::created(function (Enrolment $enrolment) {
            app(\App\Services\EnrolmentIdentityService::class)->assignParticipantCode($enrolment);
        });
        static::updating(function (Enrolment $enrolment) {
            // Enrollment IDs remain permanent even when status or cohort is edited.
            $enrolment->enrolment_code = $enrolment->getOriginal('enrolment_code');
        });
        // Goals tied to this course follow its completion.
        static::saved(function (Enrolment $enrolment) {
            if ($enrolment->wasRecentlyCreated || $enrolment->wasChanged(['progress_percent', 'status'])) {
                ParticipantGoal::refreshForCourse((int) $enrolment->user_id, (int) $enrolment->course_id);
            }
        });
        static::deleted(fn (Enrolment $enrolment) => ParticipantGoal::refreshForCourse((int) $enrolment->user_id, (int) $enrolment->course_id));
    }

    protected $fillable = [
        'course_id','user_id','cohort_id','status','enrolled_at',
        'started_at','completed_at','progress_percent','final_score',
        'source_type','source_id'
    ];
    protected $casts = [
        'enrolled_at'=>'datetime','started_at'=>'datetime','completed_at'=>'datetime',
        'progress_percent'=>'decimal:2','final_score'=>'decimal:2'
    ];

    public function course(){ return $this->belongsTo(Course::class); }
    public function user(){ return $this->belongsTo(User::class); }
    public function cohort(){ return $this->belongsTo(Cohort::class); }

    /** Statuses that no longer give access to a course's content (the participant left it). */
    public const INACTIVE_STATUSES = ['withdrawn', 'cancelled'];

    /** Enrolments that still give access to the course: not withdrawn or cancelled. */
    public function scopeActive($query)
    {
        return $query->where(fn ($q) => $q->whereNull('enrolments.status')->orWhereNotIn('enrolments.status', self::INACTIVE_STATUSES));
    }

    public function isActive(): bool
    {
        return ! in_array($this->status, self::INACTIVE_STATUSES, true);
    }

    /** The participant's active enrolment on a course, if any. */
    public static function activeFor(int $userId, int $courseId): ?self
    {
        return static::query()->active()->where('user_id', $userId)->where('course_id', $courseId)->first();
    }

    public static function isActiveFor(int $userId, int $courseId): bool
    {
        return static::query()->active()->where('user_id', $userId)->where('course_id', $courseId)->exists();
    }

    /** The cohort a participant is in on a course, or null (not actively enrolled / no cohort). */
    public static function cohortIdFor(int $userId, int $courseId): ?int
    {
        $cohortId = static::query()->active()->where('user_id', $userId)->where('course_id', $courseId)->value('cohort_id');

        return $cohortId ? (int) $cohortId : null;
    }
}
