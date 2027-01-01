<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Who does which step of the Accountant -> Head of Finance -> Executive Director sequence.
 *
 * Being an administrator is not enough for any step: a person needs the finance role itself.
 * Only the Executive Director role held on the account itself (not through a department) authorizes,
 * and the Executive Director never does the two finance steps as well.
 */
final class FinanceRoles
{
    public const EXECUTIVE_ROLE = 'executive-director';

    public const STAGE_LABELS = ['review' => 'Accountant review', 'approve' => 'Financial approval', 'authorize' => 'Executive Director authorization'];

    public static function isExecutive(?User $user): bool
    {
        return $user !== null && $user->isStaff() && $user->isActive()
            && $user->roles()->where('slug', self::EXECUTIVE_ROLE)->exists();
    }

    public static function reviews(?User $user): bool
    {
        return self::holds($user, 'finance.manage');
    }

    public static function approves(?User $user): bool
    {
        return self::holds($user, 'finance.approve');
    }

    /** Payments are made by the finance officers who manage vouchers today. */
    public static function pays(?User $user): bool
    {
        return self::holds($user, 'finance.manage');
    }

    public static function isFinance(?User $user): bool
    {
        return self::reviews($user) || self::approves($user);
    }

    /** Finance and the Executive Director: refunds, authorizations and confidential discussions. */
    public static function isTeam(?User $user): bool
    {
        return self::isExecutive($user) || self::isFinance($user);
    }

    public static function does(string $stage, ?User $user): bool
    {
        return match ($stage) {
            'review' => self::reviews($user),
            'approve' => self::approves($user),
            'authorize' => self::isExecutive($user),
            default => false,
        };
    }

    /** Active staff who do this step, except the given people. */
    public static function forStage(string $stage, array $exceptIds = []): Collection
    {
        return self::staff($exceptIds)->filter(fn (User $user) => self::does($stage, $user))->values();
    }

    public static function team(array $exceptIds = []): Collection
    {
        return self::staff($exceptIds)->filter(fn (User $user) => self::isTeam($user))->values();
    }

    public static function roleLabel(User $user): string
    {
        return match (true) {
            self::isExecutive($user) => 'Executive Director',
            self::approves($user) => 'Head of Finance',
            self::reviews($user) => 'Accountant',
            default => 'Staff',
        };
    }

    private static function staff(array $exceptIds): Collection
    {
        return User::where('user_type', 'staff')->where('status', 'active')->whereKeyNot(array_filter($exceptIds) ?: [0])->orderBy('name')->get();
    }

    private static function holds(?User $user, string $permission): bool
    {
        return $user !== null && $user->isStaff() && $user->isActive()
            && $user->holdsPermission($permission) && ! self::isExecutive($user);
    }
}
