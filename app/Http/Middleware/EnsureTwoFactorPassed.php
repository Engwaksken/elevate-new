<?php

namespace App\Http\Middleware;

use App\Services\TwoFactor;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Nothing opens until the second sign-in step is done. Checking every request (not each sign-in
 * form) covers passwords, Google/Microsoft and "remember me" alike. On the API only requests that
 * use the website session are checked: app tokens are given out after the second step.
 */
class EnsureTwoFactorPassed
{
    private const ALLOWED = [
        'two-factor.challenge', 'two-factor.verify', 'two-factor.resend',
        'logout', 'admin.logout', 'partners.logout',
        'branding.asset', 'manifest',
    ];

    public function __construct(private TwoFactor $twoFactor) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->hasSession() || $request->routeIs(...self::ALLOWED)
            || ! $this->twoFactor->pending($request, Auth::guard('web')->user())) {
            return $next($request);
        }

        if ($request->expectsJson() || $request->is('api/*')) {
            return response()->json([
                'message' => 'Finish signing in with your code first.',
                'code' => 'TWO_FACTOR_PENDING',
                'redirect' => route('two-factor.challenge'),
            ], 403);
        }

        return redirect()->guest(route('two-factor.challenge'));
    }
}
