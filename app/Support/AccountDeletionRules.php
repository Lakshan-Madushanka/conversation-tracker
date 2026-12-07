<?php

declare(strict_types=1);

namespace App\Support;

use Carbon\CarbonImmutable;

/**
 * The one definition of the account deletion window.
 *
 * A locked account stays restorable strictly before the purge moment; at
 * exactly seven days it is due, and the scheduled purge may remove it.
 */
final class AccountDeletionRules
{
    public const int GRACE_DAYS = 7;

    public const string CONFIRMATION_WORD = 'DELETE';

    /** The moment the deletion window ends for a request made at the given time. */
    public static function purgeAt(CarbonImmutable $requestedAt): CarbonImmutable
    {
        return $requestedAt->addDays(self::GRACE_DAYS);
    }

    /** Whether a locked account can still be restored at the given time. */
    public static function isRestorable(CarbonImmutable $requestedAt, CarbonImmutable $now): bool
    {
        return $now->lessThan(self::purgeAt($requestedAt));
    }
}
