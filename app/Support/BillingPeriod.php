<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\CreditGrantType;
use App\Models\CreditGrant;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * The billing period a learner is currently in.
 *
 * Cashier keeps no local period columns, so the live plan or trial credit grant
 * holds the renewal date the app works from: invoice credits, top-ups and
 * adjustments all expire with it.
 */
final class BillingPeriod
{
    /** The moment the learner's current allowance expires, or null when none does. */
    public static function endsAt(User $user): ?CarbonImmutable
    {
        $allowanceEnd = CreditGrant::query()
            ->ownedBy($user->getKey())
            ->spendable()
            ->where(fn ($query) => $query
                ->where('type', CreditGrantType::Trial)
                ->orWhere('type', CreditGrantType::Plan))
            ->max('expires_at');

        return is_string($allowanceEnd) ? CarbonImmutable::parse($allowanceEnd) : null;
    }
}
