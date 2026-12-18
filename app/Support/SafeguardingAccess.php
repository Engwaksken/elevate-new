<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

/**
 * New concerns are sent to the Safeguarding Officer and the Executive Director; while nobody holds
 * either role, administrators receive them, so a concern is never left unread. Administrators, the
 * Operations Lead and the Programs Lead also open the cases and the dashboard.
 * Every member of staff may report one and see how their own reports stand, never what was written about them.
 */
final class SafeguardingAccess
{
    public const ROLES = ['safeguarding-officer', 'executive-director'];

    public const FALLBACK_ROLES = ['super-administrator', 'super-admin', 'administrator'];

    /** Open the cases and the dashboard without being told of each new concern. */
    public const OVERSIGHT_ROLES = ['operations-lead', 'programs-lead', 'executive-director'];

    /** False until the migration has run, so the links stay hidden. */
    public static function ready(): bool
    {
        return Schema::hasTable('safeguarding_cases');
    }

    public static function handlers(): Collection
    {
        return once(function () {
            $users = self::withRoles(self::ROLES);

            return $users->isNotEmpty() ? $users : self::withRoles(self::FALLBACK_ROLES);
        });
    }

    /** Everyone who may open the cases: the people told of new concerns, administrators and the oversight roles. */
    public static function handles(?User $user): bool
    {
        return $user !== null && $user->isStaff() && $user->isActive()
            && (self::handlers()->contains('id', $user->id) || $user->isSuperAdmin() || $user->hasRole(self::OVERSIGHT_ROLES));
    }

    /** Everyone who may open the cases, for the case handler list and the reporting page. */
    public static function team(): Collection
    {
        return once(fn () => self::handlers()->concat(self::withRoles([...self::FALLBACK_ROLES, ...self::OVERSIGHT_ROLES]))->unique('id')->sortBy('name')->values());
    }

    public static function reports(?User $user): bool
    {
        return $user !== null && $user->isStaff() && $user->isActive();
    }

    private static function withRoles(array $roles): Collection
    {
        return User::where('user_type', 'staff')->where('status', 'active')
            ->whereHas('roles', fn ($q) => $q->whereIn('slug', $roles))->orderBy('name')->get(['id', 'name', 'email']);
    }
}
