<?php

namespace App\Services\Learning;

use App\Models\Cohort;
use App\Models\Course;
use App\Models\Enrolment;
use App\Models\Profile;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Which participants of a course a staff member works with.
 *
 * - Admins, the course's lead instructor(s) and instructors with no branch
 *   see the whole course.
 * - Any other instructor is a "branch instructor": they see every participant of
 *   the course who is in a cohort running at one of the branches assigned to
 *   them, or whose profile branch is one of theirs (with or without a cohort).
 *
 * Shared course content (modules, shared lessons, assessments, questions,
 * course settings) can be changed by everyone with full access. Once a course
 * has a lead instructor, branch instructors can only add material, deadlines
 * and announcements for their own cohorts.
 */
class InstructorScope
{
    /** @var array<string, array> */
    private array $cache = [];

    public function isAdmin(User $user): bool
    {
        // Same rule as CourseManagementController::authorise(). A courses.edit
        // permission alone does not lift the branch limit, so a role edit in the
        // admin screens cannot silently undo it.
        return $user->isSuperAdmin()
            || $user->hasAnyRole(['administrator', 'super-administrator', 'super-admin']);
    }

    /** True when the user sees every participant of the course. */
    public function seesWholeCourse(User $user, Course $course): bool
    {
        return $this->resolve($user, $course)['all'];
    }

    /** True when the user may change the course's shared content. */
    public function canEditSharedContent(User $user, Course $course): bool
    {
        return $this->resolve($user, $course)['edit_shared'];
    }

    /**
     * Active cohorts of this course the user works with (all of the course's
     * active cohorts for someone with full access). Planned, completed and
     * cancelled cohorts are not offered.
     *
     * @return Collection<int, Cohort>
     */
    public function cohorts(User $user, Course $course): Collection
    {
        $ids = $this->resolve($user, $course)['cohort_ids'];

        return $course->activeCohorts()
            ->when($ids !== null, fn ($q) => $q->whereIn('cohorts.id', $ids ?: [0]))
            ->orderBy('cohorts.name')
            ->get();
    }

    /** True when the user may target this cohort (deadline, announcement, extra lesson). */
    public function coversCohort(User $user, Course $course, ?int $cohortId): bool
    {
        $scope = $this->resolve($user, $course);

        if ($cohortId === null) {
            // "Whole course" is shared content.
            return $scope['edit_shared'];
        }

        // New material, deadlines and announcements can only target a running cohort.
        if (! $course->activeCohorts()->whereKey($cohortId)->exists()) {
            return false;
        }

        return $scope['cohort_ids'] === null || in_array($cohortId, $scope['cohort_ids'], true);
    }

    /** Limit an enrolments query (for this course) to the participants the user works with. */
    public function scopeEnrolments($query, User $user, Course $course)
    {
        $scope = $this->resolve($user, $course);

        if ($scope['all']) {
            return $query;
        }

        $branchIds = $scope['branch_ids'] ?: [0];

        return $query->where(function ($q) use ($branchIds) {
            // In a cohort that runs at one of their branches (pivot or legacy
            // column), whether or not that cohort is linked to the course...
            $q->whereIn('enrolments.cohort_id', Cohort::query()
                ->select('cohorts.id')
                ->where(fn ($c) => $c->whereIn('cohorts.branch_id', $branchIds)
                    ->orWhereHas('branches', fn ($b) => $b->whereIn('branches.id', $branchIds)))
                ->toBase())
                // ...or registered at one of their branches, whatever their cohort.
                ->orWhereIn('enrolments.user_id', Profile::query()
                    ->select('profiles.user_id')
                    ->whereIn('profiles.branch_id', $branchIds)
                    ->toBase());
        });
    }

    /** Number of the course's participants (enrolments) the user works with. */
    public function participantCount(User $user, Course $course): int
    {
        if ($this->seesWholeCourse($user, $course)) {
            return $course->enrolments_count !== null ? (int) $course->enrolments_count : $course->enrolments()->count();
        }

        return $this->scopeEnrolments($course->enrolments(), $user, $course)->count();
    }

    /**
     * Limit an attendance-sessions query (for this course) to the sessions of the
     * user's own cohorts, or ones that recorded any of their participants.
     */
    public function scopeAttendanceSessions($query, User $user, Course $course)
    {
        $scope = $this->resolve($user, $course);

        if ($scope['all']) {
            return $query;
        }

        $participantIds = $this->participantIds($user, $course);

        return $query->where(fn ($q) => $q->whereIn('attendance_sessions.cohort_id', $scope['cohort_ids'] ?: [0])
            ->orWhereHas('records', fn ($r) => $r->whereIn('user_id', $participantIds ?: [0])));
    }

    /** Ids of the course's participants the user works with, or null for "everyone". */
    public function participantIds(User $user, Course $course): ?array
    {
        if ($this->seesWholeCourse($user, $course)) {
            return null;
        }

        return $this->scopeEnrolments(Enrolment::query()->where('enrolments.course_id', $course->id), $user, $course)
            ->pluck('enrolments.user_id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /** Limit a query with a user_id column to the participants the user works with. */
    public function scopeParticipants($query, User $user, Course $course, string $column = 'user_id')
    {
        $ids = $this->participantIds($user, $course);

        return $ids === null ? $query : $query->whereIn($column, $ids ?: [0]);
    }

    public function coversParticipant(User $user, Course $course, int $participantId): bool
    {
        $ids = $this->participantIds($user, $course);

        return $ids === null || in_array($participantId, $ids, true);
    }

    /**
     * The course's instructors who work with this participant (for notifications
     * about their submissions and extension requests).
     *
     * @return Collection<int, User>
     */
    public function instructorsFor(Course $course, int $participantId): Collection
    {
        return $course->instructors()->get()
            ->filter(fn (User $instructor) => $this->coversParticipant($instructor, $course, $participantId))
            ->values();
    }

    private function resolve(User $user, Course $course): array
    {
        $key = $user->id.':'.$course->id;

        if (isset($this->cache[$key])) {
            return $this->cache[$key];
        }

        $hasLead = $course->instructors()->wherePivot('is_lead', true)->exists();

        if ($this->isAdmin($user)) {
            return $this->cache[$key] = ['all' => true, 'edit_shared' => true, 'cohort_ids' => null, 'branch_ids' => []];
        }

        $isLead = $course->instructors()->whereKey($user->id)->wherePivot('is_lead', true)->exists();
        $branchIds = $user->branches()->pluck('branches.id')->map(fn ($id) => (int) $id)->all();

        if ($isLead || $branchIds === []) {
            // Instructors with no branch keep full access, including adding and
            // editing shared lessons; only branch instructors defer to the lead.
            return $this->cache[$key] = ['all' => true, 'edit_shared' => true, 'cohort_ids' => null, 'branch_ids' => $branchIds];
        }

        $cohortIds = $course->cohorts()
            ->where(fn ($q) => $q->whereIn('cohorts.branch_id', $branchIds)
                ->orWhereHas('branches', fn ($b) => $b->whereIn('branches.id', $branchIds)))
            ->pluck('cohorts.id')
            ->map(fn ($id) => (int) $id)
            ->all();

        return $this->cache[$key] = [
            'all' => false,
            // With no group at their branch they would have nowhere to put material,
            // so they work on the shared content (participants stay branch-limited).
            'edit_shared' => ! $hasLead || $cohortIds === [],
            'cohort_ids' => $cohortIds,
            'branch_ids' => $branchIds,
        ];
    }
}
