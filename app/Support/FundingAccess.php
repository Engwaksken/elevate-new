<?php

namespace App\Support;

use App\Models\FundingOpportunity;
use App\Models\User;
use Illuminate\Support\Facades\Schema;

/** The Executive Director's office keeps the funding pipeline; finance records the income. Changeable under Roles. */
final class FundingAccess
{
    public const PERMISSIONS = ['fundraising.view' => 'Fundraising View', 'fundraising.manage' => 'Fundraising Manage'];

    /** Role slug => permissions given when the module is installed. */
    public const ROLE_GRANTS = [
        'executive-director' => ['fundraising.view', 'fundraising.manage'],
        'operations-lead' => ['fundraising.view'],
        'finance' => ['fundraising.view'],
        'accountant' => ['fundraising.view'],
    ];

    public static function ready(): bool
    {
        static $ready = false;

        return $ready = $ready || Schema::hasTable('income_targets');
    }

    /** Sees every opportunity and all income. */
    public static function sees(?User $user): bool
    {
        return $user !== null && $user->isStaff() && self::ready() && $user->hasAnyPermission(['fundraising.view', 'fundraising.manage', 'finance.view', 'finance.manage', 'finance.approve']);
    }

    /** Adds, assigns and closes opportunities, and sets the income targets. */
    public static function manages(?User $user): bool
    {
        return self::sees($user) && $user->hasPermission('fundraising.manage');
    }

    public static function recordsIncome(?User $user): bool
    {
        return self::sees($user) && $user->hasPermission('finance.manage');
    }

    /** Someone made responsible for an opportunity opens and updates that one. */
    public static function opens(?User $user): bool
    {
        return self::sees($user) || ($user !== null && $user->isStaff() && $user->isActive() && self::ready() && FundingOpportunity::where('owner_user_id', $user->id)->exists());
    }
}
