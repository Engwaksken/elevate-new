<?php

namespace App\Support;

use App\Models\StaffComplaint;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Who receives and handles staff complaints. A complaint to HR goes to users
 * with the HR role; one to the Executive Director to users with that role.
 * When nobody holds the role, administrators receive it instead. Nobody else
 * can see a complaint, so a complaint to the Executive Director stays out of
 * HR's sight.
 */
final class ComplaintAccess
{
    public const ROLES = [
        'hr' => ['hr', 'HR'],
        'executive_director' => ['executive-director'],
    ];

    public const FALLBACK_ROLES = ['administrator', 'Administrator', 'super-administrator', 'super-admin'];

    public static function handlers(string $recipient): Collection
    {
        $users = self::withRoles(self::ROLES[$recipient] ?? []);

        return $users->isNotEmpty() ? $users : self::withRoles(self::FALLBACK_ROLES);
    }

    /** @return array<string> recipient keys whose complaints this user handles */
    public static function recipientsFor(?User $user): array
    {
        if (! $user || ! $user->isActive()) {
            return [];
        }

        return array_values(array_filter(array_keys(StaffComplaint::RECIPIENTS),
            fn ($recipient) => self::handlers($recipient)->contains('id', $user->id)));
    }

    public static function canHandle(?User $user, StaffComplaint $complaint): bool
    {
        return in_array($complaint->recipient, self::recipientsFor($user), true);
    }

    public static function canView(?User $user, StaffComplaint $complaint): bool
    {
        return $user && ((int) $complaint->user_id === (int) $user->id || self::canHandle($user, $complaint));
    }

    private static function withRoles(array $roles): Collection
    {
        return $roles ? User::query()->where('status', 'active')
            ->whereHas('roles', fn ($r) => $r->whereIn('slug', $roles)->orWhereIn('name', $roles))
            ->orderBy('name')->get() : collect();
    }
}
