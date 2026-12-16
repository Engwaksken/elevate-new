<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Throwable;

/** Sends email verification links and reports honestly whether the email went out. */
class EmailVerificationSender
{
    public const FAILED_MESSAGE = 'We could not send the verification email right now. Please try again in a few minutes, or ask an administrator to check the email settings.';

    /** Seconds during which signing in again does not send another email. */
    private const SIGN_IN_COOLDOWN = 120;

    /** Returns false when the email could not be sent or is not being delivered. */
    public function send(User $user): bool
    {
        try {
            $user->sendEmailVerificationNotification();
        } catch (Throwable $e) {
            report($e);

            return false;
        }

        // Read after sending: settings saved in the admin are applied when the mailer is
        // first used. The "log" mailer only writes to the server log.
        return config('mail.default') !== 'log';
    }

    /** Send a fresh link at sign-in (the welcome email's link may have expired), at most once per cooldown. */
    public function sendAtSignIn(User $user): bool
    {
        $key = 'verification-email-at-sign-in:'.$user->getKey();

        if (! Cache::add($key, true, self::SIGN_IN_COOLDOWN)) {
            return true;
        }

        if ($this->send($user)) {
            return true;
        }

        Cache::forget($key);

        return false;
    }
}
