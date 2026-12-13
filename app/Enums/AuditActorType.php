<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Who an audit row belongs to: an account acting as a learner or as an admin,
 * the application itself (a scheduled job), or Stripe through a webhook.
 */
enum AuditActorType: string
{
    case User = 'user';

    case Admin = 'admin';

    case System = 'system';

    case Stripe = 'stripe';

    /** The word shown to an admin. */
    public function label(): string
    {
        return match ($this) {
            self::User => 'Learner',
            self::Admin => 'Admin',
            self::System => 'System',
            self::Stripe => 'Stripe',
        };
    }
}
