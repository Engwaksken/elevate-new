<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\AppAudience;
use App\Support\AppTwoFactor;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * One mobile sign-in for every kind of account. Participants get the
 * learning app; staff, mentors and employers get the workspace. The
 * response says which (`audience`, `audiences`).
 */
class AuthController extends Controller
{
    public function login(Request $request)
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
            'device_name' => ['nullable', 'string', 'max:120'],
            'code' => ['nullable', 'string', 'max:40'],
        ]);

        app(\App\Services\SignInGuard::class)->ensureAllowed($request);

        $user = User::where('email', strtolower(trim($credentials['email'])))->first();

        if (! $user || ! Hash::check($credentials['password'], $user->password)) {
            app(\App\Services\SignInGuard::class)->failed($request, 'app');

            throw ValidationException::withMessages(['email' => ['Invalid email or password.']]);
        }

        app(\App\Services\SignInGuard::class)->succeeded($request);
        \App\Support\AppSignIn::prepare($user);
        $audiences = AppAudience::for($user);

        if ($audiences === []) {
            throw ValidationException::withMessages(['email' => ['This account cannot use the mobile app. Please sign in on the website.']]);
        }

        if (! $user->isActive()) {
            throw ValidationException::withMessages(['email' => [$user->status === 'pending'
                ? 'Your account is still awaiting approval.'
                : 'Your account is not active. Please contact an administrator.']]);
        }

        if ($stop = AppTwoFactor::check($user, $credentials['code'] ?? null)) {
            return $stop;
        }

        app(\App\Services\SignInRecorder::class)->record($user, $request, 'app');

        $participant = $audiences === [AppAudience::PARTICIPANT];
        $token = $user->createToken(
            $credentials['device_name'] ?? 'ElevateHer360 App',
            [$participant ? 'participant' : 'workspace']
        );

        return response()->json([
            'token' => $token->plainTextToken,
            'token_type' => 'Bearer',
            'audience' => $audiences[0],
            'audiences' => $audiences,
            'user' => self::userPayload($user),
        ]);
    }

    public function logout(Request $request)
    {
        $request->user()?->currentAccessToken()?->delete();

        return response()->json(['message' => 'Signed out successfully.']);
    }

    public static function userPayload(User $user): array
    {
        $audiences = AppAudience::for($user);

        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone,
            'user_type' => $user->user_type,
            'participant_code' => $user->participant_code,
            'audience' => $audiences[0] ?? null,
            'audiences' => $audiences,
            'roles' => $user->effectiveRolesQuery()->pluck('name')->values()->all(),
            'email_verified' => $user->hasVerifiedEmail(),
            'must_change_password' => (bool) $user->must_change_password,
        ];
    }
}
