<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * v2.146.4 -- browser security headers on every response (Founder 7 Des 2026).
 *
 * HSTS only in production over HTTPS, so a local or staging copy served over
 * plain HTTP is never pinned. The CSP is deliberately narrow: it forbids
 * framing, <base> hijacking and plugins and upgrades stray http:// requests,
 * but sets no script-src, so Inertia, Vite and the payment pages keep working.
 * It only ADDS headers and never replaces one a controller already set.
 */
class SetSecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $h = $response->headers;

        if (app()->isProduction() && $request->isSecure() && ! $h->has('Strict-Transport-Security')) {
            $h->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }
        if (! $h->has('Content-Security-Policy')) {
            $h->set('Content-Security-Policy', "frame-ancestors 'self'; base-uri 'self'; object-src 'none'; upgrade-insecure-requests");
        }
        if (! $h->has('Permissions-Policy')) {
            $h->set('Permissions-Policy', 'camera=(self), microphone=(), geolocation=(self)');
        }

        return $response;
    }
}
