<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\SubscriptionPlan;
use App\Models\User;

/**
 * What one of this learner's credits is worth right now, in dollars.
 *
 * The plan being billed decides the value; a card-free trial is valued at the
 * Starter rate, as the spec fixes it. An account with neither falls back to
 * that rate too — nothing metered should run without a plan, a trial, or a
 * configured rate behind it.
 */
final readonly class CreditValuation
{
    public static function current(User $user): string
    {
        $plan = $user->currentPlan();

        return $plan instanceof SubscriptionPlan
            ? $plan->credit_value
            : (string) config('billing.trial.credit_value');
    }
}
