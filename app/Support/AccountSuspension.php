<?php

declare(strict_types=1);

namespace App\Support;

/**
 * The one refusal a suspended account receives after it proves it owns the
 * account.
 *
 * The message stays the same on every sign-in seam so it never reveals why the
 * account is not active or whether an address is registered to someone who
 * never passed the credential check.
 */
final class AccountSuspension
{
    public static function message(): string
    {
        $address = config('mail.from.address');

        if (is_string($address) && $address !== '' && $address !== 'hello@example.com') {
            return "This account is not active. Contact {$address}.";
        }

        return 'This account is not active. Contact support.';
    }
}
