<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Validation\Rules\Email;

/**
 * The single place an email validity tier is decided.
 *
 * Production is the strict tier: the address must be RFC shaped, must not
 * spoof another address with lookalike characters, and, when the address is
 * being created or changed, must sit on a domain that can receive mail.
 *
 * Looking an existing account up performs no DNS query, so a valid address on
 * an unreachable domain still signs in. That keeps a mail outage from locking
 * every learner out.
 */
final class EmailPolicy
{
    /** An address the learner is taking ownership of. */
    public static function owned(): Email
    {
        if (! self::strict()) {
            return new Email;
        }

        return (new Email)
            ->rfcCompliant()
            ->preventSpoofing()
            ->validateMxRecord();
    }

    /** An address that is only used to find an existing account. */
    public static function lookup(): Email
    {
        if (! self::strict()) {
            return new Email;
        }

        return (new Email)
            ->rfcCompliant()
            ->preventSpoofing();
    }

    private static function strict(): bool
    {
        return app()->isProduction();
    }
}
