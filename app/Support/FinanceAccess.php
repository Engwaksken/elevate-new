<?php

namespace App\Support;

use App\Models\User;

/** Finance module access: view lists, manage (budget lines, vouchers), approve (requisitions, vouchers). */
final class FinanceAccess
{
    public static function canView(?User $user): bool
    {
        return $user !== null && $user->hasAnyPermission(['finance.view', 'finance.manage', 'finance.approve']);
    }

    public static function canManage(?User $user): bool
    {
        return $user !== null && $user->hasPermission('finance.manage');
    }

    public static function canApprove(?User $user): bool
    {
        return $user !== null && $user->hasPermission('finance.approve');
    }

    /**
     * Maker-checker: nobody approves their own requisition or voucher,
     * except administrators (small teams may have only one).
     */
    public static function isIndependent(User $approver, ?int $makerId): bool
    {
        return $approver->isSuperAdmin() || $makerId === null || (int) $approver->id !== (int) $makerId;
    }
}
