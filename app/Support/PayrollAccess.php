<?php

namespace App\Support;

use App\Models\User;

/**
 * Salaries are confidential: only HR staff who prepare payroll and finance staff who
 * process or approve it. Viewing finance in general (finance.view) is not enough.
 */
final class PayrollAccess
{
    public const VIEW = ['payroll.prepare', 'finance.manage', 'finance.approve'];

    public static function canView(?User $user): bool
    {
        return $user !== null && $user->hasAnyPermission(self::VIEW);
    }

    public static function canPrepare(?User $user): bool
    {
        return $user !== null && $user->hasPermission('payroll.prepare');
    }
}
