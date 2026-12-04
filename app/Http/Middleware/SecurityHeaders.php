<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

final class SecurityHeaders
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $nonce = $this->resolveNonce();
        $request->attributes->set('csp_nonce', $nonce);
        Vite::useCspNonce($nonce);

        /** @var Response $response */
        $response = $next($request);

        $isEmbed = str_starts_with($request->path(), 'embed/');

        $frameAncestors = $isEmbed ? "'self' *" : "'self'";

        // AdSense, GA, Funding Choices CSP definition
        $csp = implode('; ', [
            "default-src 'self'",
            "script-src 'self' 'nonce-{$nonce}' 'unsafe-eval' https://pagead2.googlesyndication.com https://www.googletagmanager.com https://googleads.g.doubleclick.net https://tpc.googlesyndication.com https://adservice.google.com https://fundingchoicesmessages.google.com https://*.adtrafficquality.google",
            "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com",
            "font-src 'self' https://fonts.gstatic.com data:",
            "img-src 'self' data: blob: https://pagead2.googlesyndication.com https://googleads.g.doubleclick.net https://tpc.googlesyndication.com https://www.google-analytics.com https://i.ytimg.com https://img.youtube.com https://ep1.adtrafficquality.google https://*.adtrafficquality.google https://*.adtrafficquality.google.com https://www.google.com https://*.google.com",
            "media-src 'self' blob:",
            "connect-src 'self' data: blob: https://*.google-analytics.com https://*.analytics.google.com https://*.googletagmanager.com https://stats.g.doubleclick.net https://pagead2.googlesyndication.com https://googleads.g.doubleclick.net https://tpc.googlesyndication.com https://ep1.adtrafficquality.google.com https://*.adtrafficquality.google.com https://ep1.adtrafficquality.google https://ep2.adtrafficquality.google https://*.adtrafficquality.google https://fundingchoicesmessages.google.com https://api.exchangerate-api.com",
            "frame-src 'self' https://googleads.g.doubleclick.net https://tpc.googlesyndication.com https://pagead2.googlesyndication.com https://fundingchoicesmessages.google.com https://www.google.com https://*.google.com https://ep1.adtrafficquality.google https://ep2.adtrafficquality.google https://*.adtrafficquality.google https://*.adtrafficquality.google.com",
            "worker-src 'self' blob:",
            "frame-ancestors {$frameAncestors}",
            "base-uri 'self'",
            "form-action 'self'",
        ]);

        $response->headers->set('Content-Security-Policy', $csp);
        // Laravel is the single owner of security headers for dynamic
        // responses. The nginx vhost must NOT re-add XCTO/HSTS for proxied
        // responses (it only adds them to static assets) or every page would
        // ship duplicate headers.
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(self), geolocation=(), payment=()');
        $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains; preload');
        if (! $isEmbed) {
            $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        }

        if ($request->is('contact', 'api/*') || $response->getStatusCode() !== 200) {
            $response->headers->set('Cache-Control', 'private, no-store, no-cache, must-revalidate');
        } elseif ($request->isMethodSafe()) {
            $existingCache = (string) $response->headers->get('Cache-Control', '');
            if (! str_contains($existingCache, 'public')) {
                $response->headers->set('Cache-Control', 'public, max-age=300, s-maxage=3600, stale-while-revalidate=86400');
            }
        }

        return $response;
    }

    /**
     * Stable per deployment (not per request), so cached HTML stays
     * byte-identical. See config/site.php → csp_nonce.
     */
    private function resolveNonce(): string
    {
        $configured = trim((string) config('site.csp_nonce', ''));

        if ($configured !== '') {
            return $configured;
        }

        return substr(hash('sha256', 'csp|'.(string) config('app.key')), 0, 24);
    }
}
