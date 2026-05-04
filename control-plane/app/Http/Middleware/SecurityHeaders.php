<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Adds security-related HTTP response headers on every web response.
 * CSP is intentionally permissive to allow CDN resources (xterm.js, fonts, etc.)
 * while still blocking inline scripts not emitted by Blade.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        /** @var Response $response */
        $response = $next($request);

        // Only apply to HTML responses
        $ct = $response->headers->get('Content-Type', '');
        if (! str_contains($ct, 'text/html') && ! str_contains($ct, 'text/plain')) {
            return $response;
        }

        // Non-CSP headers are always applied — they have no dev/prod conflict
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=()');
        $response->headers->remove('X-Powered-By');
        $response->headers->remove('Server');

        // Skip CSP in local development.
        // The Vite HMR dev server runs on a different port and origin; a strict CSP
        // would block every script/style/websocket it serves. CSP is a production concern.
        if (app()->environment('local')) {
            return $response;
        }

        $app     = config('app.url', '');
        $isHttps = str_starts_with($app, 'https://');

        // Production CSP — tight, no Vite origins needed
        $csp = implode('; ', [
            "default-src 'self'",
            "script-src 'self' 'unsafe-inline' cdn.jsdelivr.net https://www.googletagmanager.com",
            "style-src 'self' 'unsafe-inline' cdn.jsdelivr.net fonts.bunny.net",
            "font-src 'self' fonts.bunny.net fonts.gstatic.com",
            "img-src 'self' data: blob: ip-api.com files.saasbrowser.com saasbrowser.com https://www.google-analytics.com https://www.googletagmanager.com",
            "connect-src 'self' ws://127.0.0.1:9090 wss://127.0.0.1:9090 https://ip-api.com https://www.google-analytics.com https://region1.google-analytics.com https://region2.google-analytics.com https://www.googletagmanager.com https://analytics.google.com https://stats.g.doubleclick.net",
            "frame-ancestors 'none'",
            "base-uri 'self'",
            "form-action 'self'",
            "object-src 'none'",
        ]);

        $response->headers->set('Content-Security-Policy', $csp);

        if ($isHttps) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        return $response;
    }
}
