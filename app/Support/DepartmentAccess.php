<?php

namespace App\Support;

use App\Http\Controllers\Admin\UserController;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Roles and permissions a department gives its staff (see User::hasPermission).
 *
 * Only administrators and people who manage roles may change them, and
 * administrator, participant/partner and access-control grants can never come
 * from a department: those stay on individual accounts.
 */
final class DepartmentAccess
{
    public const ADMIN_ROLES = ['super-administrator', 'super-admin', 'administrator'];

    /** Grants that would let a department member change access for everyone. */
    public const RESERVED_PERMISSIONS = ['roles.manage', 'permissions.manage'];

    public static function canManageAccess(?User $user): bool
    {
        return $user !== null && $user->hasAnyPermission(['roles.manage', 'permissions.manage']);
    }

    public static function assignableRoles(): Builder
    {
        return Role::query()
            ->whereNotIn('slug', [...self::ADMIN_ROLES, ...UserController::PARTICIPANT_ROLE_SLUGS])
            ->orderBy('name');
    }

    public static function assignablePermissions(): Builder
    {
        return Permission::query()
            ->whereNotIn('slug', self::RESERVED_PERMISSIONS)
            ->orderBy('module')->orderBy('name');
    }
}
