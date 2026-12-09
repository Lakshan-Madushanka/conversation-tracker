<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * The status a learner may narrow the admin account list to.
 *
 * "All" is a filter of its own rather than a status an account can hold, so a
 * stale bookmark that names an unknown status quietly lists every account.
 */
enum AccountStatusFilter: string
{
    case All = 'all';

    case Active = 'active';

    case Suspended = 'suspended';

    case PendingDeletion = 'pending_deletion';

    public static function fromQuery(?string $value): self
    {
        return self::tryFrom($value ?? '') ?? self::All;
    }

    public function label(): string
    {
        return match ($this) {
            self::All => 'All statuses',
            self::Active => 'Active',
            self::Suspended => 'Suspended',
            self::PendingDeletion => 'Pending deletion',
        };
    }
}
