<?php

namespace App\Services;

use App\Mail\SystemMail;
use App\Models\User;
use App\Support\Totp;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Two-step sign-in: after the password, a code from an authenticator app or from an email.
 * One-time recovery codes cover a lost phone or mailbox.
 */
class TwoFactor
{
    public const METHODS = ['app' => 'Authenticator app', 'email' => 'Email'];

    public const TRIES = 5;

    public const BLOCK_SECONDS = 900;

    public const EMAIL_CODE_MINUTES = 10;

    public const RESEND_SECONDS = 60;

    private const SESSION_KEY = 'two_factor_user';

    // ---- This browser session -------------------------------------------------

    /** Signed in with the password, but the second step is still to come. */
    public function pending(Request $request, ?User $user): bool
    {
        return $user !== null && $user->hasTwoFactor()
            && (int) $request->session()->get(self::SESSION_KEY) !== (int) $user->id;
    }

    public function markPassed(Request $request, User $user): void
    {
        $request->session()->put(self::SESSION_KEY, $user->id);
    }

    // ---- Checking codes -------------------------------------------------------

    /**
     * Checks a sign-in code or a recovery code. Wrong tries are counted per account, whatever
     * address they come from; only someone who already has the password can reach this.
     */
    public function verify(User $user, string $code): bool
    {
        $this->countTry($user);
        $code = Str::lower(preg_replace('/[\s-]+/', '', $code));

        $valid = preg_match('/^\d{6}$/', $code)
            ? ($user->two_factor_method === 'app' ? $this->appCode($user, $code) : $this->emailCode($user, $code))
            : $this->recoveryCode($user, $code);

        if ($valid) {
            RateLimiter::clear($this->triesKey($user));
        }

        return $valid;
    }

    /** Checks the first code while two-step sign-in is being set up. */
    public function verifySetup(User $user, string $method, ?string $secret, string $code): bool
    {
        $this->countTry($user);
        $code = preg_replace('/\s+/', '', $code);
        $valid = preg_match('/^\d{6}$/', $code)
            && ($method === 'app' ? ($secret !== null && Totp::match($secret, $code) !== null) : $this->emailCode($user, $code));

        if ($valid) {
            RateLimiter::clear($this->triesKey($user));
        }

        return $valid;
    }

    private function countTry(User $user): void
    {
        // Counted before the check, so many requests at once cannot slip past the limit.
        if (RateLimiter::hit($this->triesKey($user), self::BLOCK_SECONDS) > self::TRIES) {
            $minutes = max(1, (int) ceil(RateLimiter::availableIn($this->triesKey($user)) / 60));

            throw ValidationException::withMessages([
                'code' => 'Too many wrong codes. Try again in '.$minutes.' '.Str::plural('minute', $minutes).'.',
            ]);
        }
    }

    /** Each app code works once, so one seen over someone's shoulder cannot be used again. */
    private function appCode(User $user, string $code): bool
    {
        $step = Totp::match((string) $user->two_factor_secret, $code);

        return $step !== null && DB::table('users')->where('id', $user->id)
            ->where(fn ($q) => $q->whereNull('two_factor_last_step')->orWhere('two_factor_last_step', '<', $step))
            ->update(['two_factor_last_step' => $step]) === 1;
    }

    private function emailCode(User $user, string $code): bool
    {
        $expected = Cache::get($this->emailKey($user));
        if (! is_string($expected) || ! hash_equals($expected, $this->hash($user->id.'|'.$user->email.'|'.$code))) {
            return false;
        }
        Cache::forget($this->emailKey($user));
        RateLimiter::clear($this->resendKey($user));

        return true;
    }

    private function recoveryCode(User $user, string $code): bool
    {
        return DB::transaction(function () use ($user, $code) {
            $fresh = User::whereKey($user->id)->lockForUpdate()->first();
            $codes = $fresh->two_factor_recovery_codes ?? [];
            $left = array_values(array_filter($codes, fn ($hash) => ! hash_equals($hash, $this->hash($code))));
            if (count($left) === count($codes)) {
                return false;
            }
            $fresh->forceFill(['two_factor_recovery_codes' => $left])->save();
            $user->refresh();

            return true;
        });
    }

    // ---- Email codes ----------------------------------------------------------

    /** Emails a code. Returns "sent", "recent" (one went out less than a minute ago) or "failed". */
    public function sendEmailCode(User $user): string
    {
        if (RateLimiter::tooManyAttempts($this->resendKey($user), 1)) {
            return 'recent';
        }
        RateLimiter::hit($this->resendKey($user), self::RESEND_SECONDS);

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        Cache::put($this->emailKey($user), $this->hash($user->id.'|'.$user->email.'|'.$code), now()->addMinutes(self::EMAIL_CODE_MINUTES));

        try {
            Mail::to($user->email)->send(new SystemMail(
                subjectLine: 'Your '.config('app.name', 'ElevateHer360').' sign-in code',
                heading: 'Your code is '.$code,
                lines: [
                    'Enter this code to continue. It works once and expires in '.self::EMAIL_CODE_MINUTES.' minutes.',
                    'Never share it. Our team will not ask you for it.',
                    'If you did not ask for this code, someone may know your password. Change it now.',
                ],
                greeting: 'Hello '.$user->name,
            ));
        } catch (\Throwable $e) {
            report($e);
            Cache::forget($this->emailKey($user));
            RateLimiter::clear($this->resendKey($user));

            return 'failed';
        }

        return 'sent';
    }

    // ---- Turning it on and off ------------------------------------------------

    /** @return list<string> The recovery codes, to show once. */
    public function enable(User $user, string $method, ?string $secret): array
    {
        $user->forceFill([
            'two_factor_method' => $method,
            'two_factor_secret' => $method === 'app' ? $secret : null,
            'two_factor_last_step' => $method === 'app' ? Totp::step() : null,
            'two_factor_confirmed_at' => now(),
        ])->save();
        $this->tell($user, 'Two-step sign-in is on', 'Signing in now also needs a code from your '.($method === 'app' ? 'authenticator app.' : 'email.'));

        return $this->newRecoveryCodes($user);
    }

    /** @return list<string> */
    public function newRecoveryCodes(User $user): array
    {
        $letters = 'abcdefghjkmnpqrstuvwxyz';
        $codes = [];
        for ($i = 0; $i < 8; $i++) {
            $code = '';
            for ($j = 0; $j < 12; $j++) {
                $code .= $letters[random_int(0, strlen($letters) - 1)];
            }
            $codes[] = $code;
        }
        $user->forceFill(['two_factor_recovery_codes' => array_map($this->hash(...), $codes)])->save();

        return array_map(fn ($code) => implode('-', str_split($code, 4)), $codes);
    }

    public function disable(User $user, bool $byAdministrator = false): void
    {
        $user->forceFill(self::cleared())->save();
        Cache::forget($this->emailKey($user));
        RateLimiter::clear($this->triesKey($user));
        $this->tell($user, 'Two-step sign-in is off', ($byAdministrator ? 'An administrator turned it off for your account.' : 'It was turned off from your account.').' Signing in now needs only your password.');
    }

    /** @return array<string, null> */
    public static function cleared(): array
    {
        return [
            'two_factor_method' => null, 'two_factor_secret' => null, 'two_factor_recovery_codes' => null,
            'two_factor_last_step' => null, 'two_factor_confirmed_at' => null,
        ];
    }

    private function tell(User $user, string $heading, string $line): void
    {
        try {
            Mail::to($user->email)->send(new SystemMail(
                subjectLine: $heading.' - '.config('app.name', 'ElevateHer360'),
                heading: $heading,
                lines: [$line, 'If this was not you, change your password and contact support straight away.'],
                greeting: 'Hello '.$user->name,
            ));
        } catch (\Throwable $e) {
            report($e);
        }
    }

    private function hash(string $value): string
    {
        return hash_hmac('sha256', $value, (string) config('app.key'));
    }

    private function triesKey(User $user): string
    {
        return 'two-factor-tries:'.$user->id;
    }

    private function resendKey(User $user): string
    {
        return 'two-factor-resend:'.$user->id;
    }

    private function emailKey(User $user): string
    {
        return 'two-factor-email:'.$user->id;
    }
}
