<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

/**
 * Safeguarding concerns are handled by the Safeguarding Officer and the Executive Director only.
 * While nobody holds either role, administrators receive them, so a concern is never left unread.
 * Every member of staff may report one and see how their own reports stand, never what was written about them.
 */
final class SafeguardingAccess
{
    public const ROLES = ['safeguarding-officer', 'executive-director'];

    public const FALLBACK_ROLES = ['super-administrator', 'super-admin', 'administrator'];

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

    public static function handles(?User $user): bool
    {
        return $user !== null && $user->isStaff() && $user->isActive() && self::handlers()->contains('id', $user->id);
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
