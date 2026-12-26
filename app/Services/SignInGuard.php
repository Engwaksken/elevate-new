<?php

namespace App\Services;

use App\Models\LoginAudit;
use App\Models\SecurityEvent;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Slows down password guessing on every sign-in form (web and app).
 *
 * Only failed attempts count. One address gets a few tries per account; one address
 * trying many accounts is stopped later, because a training venue shares one address.
 * An account is never locked for everybody, so an attacker cannot lock its owner out.
 */
class SignInGuard
{
    public const TRIES_PER_ACCOUNT = 5;

    public const ACCOUNT_BLOCK_SECONDS = 300;

    public const TRIES_PER_ADDRESS = 60;

    public const ADDRESS_BLOCK_SECONDS = 900;

    /** Call before checking the password. */
    public function ensureAllowed(Request $request): void
    {
        foreach ([[$this->accountKey($request), self::TRIES_PER_ACCOUNT], [$this->addressKey($request), self::TRIES_PER_ADDRESS]] as [$key, $max]) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                $minutes = max(1, (int) ceil(RateLimiter::availableIn($key) / 60));

                throw ValidationException::withMessages([
                    'email' => 'Too many failed sign-in attempts. Try again in '.$minutes.' '.Str::plural('minute', $minutes).', or reset your password.',
                ]);
            }
        }
    }

    /** Call when the email or password was wrong. */
    public function failed(Request $request, string $channel = 'web'): void
    {
        $account = RateLimiter::hit($this->accountKey($request), self::ACCOUNT_BLOCK_SECONDS);
        $address = RateLimiter::hit($this->addressKey($request), self::ADDRESS_BLOCK_SECONDS);

        // Keeping the record must never break the sign-in page.
        try {
            LoginAudit::create([
                'email' => $this->email($request),
                'successful' => false,
                'channel' => $channel,
                'ip_address' => $request->ip(),
                'user_agent' => Str::limit((string) $request->userAgent(), 1000, ''),
                'failure_reason' => 'Wrong email or password',
                'attempted_at' => now(),
            ]);

            if ($account === self::TRIES_PER_ACCOUNT) {
                $this->event($request, 'sign_in_blocked', 'warning', ['email' => $this->email($request)]);
            }
            if ($address === self::TRIES_PER_ADDRESS) {
                $this->event($request, 'address_blocked', 'high', ['failed_attempts' => $address]);
            }
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /** Call after a successful sign-in, so earlier typing mistakes are forgotten. */
    public function succeeded(Request $request): void
    {
        RateLimiter::clear($this->accountKey($request));
    }

    private function event(Request $request, string $type, string $severity, array $context): void
    {
        SecurityEvent::create([
            'event_type' => $type,
            'severity' => $severity,
            'ip_address' => $request->ip(),
            'user_agent' => Str::limit((string) $request->userAgent(), 1000, ''),
            'context' => $context,
            'occurred_at' => now(),
        ]);
    }

    private function email(Request $request): string
    {
        $email = $request->input('email');

        return Str::limit(Str::lower(trim(is_string($email) ? $email : '')), 190, '');
    }

    private function accountKey(Request $request): string
    {
        return 'sign-in:'.sha1($this->email($request).'|'.$request->ip());
    }

    private function addressKey(Request $request): string
    {
        return 'sign-in-address:'.sha1((string) $request->ip());
    }
}
