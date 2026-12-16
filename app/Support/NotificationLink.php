<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Throwable;

/** The page a notification opens, or null when this person's roles do not allow it. */
final class NotificationLink
{
    public static function for(User $user, ?string $url): ?string
    {
        if (blank($url)) {
            return null;
        }
        $host = parse_url($url, PHP_URL_HOST);
        if ($host && ! in_array($host, [request()->getHost(), parse_url((string) config('app.url'), PHP_URL_HOST)], true)) {
            return $url;
        }

        try {
            $route = Route::getRoutes()->match(Request::create(parse_url($url, PHP_URL_PATH) ?: '/'));
        } catch (Throwable) {
            return $url;
        }

        foreach ($route->gatherMiddleware() as $middleware) {
            if (is_string($middleware) && str_starts_with($middleware, 'permission:')
                && ! $user->hasAnyPermission(preg_split('/[|,]/', substr($middleware, 11)))) {
                return null;
            }
        }

        return $url;
    }
}
