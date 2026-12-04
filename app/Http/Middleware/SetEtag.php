<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Adds a strong ETag to cacheable HTML and turns a matching
 * `If-None-Match` request into a bodyless 304.
 *
 * This only works because `SecurityHeaders` now uses a per-deploy CSP nonce:
 * with a per-request nonce the HTML body changed on every request, so an ETag
 * (or an edge cache) would never match.
 *
 * Runs outside `SecurityHeaders` so the 304 is produced after the security
 * and cache headers have been attached.
 */
final class SetEtag
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        /** @var Response $response */
        $response = $next($request);

        if (! in_array($request->getMethod(), ['GET', 'HEAD'], true)) {
            return $response;
        }

        if ($response->getStatusCode() !== 200) {
            return $response;
        }

        $cacheControl = strtolower((string) $response->headers->get('Cache-Control', ''));

        if (str_contains($cacheControl, 'no-store') || str_contains($cacheControl, 'private')) {
            return $response;
        }

        // Session-bearing responses must never be revalidated by a shared cache.
        if ($response->headers->has('Set-Cookie')) {
            return $response;
        }

        $contentType = strtolower((string) $response->headers->get('Content-Type', ''));

        if (! str_contains($contentType, 'text/html')) {
            return $response;
        }

        $content = $response->getContent();

        if (! is_string($content) || $content === '') {
            return $response;
        }

        $etag = '"'.md5($content).'"';
        $response->headers->set('ETag', $etag);

        $ifNoneMatch = $request->headers->get('If-None-Match');

        if (is_string($ifNoneMatch) && $this->matches($ifNoneMatch, $etag)) {
            $response->setNotModified();
        }

        return $response;
    }

    private function matches(string $header, string $etag): bool
    {
        foreach (explode(',', $header) as $candidate) {
            $candidate = trim($candidate);

            if ($candidate === '*') {
                return true;
            }

            if (str_starts_with($candidate, 'W/')) {
                $candidate = substr($candidate, 2);
            }

            if ($candidate === $etag) {
                return true;
            }
        }

        return false;
    }
}
