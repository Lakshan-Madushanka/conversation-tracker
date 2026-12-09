<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * The keys the auth limiters share.
 *
 * Keeping them in one place means the limiter and the code that clears a
 * counter after a successful sign-in cannot drift apart.
 */
final class AuthThrottleKeys
{
    public static function login(?string $email, ?string $ip): string
    {
        return Str::lower((string) $email).'|'.$ip;
    }

    public static function passwordReset(?string $token, ?string $email, ?string $ip): string
    {
        $subject = is_string($token) && $token !== ''
            ? 'reset|'.$token
            : 'request|'.Str::lower((string) $email);

        return $subject.'|'.$ip;
    }

    public static function accountOrIp(?User $user, ?string $ip): string
    {
        return $user instanceof User
            ? 'user|'.$user->getAuthIdentifier()
            : 'guest|'.$ip;
    }

    public static function social(?string $provider, ?string $ip): string
    {
        return 'social|'.(is_string($provider) ? $provider : 'unknown').'|'.$ip;
    }

    public static function twoFactor(?int $pendingUserId, ?User $user, ?string $ip): string
    {
        $subject = is_int($pendingUserId)
            ? 'pending|'.$pendingUserId
            : ($user instanceof User ? 'user|'.$user->getAuthIdentifier() : 'guest');

        return 'two-factor|'.$subject.'|'.$ip;
    }

    /**
     * A learner who proved they own the account should not carry the retries
     * that got them there into the next screen. The limiter hashes named keys,
     * so clear both the hashed and the plain form to stay honest either way.
     */
    public static function clearLogin(?string $email, ?string $ip): void
    {
        if ($email === null || $ip === null) {
            return;
        }

        $raw = self::login($email, $ip);

        RateLimiter::clear(md5('login'.$raw));
        RateLimiter::clear('login:'.$raw);
    }
}
