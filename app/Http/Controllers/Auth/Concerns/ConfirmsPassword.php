<?php

namespace App\Http\Controllers\Auth\Concerns;

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/** Asks for the password again before a change to how someone signs in. */
trait ConfirmsPassword
{
    private function checkPassword(User $user, string $password): void
    {
        $key = 'two-factor-password:'.$user->id;
        if (RateLimiter::hit($key, 900) > 5) {
            throw ValidationException::withMessages(['current_password' => 'Too many tries. Wait 15 minutes and try again.']);
        }
        if (! Hash::check($password, $user->password)) {
            throw ValidationException::withMessages(['current_password' => 'The password is incorrect.']);
        }
        RateLimiter::clear($key);
    }
}
