<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AccountSessions;
use App\Services\AuditService;
use App\Services\TwoFactor;
use App\Support\Totp;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Each person turns two-step sign-in on or off for their own account. */
class TwoFactorSettingsController extends Controller
{
    private const SETUP = 'two_factor_setup';

    public function __construct(private TwoFactor $twoFactor, private AuditService $audit) {}

    public function show(Request $request)
    {
        $user = $request->user();
        $setup = $request->session()->get(self::SETUP);
        $secret = isset($setup['secret']) ? Crypt::decryptString($setup['secret']) : null;

        return response()->view('auth.two-factor.settings', [
            'user' => $user,
            'setup' => $setup['method'] ?? null,
            'secret' => $secret,
            'qr' => $secret ? (string) \SimpleSoftwareIO\QrCode\Facades\QrCode::format('svg')->size(210)->margin(1)
                ->generate(Totp::uri($secret, $user->email, (string) config('app.name', 'ElevateHer360'))) : null,
            'recoveryCodes' => $request->session()->get('recovery_codes'),
        ])->header('Cache-Control', 'no-store, private');
    }

    public function start(Request $request)
    {
        $data = $request->validate([
            'method' => ['required', Rule::in(array_keys(TwoFactor::METHODS))],
            'current_password' => ['required', 'string'],
        ], ['method.required' => 'Choose the authenticator app or email.']);
        $user = $request->user();
        $this->checkPassword($user, $data['current_password']);

        if ($data['method'] === 'email' && $this->twoFactor->sendEmailCode($user) === 'failed') {
            return back()->with('error', 'We could not send an email to '.$user->email.'. Use the authenticator app, or try again later.');
        }

        $request->session()->put(self::SETUP, [
            'method' => $data['method'],
            'secret' => $data['method'] === 'app' ? Crypt::encryptString(Totp::secret()) : null,
        ]);

        return redirect()->route('two-factor.settings');
    }

    public function confirm(Request $request)
    {
        $setup = $request->session()->get(self::SETUP);
        if (! $setup) {
            return redirect()->route('two-factor.settings')->with('error', 'That took too long. Please start again.');
        }
        $data = $request->validate(['code' => ['required', 'string', 'max:40']], ['code.required' => 'Enter the 6-digit code.']);
        $user = $request->user();
        $secret = $setup['secret'] ? Crypt::decryptString($setup['secret']) : null;

        if (! $this->twoFactor->verifySetup($user, $setup['method'], $secret, $data['code'])) {
            throw ValidationException::withMessages(['code' => $setup['method'] === 'app'
                ? 'That code is not right. Enter the newest one, and check that your phone sets its time automatically.'
                : 'That code is wrong or has expired.']);
        }

        $codes = $this->twoFactor->enable($user, $setup['method'], $secret);
        $this->audit->log('auth', 'two_factor_enabled', $user, [], ['method' => $setup['method']]);

        $request->session()->forget(self::SETUP);
        $request->session()->regenerate();
        $this->twoFactor->markPassed($request, $user);
        app(AccountSessions::class)->endOthers($user, $request->session()->getId());

        return redirect()->route('two-factor.settings')->with('recovery_codes', $codes)
            ->with('success', 'Two-step sign-in is on. Your other devices were signed out.');
    }

    public function cancel(Request $request)
    {
        $request->session()->forget(self::SETUP);

        return redirect()->route('two-factor.settings');
    }

    public function recoveryCodes(Request $request)
    {
        $user = $request->user();
        abort_unless($user->hasTwoFactor(), 404);
        $this->checkPassword($user, (string) $request->validate(['current_password' => ['required', 'string']])['current_password']);
        $codes = $this->twoFactor->newRecoveryCodes($user);
        $this->audit->log('auth', 'two_factor_recovery_codes_replaced', $user);

        return redirect()->route('two-factor.settings')->with('recovery_codes', $codes)
            ->with('success', 'New recovery codes made. The old ones no longer work.');
    }

    public function destroy(Request $request)
    {
        $user = $request->user();
        $this->checkPassword($user, (string) $request->validate(['current_password' => ['required', 'string']])['current_password']);
        if ($user->hasTwoFactor()) {
            $this->twoFactor->disable($user);
            $this->audit->log('auth', 'two_factor_disabled', $user);
        }
        $request->session()->forget(self::SETUP);

        return redirect()->route('two-factor.settings')->with('success', 'Two-step sign-in is off.');
    }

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
