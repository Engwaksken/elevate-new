<?php

namespace App\Support;

use App\Models\User;
use App\Services\ItSupportTicketService;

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

    /** Who did what in finance: the finance team, IT and administrators, not everyone who can read the reports. */
    public static function canSeeActivityLog(?User $user): bool
    {
        return self::canManage($user) || ($user !== null && $user->isActive() && $user->hasRole(ItSupportTicketService::SUPPORT_ROLES));
    }

    /** Compact money for stat cards: 9,000,000 -> 9M, 4,190,000 -> 4.19M, 85,000 -> 85K. */
    public static function compact(float|int|string|null $amount): string
    {
        $n = (float) $amount;
        $abs = abs($n);
        [$div, $suffix] = match (true) {
            $abs >= 1e9 => [1e9, 'B'], $abs >= 1e6 => [1e6, 'M'], $abs >= 1e4 => [1e3, 'K'], default => [1, ''],
        };

        return $suffix === '' ? number_format($n) : rtrim(rtrim(number_format($n / $div, 2), '0'), '.').$suffix;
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
