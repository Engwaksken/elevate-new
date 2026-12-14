<?php

namespace App\Http\Middleware;

use App\Support\AppAudience;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The mobile workspace API: active staff, mentor and employer accounts.
 * An optional audience narrows a route group (workspace.api:staff).
 */
class EnsureWorkspaceApi
{
    public function handle(Request $request, Closure $next, ?string $audience = null): Response
    {
        $user = $request->user();

        abort_unless($user && $user->isActive() && AppAudience::usesWorkspace($user), 403, 'This is for staff, mentor and employer accounts.');

        if ($audience) {
            abort_unless(AppAudience::has($user, $audience), 403, match ($audience) {
                AppAudience::STAFF => 'This is for staff accounts.',
                AppAudience::MENTOR => 'This is for mentor accounts.',
                AppAudience::EMPLOYER => 'This is for employer accounts.',
                default => 'You do not have access to this.',
            });
        }

        // Staff must have verified their email, as on the website.
        if ($audience === AppAudience::STAFF) {
            abort_unless($user->hasVerifiedEmail(), 403, 'Verify your email address before using the staff workspace.');
        }

        return $next($request);
    }
}
