<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Users signed in with a temporary password (set by an administrator) must choose
 * their own before they can use any other page.
 */
class EnsurePasswordChanged
{
    /** Routes that stay reachable while a password change is pending. */
    private const ALLOWED = [
        'password.change', 'password.change.update',
        'logout', 'admin.logout', 'partners.logout',
        'verification.*',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || ! $user->must_change_password || $request->routeIs(...self::ALLOWED)) {
            return $next($request);
        }

        // Unverified staff verify their email first (the welcome email says so);
        // the password change follows on their next page.
        if (! $user->hasVerifiedEmail()) {
            return $next($request);
        }

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'You must change your temporary password before continuing.',
                'code' => 'PASSWORD_CHANGE_REQUIRED',
                'redirect' => route('password.change'),
            ], 403);
        }

        // guest() remembers the page they asked for, so they land there afterwards.
        return redirect()->guest(route('password.change'));
    }
}
