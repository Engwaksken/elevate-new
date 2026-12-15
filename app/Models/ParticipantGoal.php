<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ParticipantGoal extends Model
{
    protected $fillable = [
        'user_id', 'mentor_match_id', 'course_id', 'title', 'description', 'category', 'unit',
        'baseline_value', 'target_value', 'current_value', 'progress_percent',
        'start_date', 'target_date', 'priority', 'status', 'source', 'created_by', 'completed_at',
        'mentor_comment', 'mentor_reviewed_at', 'mentor_reviewed_by',
    ];

    protected $casts = [
        'baseline_value' => 'decimal:4',
        'target_value' => 'decimal:4',
        'current_value' => 'decimal:4',
        'progress_percent' => 'decimal:2',
        'start_date' => 'date',
        'target_date' => 'date',
        'completed_at' => 'datetime',
        'mentor_reviewed_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::saving(function (ParticipantGoal $goal) {
            $goal->applyProgress();
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function actionItems(): HasMany
    {
        return $this->hasMany(CareerActionItem::class, 'participant_goal_id');
    }

    /**
     * Where this goal's progress comes from:
     *  - course:  tied to a course; follows her course completion
     *  - measure: a target value is set; follows current vs target
     *  - steps:   AI Career Mentor steps she approved for it; completed / total
     *  - manual:  the % she enters herself
     */
    public function progressSource(): string
    {
        if ($this->course_id) {
            return 'course';
        }

        $target = $this->target_value !== null ? (float) $this->target_value : null;
        if ($target !== null && $target > (float) ($this->baseline_value ?? 0)) {
            return 'measure';
        }

        if ($this->exists && $this->trackedSteps()->exists()) {
            return 'steps';
        }

        return 'manual';
    }

    /** Whether the participant sets the % herself (otherwise it is worked out). */
    public function isManualProgress(): bool
    {
        return in_array($this->progressSource(), ['manual', 'measure'], true);
    }

    /** Approved or completed AI steps linked to this goal (suggested/dismissed ones don't count). */
    private function trackedSteps()
    {
        return $this->actionItems()->whereIn('status', [CareerActionItem::APPROVED, CareerActionItem::COMPLETED]);
    }

    /** Re-work out the goals tied to one course for one participant (after her course progress changes). */
    public static function refreshForCourse(int $userId, int $courseId): void
    {
        static::where('user_id', $userId)->where('course_id', $courseId)
            ->where('status', '!=', 'cancelled')
            ->get()
            ->each->save();
    }

    public function mentorMatch(): BelongsTo
    {
        return $this->belongsTo(MentorMatch::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function mentorReviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'mentor_reviewed_by');
    }

    public function mentorReviewed(): bool
    {
        return $this->mentor_comment !== null || $this->mentor_reviewed_at !== null;
    }

    /**
     * Derive the progress percentage from the baseline/target/current values.
     * Falls back to the manually supplied progress_percent when no target is set.
     */
    public function applyProgress(): void
    {
        $source = $this->progressSource();

        if ($source === 'course') {
            $enrolment = Enrolment::where('user_id', $this->user_id)->where('course_id', $this->course_id)->first();
            $this->progress_percent = ! $enrolment ? 0
                : ($enrolment->status === 'completed' ? 100 : round((float) $enrolment->progress_percent, 2));
        } elseif ($source === 'steps') {
            $total = $this->trackedSteps()->count();
            $done = $this->actionItems()->where('status', CareerActionItem::COMPLETED)->count();
            $this->progress_percent = $total > 0 ? round($done / $total * 100, 2) : 0;
        }

        // Worked-out progress decides the status too (only a cancellation sticks), so
        // a course goal re-opens if new lessons are added after she finished.
        if (in_array($source, ['course', 'steps'], true) && $this->status !== 'cancelled') {
            $this->status = (float) $this->progress_percent >= 100 ? 'completed'
                : ((float) $this->progress_percent > 0 ? 'in_progress' : 'not_started');
        }

        $target = $this->target_value !== null ? (float) $this->target_value : null;
        $current = $this->current_value !== null ? (float) $this->current_value : null;
        $baseline = (float) ($this->baseline_value ?? 0);

        if ($target !== null && $target > $baseline && $current !== null) {
            $progress = (($current - $baseline) / ($target - $baseline)) * 100;
            $this->progress_percent = round(max(0, min(100, $progress)), 2);
        }

        $progress = max(0, min(100, (float) ($this->progress_percent ?? 0)));

        if ($this->status === 'cancelled') {
            return;
        }

        if ($this->status === 'completed' || $progress >= 100) {
            $this->progress_percent = 100;
            $this->status = 'completed';
            $this->completed_at ??= now();
            return;
        }

        $this->completed_at = null;
        $this->status = $progress > 0 ? 'in_progress' : 'not_started';
    }
}
