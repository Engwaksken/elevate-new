<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Sends http:// visitors to https://, so passwords are never sent unencrypted. Live site only. */
class ForceHttps
{
    public function handle(Request $request, Closure $next): Response
    {
        if (
            app()->isProduction()
            && $request->isMethodSafe()
            && ! $request->isSecure()
            // Already https in the browser when a proxy in front of the site handles the certificate.
            && strtolower((string) $request->headers->get('X-Forwarded-Proto')) !== 'https'
            && str_starts_with((string) config('app.url'), 'https://')
            && $request->getHost() === parse_url((string) config('app.url'), PHP_URL_HOST)
        ) {
            return redirect()->to('https://'.$request->getHost().$request->getRequestUri(), 301);
        }

        return $next($request);
    }
}
