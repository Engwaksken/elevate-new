<?php

namespace App\Support;

use App\Models\User;

/**
 * Brings an account into the same state the website's participant sign-in leaves it in, so a
 * password that works on the website also works in the app:
 * - imported learners who have a participant role but no account type become participants;
 * - a participant who registered (status "pending") is activated by signing in.
 * Staff, mentors and employers who are pending still wait for an administrator, as on the website.
 */
final class AppSignIn
{
    public const PARTICIPANT_ROLES = ['student', 'alumni', 'job-seeker', 'Student', 'Alumni', 'Job Seeker'];

    public static function prepare(User $user): void
    {
        if (! $user->isParticipant() && ! in_array($user->user_type, ['staff', 'mentor', 'employer'], true) && $user->hasAnyRole(self::PARTICIPANT_ROLES)) {
            $user->forceFill(['user_type' => 'participant'])->save();
        }
        if ($user->isParticipant() && $user->status === 'pending') {
            $user->forceFill(['status' => 'active'])->save();
        }
    }
}
