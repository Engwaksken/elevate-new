<?php

namespace App\Support;

use App\Models\User;

/** Who opens the dashboards made for one role rather than for a permission. */
final class RoleDashboards
{
    public const COMMUNICATIONS_ROLES = ['communications-lead', 'executive-director', 'operations-lead', 'programs-lead'];

    public static function communications(?User $user): bool
    {
        return $user !== null && $user->isStaff() && $user->isActive() && ($user->isSuperAdmin() || $user->hasRole(self::COMMUNICATIONS_ROLES));
    }
}
