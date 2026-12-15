<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Participants must set at least one goal before they start course lessons.
 *
 * Appended to the web group it works like the forced password change: a
 * participant without a goal is sent to the "set your first goal" page from
 * any page they open (so the next sign-in lands there), and returns to the
 * page they asked for once a goal is saved.
 *
 * As route middleware (alias `goal.set`) it hard-blocks lesson routes, web and
 * API: JSON callers (the mobile app) get 403 with code GOAL_REQUIRED.
 */
class EnsureParticipantHasGoal
{
    /** Routes that stay reachable while the first goal is pending. */
    private const ALLOWED = [
        'goals.first', 'profile.goals.store',
        'logout', 'admin.logout', 'partners.logout',
        'verification.*', 'password.change', 'password.change.update',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || $request->routeIs(...self::ALLOWED)) {
            return $next($request);
        }

        // Email verification and a pending temporary-password change come first.
        if (! $user->hasVerifiedEmail() || $user->must_change_password) {
            return $next($request);
        }

        if (! method_exists($user, 'needsFirstGoal') || ! $user->needsFirstGoal()) {
            return $next($request);
        }

        if ($request->expectsJson() || $request->is('api/*')) {
            // Background polling on ordinary pages (notifications etc.) keeps working;
            // only lesson routes, which carry this as route middleware, are refused.
            if (! $this->isLessonRoute($request)) {
                return $next($request);
            }

            return response()->json([
                'message' => 'Set at least one goal before you start your course lessons.',
                'code' => 'GOAL_REQUIRED',
                'redirect' => route('goals.first'),
            ], 403);
        }

        // guest() remembers the page they asked for, so they land there afterwards.
        return redirect()->guest(route('goals.first'));
    }

    private function isLessonRoute(Request $request): bool
    {
        return $request->routeIs('learning.lesson.*', 'api.participant.lessons.*');
    }
}
