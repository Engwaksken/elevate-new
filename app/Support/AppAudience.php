<?php

namespace App\Support;

use App\Models\User;

/**
 * Which parts of the mobile app an account may use.
 *
 * Participants keep the learning app. Staff, mentors and employers get the
 * workspace; one account can hold several of these (a staff member who also
 * mentors sees both).
 */
final class AppAudience
{
    public const PARTICIPANT = 'participant';
    public const STAFF = 'staff';
    public const MENTOR = 'mentor';
    public const EMPLOYER = 'employer';

    /** @return list<string> */
    public static function for(?User $user): array
    {
        if (! $user) {
            return [];
        }

        if ($user->isParticipant()) {
            return [self::PARTICIPANT];
        }

        $audiences = [];
        if ($user->isStaff() || $user->isSuperAdmin()) {
            $audiences[] = self::STAFF;
        }
        if ($user->isMentor() || $user->hasRole('mentor')) {
            $audiences[] = self::MENTOR;
        }
        if ($user->isEmployer() || $user->hasRole('employer')) {
            $audiences[] = self::EMPLOYER;
        }

        return $audiences;
    }

    /** The main experience: participant, otherwise the first workspace audience. */
    public static function primary(?User $user): ?string
    {
        return self::for($user)[0] ?? null;
    }

    public static function has(?User $user, string $audience): bool
    {
        return in_array($audience, self::for($user), true);
    }

    public static function usesWorkspace(?User $user): bool
    {
        return array_intersect(self::for($user), [self::STAFF, self::MENTOR, self::EMPLOYER]) !== [];
    }
}
