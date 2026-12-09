<?php

declare(strict_types=1);

namespace App\Enums;

use App\Models\User;

/**
 * The one status the admin account list reports.
 *
 * A pending deletion outranks suspension: the account's fate already belongs
 * to the deletion window, so the list never shows two states at once.
 */
enum AccountStatus: string
{
    case Active = 'active';

    case Suspended = 'suspended';

    case PendingDeletion = 'pending_deletion';

    public static function for(User $user): self
    {
        return match (true) {
            $user->isPendingDeletion() => self::PendingDeletion,
            $user->isSuspended() => self::Suspended,
            default => self::Active,
        };
    }

    /** The word shown on the account list. */
    public function label(): string
    {
        return match ($this) {
            self::Active => 'Active',
            self::Suspended => 'Suspended',
            self::PendingDeletion => 'Pending deletion',
        };
    }
}
