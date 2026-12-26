<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** Signs out someone whose account was deactivated or suspended while they were signed in. */
class EndSuspendedSessions
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || ! in_array($user->status, ['inactive', 'suspended'], true)) {
            return $next($request);
        }

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        if ($request->expectsJson()) {
            return response()->json(['message' => 'Your account is not active.'], 403);
        }

        return redirect()->route($user->isStaff() ? 'admin.login' : 'login')
            ->withErrors(['email' => 'This account is not currently active.']);
    }
}
