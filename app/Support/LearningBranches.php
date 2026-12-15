<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * Branch rule for course material (lessons, timetable sessions): a participant sees
 * material added by instructors of their own branch, by staff with no branch, or
 * added before authors were recorded.
 *
 * A participant's branch is the one on their profile; when that is blank, the
 * branches of their cohort on the course. No branch at all means no filtering.
 */
class LearningBranches
{
    /** @return int[] */
    public static function forParticipant(?int $userId, ?int $cohortId): array
    {
        return once(function () use ($userId, $cohortId) {
            if ($userId) {
                $own = DB::table('profiles')->where('user_id', $userId)->value('branch_id');
                if ($own) {
                    return [(int) $own];
                }
            }

            return static::forCohort($cohortId);
        });
    }

    /** @return int[] The branches a cohort runs at (its main branch plus any extra ones). */
    public static function forCohort(?int $cohortId): array
    {
        if (! $cohortId) {
            return [];
        }

        return once(fn () => collect([DB::table('cohorts')->where('id', $cohortId)->value('branch_id')])
            ->merge(DB::table('branch_cohort')->where('cohort_id', $cohortId)->pluck('branch_id'))
            ->filter()->map(fn ($id) => (int) $id)->unique()->values()->all());
    }

    /** @return int[] Branches the author is assigned to (empty = organisation-wide staff). */
    public static function ofAuthor(?int $authorId): array
    {
        if (! $authorId) {
            return [];
        }

        return once(fn () => DB::table('branch_user')->where('user_id', $authorId)->pluck('branch_id')->map(fn ($id) => (int) $id)->all());
    }

    /** Whether material by this author reaches a participant at these branches. */
    public static function reaches(?int $authorId, array $participantBranches): bool
    {
        if (! $authorId || $participantBranches === []) {
            return true;
        }
        $authorBranches = static::ofAuthor($authorId);

        return $authorBranches === [] || array_intersect($authorBranches, $participantBranches) !== [];
    }

    /** The same rule as a query condition on an author column (e.g. "lessons.created_by"). */
    public static function applyAuthorRule($query, string $authorColumn, array $participantBranches)
    {
        if ($participantBranches === []) {
            return $query;
        }

        return $query->where(fn ($q) => $q->whereNull($authorColumn)
            ->orWhereNotExists(fn ($e) => $e->from('branch_user')->whereColumn('branch_user.user_id', $authorColumn))
            ->orWhereExists(fn ($e) => $e->from('branch_user')->whereColumn('branch_user.user_id', $authorColumn)
                ->whereIn('branch_user.branch_id', $participantBranches)));
    }
}
