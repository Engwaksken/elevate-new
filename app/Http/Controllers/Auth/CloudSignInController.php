<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Auth\CloudSignIn;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Throwable;

/** Staff sign-in with the Google or Microsoft account that uses the same email as their staff account. */
class CloudSignInController extends Controller
{
    public function __construct(private CloudSignIn $signIn) {}

    public function redirect(Request $request, string $provider): RedirectResponse
    {
        abort_unless(CloudSignIn::enabled($provider), 404);

        $state = Str::random(40);
        $request->session()->put('cloud_sign_in', ['provider' => $provider, 'state' => $state]);

        return redirect()->away($this->signIn->authorizationUrl($provider, $state, $request->query('email')));
    }

    public function callback(Request $request, string $provider): RedirectResponse
    {
        abort_unless(CloudSignIn::enabled($provider), 404);
        $expected = $request->session()->pull('cloud_sign_in');
        $label = $provider === 'google' ? 'Google' : 'Microsoft';
        $fail = fn (string $message) => redirect()->route('admin.login')->with('error', $message);

        if ($request->filled('error')) {
            return $fail("{$label} sign-in was cancelled.");
        }
        if (! $expected || $expected['provider'] !== $provider || ! hash_equals($expected['state'], (string) $request->query('state')) || ! $request->filled('code')) {
            return $fail("The {$label} sign-in link expired. Please try again.");
        }

        try {
            $identity = $this->signIn->verifiedIdentity($provider, (string) $request->query('code'));
        } catch (Throwable $e) {
            report($e);

            return $fail("{$label} sign-in failed: ".$e->getMessage());
        }

        $user = User::whereRaw('LOWER(email) = ?', [$identity['email']])->first();
        if (! $user || ! $user->isStaff() || ! $user->isActive()) {
            return $fail("No active staff account uses {$identity['email']}. Sign in with your password, or ask an administrator to add this email.");
        }

        Auth::login($user);
        $request->session()->regenerate();

        // Google or Microsoft has just confirmed this address.
        if (! $user->hasVerifiedEmail()) {
            $user->markEmailAsVerified();
        }

        try {
            app(\App\Services\SignInRecorder::class)->record($user, $request, 'web');
        } catch (Throwable $e) {
            report($e);
        }
        $request->session()->forget('url.intended');

        return redirect()->route('admin.dashboard');
    }
}
