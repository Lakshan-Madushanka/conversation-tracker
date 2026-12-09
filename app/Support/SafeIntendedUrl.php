<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Http\Request;

/**
 * The one place a remembered return address is trusted.
 *
 * Laravel stores the address a guest asked for before being sent to sign in.
 * That value is attacker-controlled, so it may only ever point back into this
 * application: a relative path, or a same-origin absolute URL whose path is
 * taken and its scheme and host discarded. Everything else is refused.
 */
final class SafeIntendedUrl
{
    /**
     * Take the remembered address out of the session and return a safe path,
     * or null when there is none. A refused address is still removed, so it
     * cannot be tried again on the next request.
     */
    public static function pull(Request $request): ?string
    {
        $intended = $request->session()->pull('url.intended');

        if (! is_string($intended)) {
            return null;
        }

        return self::resolve($request, $intended);
    }

    /** Turn a stored address into an internal path, or refuse it. */
    public static function resolve(Request $request, string $url): ?string
    {
        $url = trim($url);

        // Header and parser tricks never belong in a return address.
        if (
            $url === ''
            || str_contains($url, "\r")
            || str_contains($url, "\n")
            || str_contains($url, "\0")
        ) {
            return null;
        }

        // Protocol-relative and backslash-relative addresses point at another
        // host even though they look like paths.
        if (str_starts_with($url, '//') || str_starts_with($url, '/\\')) {
            return null;
        }

        $parts = parse_url($url);

        if ($parts === false) {
            return null;
        }

        $scheme = isset($parts['scheme']) ? strtolower($parts['scheme']) : null;
        $host = $parts['host'] ?? null;
        $path = $parts['path'] ?? null;

        if ($host !== null) {
            if (! in_array($scheme, ['http', 'https'], true)) {
                return null;
            }

            if (! hash_equals($request->getHost(), $host)) {
                return null;
            }
        } elseif ($scheme !== null) {
            // A scheme with no host is not a web address we can return to.
            return null;
        }

        if (
            ! is_string($path)
            || ! str_starts_with($path, '/')
            || str_starts_with($path, '//')
        ) {
            return null;
        }

        // The query and fragment ride along, because they are part of the
        // learner's own address and cannot change the host.
        $query = $parts['query'] ?? null;
        $fragment = $parts['fragment'] ?? null;

        if (is_string($query) && $query !== '') {
            $path .= '?'.$query;
        }

        if (is_string($fragment) && $fragment !== '') {
            $path .= '#'.$fragment;
        }

        return $path;
    }
}
