<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The security headers every web response carries.
 *
 * The policy is deliberately narrow: it locks down the base tag, form targets
 * and framing without touching script or style sources, which Inertia and Vite
 * manage themselves. Microphone access stays allowed because recording is a
 * core part of the product.
 */
final class AddSecurityHeaders
{
    private const string PERMISSIONS_POLICY = 'camera=(), geolocation=(), microphone=(self)';

    private const string CONTENT_SECURITY_POLICY = "base-uri 'self'; form-action 'self'; frame-ancestors 'none'";

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        self::apply($request, $response);

        return $response;
    }

    /**
     * Put the policy on a response.
     *
     * A response rendered for an exception never comes back up the middleware
     * stack, so the exception pipeline calls this for those as well.
     */
    public static function apply(Request $request, Response $response): void
    {
        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy', self::PERMISSIONS_POLICY);
        $response->headers->set('Content-Security-Policy', self::CONTENT_SECURITY_POLICY);

        // A signed-in page is private, so it is never indexed or followed.
        if ($request->user() !== null) {
            $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        }
    }
}
