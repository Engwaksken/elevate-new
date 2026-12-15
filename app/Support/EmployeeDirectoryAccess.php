<?php

namespace App\Support;

use App\Models\User;

/**
 * Who may use the employee directory (/admin/hr/employees):
 *  - view: hr.view, hr.manage, employees.view or employees.manage;
 *  - add, edit and delete employees: hr.manage or employees.manage.
 * Administrators always may. HR, the Executive Director, the Operations Lead
 * and the Programs Lead get employees.view + employees.manage by default
 * (2026_12_17 migration); administrators can change that on the Roles page.
 */
final class EmployeeDirectoryAccess
{
    public const VIEW_PERMISSIONS = ['hr.view', 'hr.manage', 'employees.view', 'employees.manage'];

    public const MANAGE_PERMISSIONS = ['hr.manage', 'employees.manage'];

    /** Roles given employees.view + employees.manage by default. */
    public const MANAGER_ROLES = ['hr', 'executive-director', 'operations-lead', 'programs-lead'];

    public static function canView(?User $user): bool
    {
        return $user !== null && $user->hasAnyPermission(self::VIEW_PERMISSIONS);
    }

    public static function canManage(?User $user): bool
    {
        return $user !== null && $user->hasAnyPermission(self::MANAGE_PERMISSIONS);
    }
}
