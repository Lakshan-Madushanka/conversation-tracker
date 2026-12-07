<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Turns a stored user agent into the short label the session list and the
 * new-device notice show.
 *
 * Browser checks run before platform checks, and Edge before Chrome, because
 * Edge's agent also names Chrome; iPhone is checked before macOS, because an
 * iPhone's agent also says "like Mac OS X".
 */
final class DeviceDescription
{
    public static function fromUserAgent(?string $agent): string
    {
        $agent = trim((string) $agent);

        if ($agent === '') {
            return 'Unknown device';
        }

        $browser = self::browser($agent);
        $platform = self::platform($agent);

        if ($browser !== null && $platform !== null) {
            return $browser.' on '.$platform;
        }

        return $browser ?? $platform ?? 'Unknown device';
    }

    private static function browser(string $agent): ?string
    {
        return match (true) {
            (bool) preg_match('/Edg(?:e|A|iOS)?\//i', $agent) => 'Edge',
            (bool) preg_match('/Firefox\/|FxiOS\//i', $agent) => 'Firefox',
            (bool) preg_match('/Chrome\/|CriOS\//i', $agent) => 'Chrome',
            (bool) preg_match('/Safari\//i', $agent) => 'Safari',
            default => null,
        };
    }

    private static function platform(string $agent): ?string
    {
        return match (true) {
            (bool) preg_match('/iPhone/i', $agent) => 'iPhone',
            (bool) preg_match('/iPad/i', $agent) => 'iPad',
            (bool) preg_match('/Android/i', $agent) => 'Android',
            (bool) preg_match('/Windows/i', $agent) => 'Windows',
            (bool) preg_match('/Macintosh|Mac OS X/i', $agent) => 'macOS',
            (bool) preg_match('/Linux/i', $agent) => 'Linux',
            default => null,
        };
    }
}
