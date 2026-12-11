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

    /**
     * Whether the address sits on a domain the trial blocklist names.
     *
     * The match is exact and covers subdomains, so a signup on a listed
     * throwaway service cannot unlock the card-free trial.
     */
    public static function isDisposableDomain(?string $email): bool
    {
        $domain = strtolower((string) strrchr((string) $email, '@'));

        if ($domain === '') {
            return false;
        }

        $domain = ltrim($domain, '@');

        foreach ((array) config('billing.disposable_email_domains', []) as $listed) {
            if (! is_string($listed) || $listed === '') {
                continue;
            }

            $listed = strtolower($listed);

            if ($domain === $listed || str_ends_with($domain, '.'.$listed)) {
                return true;
            }
        }

        return false;
    }

    private static function strict(): bool
    {
        return app()->isProduction();
    }
}
