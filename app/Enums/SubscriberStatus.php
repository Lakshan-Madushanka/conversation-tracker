<?php

declare(strict_types=1);

namespace App\Enums;

use Carbon\CarbonInterface;

/**
 * Where a learner stands with Premium billing, as the subscribers directory
 * reads it.
 *
 * The status is derived, never stored: it comes from the generic trial fields
 * on the account and the state of the subscription that currently (or most
 * recently) covers it. A Stripe subscription in `trialing` counts as Active
 * because the card-free generic trial is the only trial this product shows as
 * its own state.
 */
enum SubscriberStatus: string
{
    case Trial = 'trial';

    case Active = 'active';

    case PastDue = 'past_due';

    case Grace = 'grace';

    case Ended = 'ended';

    /**
     * The status a subscription state reads as, before the generic trial is
     * considered. `endsAt` decides whether a cancelled subscription is still
     * in its paid grace period.
     */
    public static function fromState(?string $stripeStatus, ?CarbonInterface $endsAt, CarbonInterface $now): self
    {
        if ($stripeStatus === null) {
            return self::Ended;
        }

        $live = ! $endsAt instanceof CarbonInterface || $endsAt->greaterThan($now);

        return match ($stripeStatus) {
            'active', 'trialing', 'pending' => $live ? self::Active : self::Ended,
            'past_due' => $live ? self::PastDue : self::Ended,
            'canceled', 'incomplete_expired' => $endsAt instanceof CarbonInterface && $endsAt->greaterThan($now)
                ? self::Grace
                : self::Ended,
            default => self::Ended,
        };
    }

    /** The words the directory and the CSV show. */
    public function label(): string
    {
        return match ($this) {
            self::Trial => 'Trial',
            self::Active => 'Active',
            self::PastDue => 'Past due',
            self::Grace => 'Canceled (grace)',
            self::Ended => 'Ended',
        };
    }

    /** Whether this status still holds premium access right now. */
    public function isCurrent(): bool
    {
        return $this !== self::Ended;
    }
}
