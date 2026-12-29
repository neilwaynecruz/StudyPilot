<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $nonce = Vite::useCspNonce();
        /** @var Response $response */
        $response = $next($request);

        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');

        $csp = "default-src 'self'; script-src 'self' 'nonce-{$nonce}'; worker-src 'self' blob:; style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; font-src 'self' https://fonts.gstatic.com data:; img-src 'self' data: blob:; connect-src 'self' https://*.ingest.sentry.io https://*.ingest.us.sentry.io; object-src 'none'; frame-ancestors 'self'; base-uri 'self'; form-action 'self'";

        // Enforce CSP everywhere (including production & tests) except local Vite HMR dev mode (browsers reject IPv6 [::1] in CSP host-source)
        $isViteHotDev = app()->environment('local') && is_file(public_path('hot'));
        $response->headers->set(
            $isViteHotDev ? 'Content-Security-Policy-Report-Only' : 'Content-Security-Policy',
            $csp
        );

        if ($request->is('api/*')) {
            $response->headers->set('Cache-Control', 'private, no-store');
        }

        if ($request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        return $response;
    }
}
