<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Models\User;
use App\Support\StripeBilling;
use Illuminate\Validation\ValidationException;
use Laravel\Cashier\Subscription;

/**
 * Cancels at the end of the paid period, with no refund.
 *
 * Access continues until Stripe reports the subscription ended, which is what
 * Cashier's grace period already expresses. Any scheduled downgrade is dropped
 * because there is no renewal to apply it to.
 */
final readonly class CancelSubscription
{
    public function __construct(
        private StripeBilling $billing,
    ) {}

    /**
     * @throws ValidationException when there is nothing to cancel
     */
    public function handle(User $user): void
    {
        $subscription = $user->subscription('default');

        if (! $subscription instanceof Subscription || $subscription->ended()) {
            throw ValidationException::withMessages([
                'subscription' => 'There is no active subscription to cancel.',
            ]);
        }

        $this->billing->cancel($user);

        $user->forceFill(['pending_plan' => null])->save();
    }
}
