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
     * cohort's, added by an instructor of the cohort's branch (or by staff with no
     * branch, or before authors were recorded). A participant with no cohort sees
     * shared lessons only.
     */
    public function scopeVisibleToCohort($query, ?int $cohortId)
    {
        return static::applyCohortVisibility($query, $cohortId, 'lessons');
    }

    /** Same rule for a query builder on the lessons table under any alias (e.g. "l"). */
    public static function applyCohortVisibility($query, ?int $cohortId, string $table = 'lessons')
    {
        $query->where(fn ($q) => $q->whereNull("$table.cohort_id")
            ->when($cohortId, fn ($q) => $q->orWhere("$table.cohort_id", $cohortId)));

        $branchIds = static::cohortBranchIds($cohortId);
        if ($branchIds !== []) {
            $query->where(fn ($q) => $q->whereNull("$table.created_by")
                ->orWhereNotExists(fn ($e) => $e->from('branch_user')->whereColumn('branch_user.user_id', "$table.created_by"))
                ->orWhereExists(fn ($e) => $e->from('branch_user')->whereColumn('branch_user.user_id', "$table.created_by")
                    ->whereIn('branch_user.branch_id', $branchIds)));
        }

        return $query;
    }

    public function isVisibleToCohort(?int $cohortId): bool
    {
        $forCohort = $this->cohort_id === null || ($cohortId !== null && (int) $this->cohort_id === (int) $cohortId);

        return $forCohort && static::creatorReachesCohort($this->created_by ? (int) $this->created_by : null, $cohortId);
    }

    /** Whether a lesson by this author reaches participants of the cohort (branch rule only). */
    public static function creatorReachesCohort(?int $createdBy, ?int $cohortId): bool
    {
        if (! $createdBy) {
            return true;
        }
        $branchIds = static::cohortBranchIds($cohortId);
        if ($branchIds === []) {
            return true;
        }
        $authorBranches = once(fn () => \Illuminate\Support\Facades\DB::table('branch_user')->where('user_id', $createdBy)->pluck('branch_id')->map(fn ($id) => (int) $id)->all());

        return $authorBranches === [] || array_intersect($authorBranches, $branchIds) !== [];
    }

    /** The branches a cohort runs at (its main branch plus any extra ones). */
    public static function cohortBranchIds(?int $cohortId): array
    {
        if (! $cohortId) {
            return [];
        }

        return once(fn () => collect([\Illuminate\Support\Facades\DB::table('cohorts')->where('id', $cohortId)->value('branch_id')])
            ->merge(\Illuminate\Support\Facades\DB::table('branch_cohort')->where('cohort_id', $cohortId)->pluck('branch_id'))
            ->filter()->map(fn ($id) => (int) $id)->unique()->values()->all());
    }

    /** Whether a participant may see this lesson: shared or their cohort's, from their branch's instructors. */
    public function isVisibleTo(User $user): bool
    {
        if ($this->cohort_id === null && ! $this->created_by) {
            return true;
        }

        $courseId = $this->module?->course_id ?? CourseModule::whereKey($this->course_module_id)->value('course_id');

        return $courseId && $this->isVisibleToCohort(Enrolment::cohortIdFor($user->id, (int) $courseId));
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
