<?php

namespace App\Support;

use App\Http\Controllers\Admin\LearningDashboardController;
use App\Models\User;
use Illuminate\Support\Collection;

/** Who may see MEAL figures and reports, manage them, or see the learning dashboard. */
class MealAccess
{
    public const VIEW = ['meal.view', 'meal.manage', 'reports.view'];
    public const MANAGE = ['meal.manage'];

    public static function canView(?User $user): bool
    {
        return self::any($user, self::VIEW);
    }

    /** Approve reports and stories, delete reports. */
    public static function canManage(?User $user): bool
    {
        return self::any($user, self::MANAGE);
    }

    public static function canViewLearning(?User $user): bool
    {
        return self::any($user, LearningDashboardController::PERMISSIONS);
    }

    /** Active staff told when a report is generated or a story is submitted. */
    public static function recipients(bool $managersOnly = false): Collection
    {
        $slugs = $managersOnly ? self::MANAGE : ['meal.view', 'meal.manage'];

        return User::query()->where('status', 'active')
            ->whereHas('roles.permissions', fn ($q) => $q->whereIn('slug', $slugs))
            ->get();
    }

    private static function any(?User $user, array $permissions): bool
    {
        if (! $user) {
            return false;
        }
        if ($user->isSuperAdmin()) {
            return true;
        }

        return collect($permissions)->contains(fn ($p) => $user->hasPermission($p));
    }
}
