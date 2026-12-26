<?php
namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response=$next($request);

        // The careers widget (and the application form it posts) is embedded on other websites.
        $embeddable=$request->is('careers/embed', 'careers/embed/*', 'careers/*/apply');

        $response->headers->set('X-Content-Type-Options','nosniff');
        if ($embeddable) {
            $response->headers->remove('X-Frame-Options');
        } else {
            $response->headers->set('X-Frame-Options','SAMEORIGIN');
        }
        $response->headers->set('Referrer-Policy','strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy','camera=(), microphone=(), geolocation=(self)');
        // OneDrive / Google Drive file pickers load their scripts and frames from those
        // services; their sources are only allowed once an administrator enables them.
        $pickers = \App\Support\FilePickers::cspSources();
        $extra = fn (array $sources) => $sources ? ' '.implode(' ', $sources) : '';
        $policy = "default-src 'self'; img-src 'self' data: https:; style-src 'self' 'unsafe-inline'; script-src 'self' 'unsafe-inline'".$extra($pickers['script']).';';
        if ($pickers['connect']) {
            $policy .= " connect-src 'self'".$extra($pickers['connect']).';';
        }
        if ($pickers['frame']) {
            $policy .= " frame-src 'self'".$extra($pickers['frame']).';';
        }
        // No plugins, and an injected <base> tag cannot redirect the page's links and scripts.
        $policy .= " object-src 'none'; base-uri 'self';";
        $policy .= ' frame-ancestors '.($embeddable ? '*' : "'self'").';';

        $response->headers->set('Content-Security-Policy', $policy);

        if ($request->isSecure() && app()->isProduction()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000');
        }
        $response->headers->remove('X-Powered-By');
        if (! headers_sent()) {
            header_remove('X-Powered-By');
        }

        return $response;
    }
}
