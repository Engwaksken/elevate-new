<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserHasPermission
{
    public function handle(Request $request, Closure $next, string $permission): Response
    {
        $user = $request->user();

        abort_unless($user, 403);
        abort_unless($user->isActive(), 403, 'Your account is not active.');

        if ($user->isSuperAdmin()) {
            return $next($request);
        }

        // "a.view|b.view": any one of the listed permissions is enough.
        abort_unless(
            $user->hasAnyPermission(explode('|', $permission)),
            403,
            'You do not have permission to access this page.'
        );

        return $next($request);
    }
}
