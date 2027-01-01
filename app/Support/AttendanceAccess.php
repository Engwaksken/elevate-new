<?php

namespace App\Support;

use App\Models\Employee;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Attendance is personal data:
 *  - attendance.import: bring in the clock file, match device numbers, prepare reports (HR, IT lead);
 *  - attendance.manage: correct days, verify and release reports, send advisories, settings (HR);
 *  - attendance.view_all: read everybody's released reports;
 *  - supervisors: released reports of the people they supervise;
 *  - everyone: their own.
 */
final class AttendanceAccess
{
    public const PERMISSIONS = ['attendance.view_all' => 'Attendance View All', 'attendance.import' => 'Attendance Import', 'attendance.manage' => 'Attendance Manage'];

    public const ROLE_GRANTS = ['hr' => ['attendance.view_all', 'attendance.import', 'attendance.manage'], 'it-lead' => ['attendance.import']];

    public static function imports(?User $user): bool
    {
        return $user !== null && $user->isStaff() && $user->hasAnyPermission(['attendance.import', 'attendance.manage']);
    }

    public static function manages(?User $user): bool
    {
        return $user !== null && $user->isStaff() && $user->hasPermission('attendance.manage');
    }

    public static function viewsAll(?User $user): bool
    {
        return $user !== null && $user->isStaff() && $user->hasAnyPermission(['attendance.view_all', 'attendance.manage']);
    }

    public static function opens(?User $user): bool
    {
        return self::imports($user) || self::viewsAll($user) || ($user?->isActive() && LeaveApprovalAccess::isSupervisor($user));
    }

    /** Limit a query with an employee_id column to the people this user may read about. */
    public static function scope(Builder $query, User $user): Builder
    {
        return self::viewsAll($user) ? $query : $query->whereIn($query->qualifyColumn('employee_id'), LeaveApprovalAccess::supervisedEmployeeIds($user));
    }

    public static function readsEmployee(User $user, Employee $employee): bool
    {
        return self::viewsAll($user) || (int) $employee->user_id === (int) $user->id || in_array((int) $employee->id, LeaveApprovalAccess::supervisedEmployeeIds($user), true);
    }
}
