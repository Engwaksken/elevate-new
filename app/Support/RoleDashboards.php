<?php

namespace App\Support;

use App\Models\User;

/** Who opens the dashboards made for one role rather than for a permission. */
final class RoleDashboards
{
    public const COMMUNICATIONS_ROLES = ['communications-lead', 'executive-director', 'operations-lead', 'programs-lead'];

    /** The Jobs & Placement Officer, career coaches and the leads above them. */
    public const PLACEMENT_ROLES = ['placement-officer', 'career-coach', 'programs-lead', 'program-manager', 'operations-lead', 'executive-director'];

    /** What a Placement Officer needs to run the job board, approve employers and follow placements. */
    public const PLACEMENT_PERMISSIONS = ['jobs.manage', 'employers.approve'];

    public static function communications(?User $user): bool
    {
        return self::opens($user, self::COMMUNICATIONS_ROLES);
    }

    public static function placement(?User $user): bool
    {
        return self::opens($user, self::PLACEMENT_ROLES);
    }

    private static function opens(?User $user, array $roles): bool
    {
        return $user !== null && $user->isStaff() && $user->isActive() && ($user->isSuperAdmin() || $user->hasRole($roles));
    }
}
