<?php

namespace App\Support;

use App\Models\Employee;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * The Executive Director's KPIs are private: only the Executive Director and the
 * Board Chair see them, and only the Board Chair approves them. HR, supervisors and
 * administrators do not, and that covers the appraisals the KPIs are copied into.
 *
 * Both roles count only when held on the account itself. A department that grants
 * roles to its staff cannot make somebody Board Chair.
 */
final class ExecutiveKpis
{
    public const EXECUTIVE_ROLE = 'executive-director';

    public const CHAIR_ROLE = 'board-chair';

    /** Active Board Chairs who can decide on this employee's KPIs (never the person themselves). */
    public static function chairs(?Employee $employee = null): Collection
    {
        return User::query()
            ->where('user_type', 'staff')
            ->where('status', 'active')
            ->whereHas('roles', fn ($role) => $role->where('slug', self::CHAIR_ROLE))
            ->when($employee?->user_id, fn ($query, $id) => $query->whereKeyNot($id))
            ->orderBy('id')
            ->get();
    }

    public static function isChair(?User $user): bool
    {
        return $user !== null && $user->isStaff() && $user->isActive()
            && $user->roles()->where('slug', self::CHAIR_ROLE)->exists();
    }

    public static function isPrivate(?Employee $employee): bool
    {
        return $employee !== null && self::isPrivateUser((int) $employee->user_id);
    }

    public static function isPrivateUser(?int $userId): bool
    {
        return $userId && User::whereKey($userId)
            ->whereHas('roles', fn ($role) => $role->where('slug', self::EXECUTIVE_ROLE))
            ->exists();
    }

    /** May this person see the KPIs of the given staff account, as far as privacy goes? */
    public static function visibleTo(?User $viewer, ?int $ownerId): bool
    {
        if ($viewer && (int) $viewer->id === (int) $ownerId) {
            return true;
        }

        return ! self::isPrivateUser($ownerId) || self::isChair($viewer);
    }

    public static function canReview(User $user, Employee $employee): bool
    {
        return (int) $user->id !== (int) $employee->user_id && self::isChair($user);
    }

    /** Limit an employees query to people whose KPIs are private. */
    public static function onlyPrivate(Builder $employees): Builder
    {
        return $employees->whereHas('user.roles', fn ($role) => $role->where('slug', self::EXECUTIVE_ROLE));
    }

    /** Leave people whose KPIs are private out of an employees query. */
    public static function withoutPrivate(Builder $employees): Builder
    {
        return $employees->whereDoesntHave('user.roles', fn ($role) => $role->where('slug', self::EXECUTIVE_ROLE));
    }
}
