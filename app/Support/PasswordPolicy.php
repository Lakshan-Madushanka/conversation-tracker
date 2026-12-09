<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Validation\Rules\Password;

/**
 * The single place a password strength tier is decided.
 *
 * Production is the strict tier. Local and testing opt out, so the suite never
 * needs the breach list to run. The environment is read on every call rather
 * than cached, because a test may switch tiers mid-request.
 */
final class PasswordPolicy
{
    public static function rule(): Password
    {
        if (! app()->isProduction()) {
            return Password::min(8)->max(256);
        }

        return Password::min(12)
            ->max(256)
            ->mixedCase()
            ->letters()
            ->numbers()
            ->symbols()
            ->uncompromised();
    }
}
