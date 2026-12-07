<?php

declare(strict_types=1);

namespace App\Support;

/**
 * The public id a session row is named by outside the server.
 *
 * The raw database session id never reaches the browser; a short hash of it
 * identifies the row for listing and revocation and cannot be turned back
 * into the session itself.
 */
final class SessionToken
{
    public static function publicId(string $sessionId): string
    {
        return hash('sha256', $sessionId);
    }
}
