<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\SubscriptionPlan;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use RuntimeException;

/**
 * The one place the app talks to Cashier about money.
 *
 * Actions decide what may happen; this gateway performs the Stripe call. It
 * stays thin so a feature test can replace it with a fake and never reach
 * Stripe, while the rules that matter stay in the actions.
 */
class StripeBilling
{
    /** Send the learner to Stripe Checkout for the chosen plan. */
    public function checkout(
        User $user,
        SubscriptionPlan $plan,
        string $successUrl,
        string $cancelUrl,
    ): RedirectResponse {
        return $user
            ->newSubscription('default', $this->priceId($plan))
            ->checkout([
                'success_url' => $successUrl,
                'cancel_url' => $cancelUrl,
                'metadata' => ['plan' => $plan->slug],
            ])
            ->redirect();
    }

    /**
     * Send the learner to Stripe Checkout for the one-off credit top-up.
     *
     * The session metadata marks the purpose, so the completion webhook — the
     * only place the top-up is considered paid — knows which credit grant to
     * fund. Card data stays in Stripe.
     */
    public function topup(
        User $user,
        string $successUrl,
        string $cancelUrl,
    ): RedirectResponse {
        $current = $user->currentPlan();

        return $user
            ->checkoutCharge(
                (int) config('billing.topup.price_cents'),
                ($current instanceof SubscriptionPlan ? $current->name : 'Premium').' credit top-up',
                1,
                [
                    'success_url' => $successUrl,
                    'cancel_url' => $cancelUrl,
                    'metadata' => ['purpose' => 'topup'],
                ],
            )
            ->redirect();
    }

    /**
     * Move the active subscription to another price.
     *
     * An upgrade is prorated at once. A scheduled downgrade is applied at
     * renewal with no proration, because the learner already paid for the
     * higher plan until the period ends.
     */
    public function change(User $user, SubscriptionPlan $plan, bool $prorate = true): void
    {
        $user->subscription('default')?->swap(
            $this->priceId($plan),
            $prorate ? [] : ['proration_behavior' => 'none'],
        );
    }

    /** Stop the subscription at the end of the paid period. */
    public function cancel(User $user): void
    {
        $user->subscription('default')?->cancel();
    }

    /** Undo a cancellation while the paid period is still running. */
    public function resume(User $user): void
    {
        $user->subscription('default')?->resume();
    }

    private function priceId(SubscriptionPlan $plan): string
    {
        return $plan->stripePriceId()
            ?? throw new RuntimeException('The plan has no Stripe price configured.');
    }
}
