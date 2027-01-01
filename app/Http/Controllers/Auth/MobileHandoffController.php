<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Api\V1\Workspace\HomeController;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;

/**
 * Opens the website from the mobile app already signed in. The link is
 * signed, lasts two minutes and works once (see Workspace\HomeController::webLink).
 */
class MobileHandoffController extends Controller
{
    public function __invoke(Request $request)
    {
        abort_unless($request->hasValidSignature(), 403, 'This link has expired. Open it again from the app.');

        $userId = Cache::pull('mobile-handoff:'.$request->query('nonce'));
        abort_unless($userId && (int) $userId === (int) $request->query('user'), 403, 'This link has already been used. Open it again from the app.');

        $user = User::find($userId);
        abort_unless($user && $user->isActive(), 403, 'Your account is not active.');

        if (Auth::check()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
        }

        Auth::guard('web')->login($user);
        $request->session()->regenerate();
        // The app was given its token only after the second step.
        app(\App\Services\TwoFactor::class)->markPassed($request, $user);
        app(\App\Services\SignInRecorder::class)->record($user, $request, 'app-web');

        return redirect(HomeController::safePath($request->query('to')) ?? '/');
    }
}
