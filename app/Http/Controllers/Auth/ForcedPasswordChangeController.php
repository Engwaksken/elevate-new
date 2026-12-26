<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class ForcedPasswordChangeController extends Controller
{
    public function show(Request $request)
    {
        if (! $request->user()->must_change_password) {
            return redirect($this->home($request));
        }

        return view('auth.change-password', ['user' => $request->user()]);
    }

    public function update(Request $request)
    {
        $user = $request->user();

        $data = $request->validate([
            'password' => ['required', 'confirmed', Password::min(8)->mixedCase()->numbers()],
        ]);

        if (Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages([
                'password' => 'Choose a new password that is different from your temporary password.',
            ]);
        }

        $user->forceFill([
            'password' => Hash::make($data['password']),
            'must_change_password' => false,
        ])->save();

        $request->session()->regenerate();
        app(\App\Services\AccountSessions::class)->endOthers($user, $request->session()->getId());

        return redirect()->intended($this->home($request))
            ->with('success', 'Your password has been changed.');
    }

    private function home(Request $request): string
    {
        return match ($request->user()->user_type) {
            'staff' => route('admin.dashboard'),
            'mentor' => route('mentorship.dashboard'),
            'employer' => route('employer.jobs.index'),
            default => route('dashboard'),
        };
    }
}
