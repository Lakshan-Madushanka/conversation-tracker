<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Support\StripeBilling;
use Laravel\Cashier\Subscription;

/**
 * Applies a scheduled downgrade before the next invoice is finalised.
 *
 * The swap is done without proration because the learner already paid for the
 * higher plan until the end of the period. The pending choice is cleared only
 * after the swap succeeds, so a failed Stripe call can be retried.
 */
final readonly class ApplyPendingPlan
{
    public function __construct(
        private StripeBilling $billing,
    ) {}

    public function handle(User $user): void
    {
        $plan = $user->scheduledPlan();

        if (! $plan instanceof SubscriptionPlan) {
            // The scheduled plan was deleted since the downgrade was queued.
            if ($user->pending_plan !== null) {
                $user->forceFill(['pending_plan' => null])->save();
            }

            return;
        }

        $subscription = $user->subscription('default');

        if (! $subscription instanceof Subscription || $subscription->ended() || ! $plan->isConfigured()) {
            $user->forceFill(['pending_plan' => null])->save();

            return;
        }

        $this->billing->change($user, $plan, prorate: false);

        $user->forceFill(['pending_plan' => null])->save();
    }
}
