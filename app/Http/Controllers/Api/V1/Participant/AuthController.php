<?php

namespace App\Http\Controllers\Api\V1\Participant;

use App\Http\Controllers\Controller;
use App\Support\AppTwoFactor;
use Illuminate\Http\Request;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function login(Request $request)
    {
        $credentials = $request->validate([
            'email' => ['required','email'],
            'password' => ['required','string'],
            'device_name' => ['nullable','string','max:120'],
            'code' => ['nullable', 'string', 'max:40'],
        ]);

        app(\App\Services\SignInGuard::class)->ensureAllowed($request);

        $user = User::where('email', strtolower(trim($credentials['email'])))->first();

        if (! $user || ! Hash::check($credentials['password'], $user->password)) {
            app(\App\Services\SignInGuard::class)->failed($request, 'app');

            throw ValidationException::withMessages([
                'email' => ['Invalid email or password.'],
            ]);
        }

        app(\App\Services\SignInGuard::class)->succeeded($request);
        \App\Support\AppSignIn::prepare($user);

        if (! $user->isParticipant() || ! $user->isActive()) {
            throw ValidationException::withMessages([
                'email' => ['This account is not authorised for the participant mobile app.'],
            ]);
        }

        if ($stop = AppTwoFactor::check($user, $credentials['code'] ?? null)) {
            return $stop;
        }

        app(\App\Services\SignInRecorder::class)->record($user, $request, 'app');

        $token = $user->createToken(
            $credentials['device_name'] ?? 'ElevateHer360 Participant App',
            ['participant']
        );

        return response()->json([
            'token' => $token->plainTextToken,
            'token_type' => 'Bearer',
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'participant_code' => $user->participant_code,
                'phone' => $user->phone,
                'email_verified' => $user->hasVerifiedEmail(),
                'must_change_password' => (bool) $user->must_change_password,
            ],
        ]);
    }

    /**
     * Resend the participant's email verification link.
     */
    public function resendVerification(Request $request)
    {
        $user = $request->user();

        if ($user->hasVerifiedEmail()) {
            return response()->json(['message' => 'Your email is already verified.']);
        }

        if (! app(\App\Services\EmailVerificationSender::class)->send($user)) {
            return response()->json(['message' => \App\Services\EmailVerificationSender::FAILED_MESSAGE], 503);
        }

        return response()->json(['message' => 'Verification link sent. Please check your inbox.']);
    }

    public function logout(Request $request)
    {
        $request->user()?->currentAccessToken()?->delete();

        return response()->json(['message' => 'Signed out successfully.']);
    }
}
