<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Auth\Concerns\ConfirmsPassword;
use App\Http\Controllers\Controller;
use App\Mail\SystemMail;
use App\Models\Passkey;
use App\Services\AuditService;
use App\Services\PasskeyService;
use App\Services\SignInRecorder;
use App\Services\TwoFactor;
use App\Support\RoleShell;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;
use RuntimeException;

/** Fingerprint sign-in: each person adds their own devices, then signs in without a password. */
class PasskeyController extends Controller
{
    use ConfirmsPassword;

    private const MAX_DEVICES = 10;

    public function __construct(private PasskeyService $passkeys, private AuditService $audit) {}

    public function index(Request $request)
    {
        return view('auth.passkeys', [
            'user' => $request->user(),
            'passkeys' => Passkey::where('user_id', $request->user()->id)->latest()->get(),
        ]);
    }

    public function registerOptions(Request $request): JsonResponse
    {
        $user = $request->user();
        $data = $request->validate(['current_password' => ['required', 'string']], ['current_password.required' => 'Enter your password.']);
        $this->checkPassword($user, $data['current_password']);

        if (Passkey::where('user_id', $user->id)->count() >= self::MAX_DEVICES) {
            return $this->refuse('You already have '.self::MAX_DEVICES.' devices. Remove one you no longer use first.');
        }

        return response()->json($this->passkeys->registrationOptions($request, $user));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'id' => ['required', 'string', 'max:1400'],
            'clientDataJSON' => ['required', 'string', 'max:4000'],
            'authenticatorData' => ['required', 'string', 'max:8000'],
            'publicKey' => ['required', 'string', 'max:4000'],
            'name' => ['nullable', 'string', 'max:80'],
        ]);
        $user = $request->user();

        try {
            $passkey = $this->passkeys->register($request, $user, $data, trim((string) ($data['name'] ?? '')) ?: 'My device');
        } catch (RuntimeException $e) {
            return $this->refuse($e->getMessage());
        }

        $this->audit->log('auth', 'fingerprint_added', $user, [], ['device' => $passkey->name]);
        try {
            Mail::to($user->email)->send(new SystemMail(
                subjectLine: 'Fingerprint sign-in was added - '.config('app.name', 'ElevateHer360'),
                heading: 'Fingerprint sign-in was added',
                lines: ['You can now sign in on this device without your password: '.$passkey->name.'.', 'If this was not you, change your password straight away. That also removes every fingerprint.'],
                greeting: 'Hello '.$user->name,
            ));
        } catch (\Throwable $e) {
            report($e);
        }
        $request->session()->flash('success', 'Done. Next time, choose "Sign in with fingerprint" on this device.');

        return response()->json(['redirect' => route('passkeys.index')]);
    }

    public function destroy(Request $request, int $passkey)
    {
        $device = Passkey::where('user_id', $request->user()->id)->findOrFail($passkey);
        $device->delete();
        $this->audit->log('auth', 'fingerprint_removed', $request->user(), ['device' => $device->name]);

        return redirect()->route('passkeys.index')->with('success', $device->name.' was removed. It can no longer sign in with a fingerprint.');
    }

    public function loginOptions(Request $request): JsonResponse
    {
        return response()->json($this->passkeys->loginOptions($request));
    }

    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'id' => ['required', 'string', 'max:1400'],
            'clientDataJSON' => ['required', 'string', 'max:4000'],
            'authenticatorData' => ['required', 'string', 'max:8000'],
            'signature' => ['required', 'string', 'max:4000'],
        ]);

        try {
            $user = $this->passkeys->login($request, $data);
        } catch (RuntimeException $e) {
            return $this->refuse($e->getMessage());
        }
        if (! $user->isActive()) {
            return $this->refuse('This account is not currently active. Please contact an administrator.');
        }

        Auth::login($user);
        $request->session()->regenerate();
        // The device and the person's fingerprint are already two steps, so no code is needed.
        if ($user->hasTwoFactor()) {
            app(TwoFactor::class)->markPassed($request, $user);
        }
        app(SignInRecorder::class)->record($user, $request, 'web');

        if ($user->isStaff()) {
            $request->session()->forget('url.intended');

            return response()->json(['redirect' => route($user->hasVerifiedEmail() ? 'admin.dashboard' : 'verification.notice')]);
        }

        // A stored staff address must not send anyone else into the admin area.
        $intended = (string) $request->session()->pull('url.intended');
        $path = (string) parse_url($intended, PHP_URL_PATH);
        $home = RoleShell::homeUrl($user) ?? route('dashboard');

        return response()->json(['redirect' => $intended !== '' && ! preg_match('#^/(admin|instructor)(/|$)#', $path) ? $intended : $home]);
    }

    private function refuse(string $message): JsonResponse
    {
        return response()->json(['message' => $message], 422);
    }
}
