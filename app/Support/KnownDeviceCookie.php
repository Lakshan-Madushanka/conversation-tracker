<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Facades\Cookie;
use Symfony\Component\HttpFoundation\Cookie as CookieValue;

/**
 * The long-lived cookie that lets the server recognise a device it has seen
 * before. The value is encrypted by the web cookie middleware, and the server
 * stores only its hash, so the cookie is the only copy of the raw token.
 */
final class KnownDeviceCookie
{
    public const string NAME = 'device_token';

    private const int MINUTES_IN_A_YEAR = 60 * 24 * 365;

    public static function make(string $token): CookieValue
    {
        return Cookie::make(
            self::NAME,
            $token,
            self::MINUTES_IN_A_YEAR,
            '/',
            null,
            (bool) config('session.secure'),
            true,
            false,
            (string) config('session.same_site', 'lax'),
        );
    }
}
