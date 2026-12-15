<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Lesson extends Model
{
    protected $fillable = [
        'course_module_id','title','content','content_type','video_url',
        'external_url','file_path','estimated_minutes','position','is_published','cohort_id','created_by'
    ];
    protected $casts = ['is_published'=>'boolean'];

    public function module(){ return $this->belongsTo(CourseModule::class,'course_module_id'); }

    /** Set when the lesson is extra material for one cohort only; null means shared with the whole course. */
    public function cohort(){ return $this->belongsTo(Cohort::class); }

    /** The staff member who added the lesson (null for lessons added before this was recorded). */
    public function creator(){ return $this->belongsTo(User::class, 'created_by'); }

    /**
     * Lessons a participant in the given cohort may see: shared lessons plus their own
     * cohort's, added by an instructor of the participant's branch (or by staff with no
     * branch, or before authors were recorded). Pass the participant's id so their own
     * branch is used; without it the cohort's branches are. See LearningBranches.
     */
    public function scopeVisibleToCohort($query, ?int $cohortId, ?int $userId = null)
    {
        return static::applyCohortVisibility($query, $cohortId, 'lessons', $userId);
    }

    /** Same rule for a query builder on the lessons table under any alias (e.g. "l"). */
    public static function applyCohortVisibility($query, ?int $cohortId, string $table = 'lessons', ?int $userId = null)
    {
        $query->where(fn ($q) => $q->whereNull("$table.cohort_id")
            ->when($cohortId, fn ($q) => $q->orWhere("$table.cohort_id", $cohortId)));

        return \App\Support\LearningBranches::applyAuthorRule($query, "$table.created_by",
            \App\Support\LearningBranches::forParticipant($userId, $cohortId));
    }

    public function isVisibleToCohort(?int $cohortId, ?int $userId = null): bool
    {
        $forCohort = $this->cohort_id === null || ($cohortId !== null && (int) $this->cohort_id === (int) $cohortId);

        return $forCohort && static::creatorReachesCohort($this->created_by ? (int) $this->created_by : null, $cohortId, $userId);
    }

    /** Whether a lesson by this author reaches the participant (branch rule only). */
    public static function creatorReachesCohort(?int $createdBy, ?int $cohortId, ?int $userId = null): bool
    {
        return \App\Support\LearningBranches::reaches($createdBy, \App\Support\LearningBranches::forParticipant($userId, $cohortId));
    }

    /** Whether a participant may see this lesson: shared or their cohort's, from their branch's instructors. */
    public function isVisibleTo(User $user): bool
    {
        if ($this->cohort_id === null && ! $this->created_by) {
            return true;
        }

        $courseId = $this->module?->course_id ?? CourseModule::whereKey($this->course_module_id)->value('course_id');

        return $courseId && $this->isVisibleToCohort(Enrolment::cohortIdFor($user->id, (int) $courseId), $user->id);
    }

    /**
     * Tidy a pasted video / external link before validation: trim it, add https:// when
     * the scheme was left off (e.g. "youtu.be/abc" or "www.youtube.com/watch?v=abc") and
     * encode spaces, so ordinary links from YouTube, Drive, Teams etc. pass the url rule.
     */
    public static function normaliseLink(mixed $url): ?string
    {
        if (! is_string($url)) {
            return null;
        }

        $url = trim($url);
        if ($url === '') {
            return null;
        }

        if (str_starts_with($url, '//')) {
            $url = 'https:'.$url;
        } elseif (! preg_match('#^[a-z][a-z0-9+.\-]*://#i', $url)) {
            $url = 'https://'.$url;
        }

        return str_replace(' ', '%20', $url);
    }

    /** Lesson material files (many per lesson). The legacy single file_path is synced into these rows. */
    public function files(){ return $this->hasMany(LearningFile::class)->orderBy('id'); }
}
