<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

// Adds safety headers to every page the app sends.
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        // Browsers must not guess what type a file is (stops "a text file pretending to be a script").
        $response->headers->set('X-Content-Type-Options', 'nosniff');

        // Other websites may not show our pages inside a frame (stops "clickjacking").
        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');

        // Send less information about where visitors came from.
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');

        // We never need the camera, microphone or location.
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');

        // Tell browsers to use https only (only when the page really was loaded over https).
        if ($request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000');
        }

        // The PUBLIC websites contain no scripts of their own, so we forbid ALL scripts on them.
        // Even if some dangerous text slipped through, the browser would refuse to run it.
        // (Not in local development: the Vite dev server needs scripts there.)
        if ($request->routeIs('sites.show') && ! app()->isLocal()) {
            $response->headers->set('Content-Security-Policy', implode('; ', [
                "default-src 'none'",
                "img-src 'self' data:",
                "style-src 'self' 'unsafe-inline'",
                "font-src 'self'",
                "base-uri 'none'",
                "form-action 'none'",
                "frame-ancestors 'self'",
            ]));
        }

        return $response;
    }
}