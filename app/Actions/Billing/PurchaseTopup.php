<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Models\User;
use App\Queries\CreditBalance;
use App\Support\StripeBilling;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;

/**
 * Offers a credit top-up to a learner whose plan allowance is spent.
 *
 * The bought credits are only real when Stripe says the payment completed:
 * this starts the one-off Checkout session and the webhook funds the grant.
 * A learner who still holds plan or trial credits is sent back rather than
 * sold more — the top-up exists for the limit, not for convenience.
 */
final readonly class PurchaseTopup
{
    public function __construct(
        private CreditBalance $balance,
        private StripeBilling $billing,
    ) {}

    /**
     * @throws ValidationException when a top-up cannot be offered
     */
    public function handle(
        User $user,
        string $successUrl,
        string $cancelUrl,
    ): RedirectResponse {
        if (! $user->hasPremiumAccess()) {
            throw ValidationException::withMessages([
                'topup' => 'A top-up needs an active subscription or trial.',
            ]);
        }

        if (! $this->balance->planCreditsExhausted($user)) {
            throw ValidationException::withMessages([
                'topup' => 'You still have credits from your plan.',
            ]);
        }

        return $this->billing->topup($user, $successUrl, $cancelUrl);
    }
}
