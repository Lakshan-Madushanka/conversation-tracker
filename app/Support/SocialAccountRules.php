<?php

declare(strict_types=1);

namespace App\Support;

/**
 * The one rule for removing a social connection.
 *
 * A learner may disconnect a provider while a password still signs them in, or
 * while another provider remains. Removing the last usable way in would lock
 * the account out, so it is refused until a password is set.
 */
final class SocialAccountRules
{
    public static function canDisconnect(bool $hasPassword, int $linkedCount): bool
    {
        return $hasPassword || $linkedCount > 1;
    }
}
