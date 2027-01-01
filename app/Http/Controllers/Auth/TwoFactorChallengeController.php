<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\SignInRecorder;
use App\Services\TwoFactor;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** The page between the password and the account: enter the code. */
class TwoFactorChallengeController extends Controller
{
    public function __construct(private TwoFactor $twoFactor) {}

    public function show(Request $request)
    {
        $user = $request->user();
        if (! $this->twoFactor->pending($request, $user)) {
            return redirect($this->home($user));
        }

        // The first code goes out by itself; later ones only when asked for.
        $sent = null;
        if ($user->two_factor_method === 'email' && ! $request->session()->has('two_factor_emailed')) {
            $sent = $this->twoFactor->sendEmailCode($user);
            if ($sent !== 'failed') {
                $request->session()->put('two_factor_emailed', true);
            }
        }

        return view('auth.two-factor.challenge', ['user' => $user, 'emailFailed' => $sent === 'failed']);
    }

    public function verify(Request $request)
    {
        $user = $request->user();
        if (! $this->twoFactor->pending($request, $user)) {
            return redirect($this->home($user));
        }

        $data = $request->validate(['code' => ['required', 'string', 'max:40']], ['code.required' => 'Enter your code.']);

        if (! $this->twoFactor->verify($user, $data['code'])) {
            throw ValidationException::withMessages(['code' => 'That code is wrong or has expired. Try the newest one.']);
        }

        $request->session()->regenerate();
        $request->session()->forget('two_factor_emailed');
        $this->twoFactor->markPassed($request, $user);
        app(SignInRecorder::class)->record($user, $request, 'web');

        return redirect()->intended($this->home($user));
    }

    public function resend(Request $request)
    {
        $user = $request->user();
        if (! $this->twoFactor->pending($request, $user) || $user->two_factor_method !== 'email') {
            return redirect()->route('two-factor.challenge');
        }

        return match ($this->twoFactor->sendEmailCode($user)) {
            'sent' => back()->with('success', 'We emailed you a new code. Older codes no longer work.'),
            'recent' => back()->with('warning', 'We sent a code less than a minute ago. Check your inbox and spam folder first.'),
            default => back()->with('error', 'We could not send the email. Try again shortly, or use a recovery code.'),
        };
    }

    private function home($user): string
    {
        return match ($user->user_type) {
            'staff' => route('admin.dashboard'),
            'mentor' => route('mentorship.dashboard'),
            'employer' => route('employer.jobs.index'),
            default => route('dashboard'),
        };
    }
}
