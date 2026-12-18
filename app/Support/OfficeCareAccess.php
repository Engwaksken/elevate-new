<?php

namespace App\Support;

use App\Models\CleaningTask;
use App\Models\User;
use Illuminate\Support\Facades\Schema;

/** Office assistants work the cleaning checklist; whoever manages administration sets the schedule. */
final class OfficeCareAccess
{
    public const ROLE = 'office-assistant';

    public static function ready(): bool
    {
        return Schema::hasTable('cleaning_tasks');
    }

    public static function isAssistant(?User $user): bool
    {
        return $user !== null && $user->isStaff() && $user->isActive() && $user->hasRole(self::ROLE);
    }

    public static function views(?User $user): bool
    {
        return self::isAssistant($user) || self::manages($user);
    }

    public static function manages(?User $user): bool
    {
        return $user !== null && $user->isStaff() && $user->isActive() && ($user->isSuperAdmin() || AdministrationAccess::manages($user));
    }

    /** An assistant ticks their own tasks and the ones nobody has; a manager any. */
    public static function canCheck(User $user, CleaningTask $task): bool
    {
        return self::manages($user) || (self::isAssistant($user) && in_array($task->assigned_user_id, [null, $user->id], false));
    }

    /** Active staff holding the office assistant role, for the "assigned to" list. */
    public static function assistants()
    {
        return User::where('user_type', 'staff')->where('status', 'active')->whereHas('roles', fn ($q) => $q->where('slug', self::ROLE))->orderBy('name')->get(['id', 'name']);
    }
}
