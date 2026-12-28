<?php

namespace App\Support;

use App\Models\Department;
use App\Models\OperationsSnapshot;
use App\Models\User;

/** Who may keep operations records, prepare the Board snapshot and read it. */
final class OperationsAccess
{
    /** Keeps every operations record and meeting, and sees the management dashboard. */
    public static function manages(?User $user): bool
    {
        return $user !== null && $user->isStaff() && $user->isActive() && ($user->isSuperAdmin() || $user->hasRole(config('operations.manager_roles')));
    }

    public static function handlesIt(User $user): bool
    {
        return self::manages($user) || $user->hasRole(config('operations.module_leads.it'));
    }

    /** @return list<int> departments this person leads */
    public static function headedDepartments(User $user): array
    {
        return Department::where('head_user_id', $user->id)->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    public static function seesBoard(User $user): bool
    {
        return self::manages($user) || $user->hasPermission('operations.board');
    }

    /** A Board member: reads approved snapshots and nothing else in Operations. */
    public static function boardOnly(User $user): bool
    {
        return $user->hasRole(['board-member', 'board-chair']) && ! self::manages($user);
    }

    public static function canApproveSnapshot(User $user, OperationsSnapshot $snapshot): bool
    {
        return ! $snapshot->approved_at && (int) $snapshot->prepared_by !== (int) $user->id
            && ($user->isSuperAdmin() || $user->hasRole(config('operations.board_approver_roles')));
    }

    /** Active staff holding any of these roles. */
    public static function withRoles(array $roles)
    {
        return User::where('user_type', 'staff')->where('status', 'active')->whereHas('roles', fn ($q) => $q->whereIn('slug', $roles))->get();
    }

    public static function staff()
    {
        return User::where('user_type', 'staff')->where('status', 'active')->orderBy('name');
    }
}
