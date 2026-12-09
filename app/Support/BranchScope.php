<?php

namespace App\Support;

use App\Models\Cohort;
use App\Models\Enrolment;
use App\Models\Profile;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Which branches a staff member manages.
 *
 * - Super administrators, administrators, the Programs Lead and Program
 *   Managers work across the whole organisation (null = every branch).
 * - A Program Officer manages only the branches assigned to them on their user
 *   account: those branches' participants, cohorts, enrolments and the
 *   instructors working there. With no branch assigned they see none.
 * - Every other role keeps its existing (unscoped) behaviour; instructors are
 *   limited per course by App\Services\Learning\InstructorScope.
 */
final class BranchScope
{
    /** Roles that are always organisation-wide, even with branches assigned. */
    public const ORGANISATION_WIDE_ROLES = ['super-administrator', 'super-admin', 'administrator', 'programs-lead', 'program-manager'];

    /** Roles limited to the user's assigned branches. */
    public const BRANCH_LIMITED_ROLES = ['program-officer'];

    /** Roles that oversee programme delivery (branch oversight page). */
    public const PROGRAMME_ROLES = ['programs-lead', 'program-manager', 'program-officer'];

    /**
     * Branch ids the user is limited to, or null when they see every branch.
     *
     * @return array<int>|null
     */
    public static function branchIds(?User $user): ?array
    {
        if (! $user) {
            return [];
        }

        if ($user->isSuperAdmin() || $user->hasAnyRole(self::ORGANISATION_WIDE_ROLES) || ! $user->hasAnyRole(self::BRANCH_LIMITED_ROLES)) {
            return null;
        }

        return $user->branches()->pluck('branches.id')->map(fn ($id) => (int) $id)->unique()->values()->all();
    }

    public static function isLimited(?User $user): bool
    {
        return self::branchIds($user) !== null;
    }

    public static function coversBranch(?User $user, int|string|null $branchId): bool
    {
        $ids = self::branchIds($user);

        return $ids === null || ($branchId !== null && in_array((int) $branchId, $ids, true));
    }

    /** True when the user may see every branch, or the requested one is theirs. */
    public static function allowsBranchFilter(?User $user, ?int $branchId): bool
    {
        return $branchId === null || $branchId === 0 || self::coversBranch($user, $branchId);
    }

    /**
     * Limit a users query to people at the given branches: participants
     * registered there (profile) or in a cohort that runs there, and staff,
     * mentors or employers linked to the branch.
     *
     * @param  array<int>  $branchIds
     */
    public static function whereUserAtBranches(Builder $query, array $branchIds): Builder
    {
        $ids = $branchIds ?: [0];

        return $query->where(fn ($q) => $q
            ->whereIn('users.id', Profile::query()->select('profiles.user_id')->whereIn('profiles.branch_id', $ids)->toBase())
            ->orWhereHas('branches', fn ($b) => $b->whereIn('branches.id', $ids))
            ->orWhereIn('users.id', Enrolment::query()->select('enrolments.user_id')
                ->whereIn('enrolments.cohort_id', self::cohortIdsQuery($ids))->toBase()));
    }

    /** Limit a users query to what the viewer may manage. */
    public static function scopeUsers(Builder $query, ?User $viewer): Builder
    {
        $ids = self::branchIds($viewer);

        return $ids === null ? $query : self::whereUserAtBranches($query, $ids);
    }

    public static function coversUser(?User $viewer, User $target): bool
    {
        if (! self::isLimited($viewer)) {
            return true;
        }

        return self::scopeUsers(User::query()->whereKey($target->getKey()), $viewer)->exists();
    }

    /** Limit an enrolments query to participants at the viewer's branches. */
    public static function scopeEnrolments(Builder $query, ?User $viewer): Builder
    {
        $ids = self::branchIds($viewer);
        if ($ids === null) {
            return $query;
        }

        $ids = $ids ?: [0];

        return $query->where(fn ($q) => $q
            ->whereIn('enrolments.cohort_id', self::cohortIdsQuery($ids))
            ->orWhereIn('enrolments.user_id', Profile::query()->select('profiles.user_id')->whereIn('profiles.branch_id', $ids)->toBase()));
    }

    /** Limit a cohorts query to cohorts running at the viewer's branches. */
    public static function scopeCohorts(Builder $query, ?User $viewer): Builder
    {
        $ids = self::branchIds($viewer);

        return $ids === null ? $query : $query->whereIn('cohorts.id', self::cohortIdsQuery($ids ?: [0]));
    }

    public static function coversCohort(?User $viewer, ?int $cohortId): bool
    {
        if ($cohortId === null || ! self::isLimited($viewer)) {
            return true;
        }

        return self::scopeCohorts(Cohort::query()->whereKey($cohortId), $viewer)->exists();
    }

    /** @param array<int> $branchIds */
    private static function cohortIdsQuery(array $branchIds): \Illuminate\Database\Query\Builder
    {
        return Cohort::query()->select('cohorts.id')
            ->where(fn ($c) => $c->whereIn('cohorts.branch_id', $branchIds)
                ->orWhereHas('branches', fn ($b) => $b->whereIn('branches.id', $branchIds)))
            ->toBase();
    }
}
