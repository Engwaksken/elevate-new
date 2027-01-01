<?php

namespace App\Support;

use App\Models\User;
use App\Services\TwoFactor;
use Illuminate\Http\JsonResponse;

/** Second step of the mobile app's sign-in. The app sends the same request again with `code`. */
final class AppTwoFactor
{
    /** Null when sign-in may go on. Older apps without a code box simply show the message. */
    public static function check(User $user, ?string $code): ?JsonResponse
    {
        if (! $user->hasTwoFactor()) {
            return null;
        }

        $twoFactor = app(TwoFactor::class);
        $email = $user->two_factor_method === 'email';

        if (trim((string) $code) === '') {
            if ($email && $twoFactor->sendEmailCode($user) === 'failed') {
                return self::refuse('We could not email your code. Use a recovery code, or try again shortly.', 'TWO_FACTOR_EMAIL');
            }

            return $email
                ? self::refuse('Enter the 6-digit code we emailed you. If there is no box for it, update the app.', 'TWO_FACTOR_EMAIL')
                : self::refuse('Enter the 6-digit code from your authenticator app. If there is no box for it, update this app.', 'TWO_FACTOR_APP');
        }

        return $twoFactor->verify($user, $code)
            ? null
            : self::refuse('That code is wrong or has expired. Try the newest one.', 'TWO_FACTOR_WRONG');
    }

    private static function refuse(string $message, string $code): JsonResponse
    {
        return response()->json(['message' => $message, 'code' => $code, 'errors' => ['code' => [$message]]], 422);
    }
}
