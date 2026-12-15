<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Support\StripeBilling;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;

/**
 * Sends a learner who may hold a subscription to Stripe Checkout.
 *
 * The agreement is stored before the redirect, and only one active
 * subscription is allowed. Card data never reaches this app: Stripe Checkout
 * owns the form and returns through the webhook.
 */
final readonly class StartCheckout
{
    public function __construct(
        private AcceptAgreement $agreements,
        private StripeBilling $billing,
    ) {}

    /**
     * @throws ValidationException when checkout may not start
     */
    public function handle(
        User $user,
        SubscriptionPlan $plan,
        ?string $ipAddress,
        string $successUrl,
        string $cancelUrl,
    ): RedirectResponse {
        if (! $plan->is_active) {
            throw ValidationException::withMessages([
                'plan' => 'This plan is not available yet.',
            ]);
        }

        if (! $plan->isConfigured()) {
            throw ValidationException::withMessages([
                'plan' => 'This plan is not available yet.',
            ]);
        }

        if (! $user->hasVerifiedEmail()) {
            throw ValidationException::withMessages([
                'plan' => 'Confirm your email address before subscribing.',
            ]);
        }

        if ($user->isSuspended()) {
            throw ValidationException::withMessages([
                'plan' => 'This account cannot start a subscription.',
            ]);
        }

        if ($user->subscribed('default')) {
            throw ValidationException::withMessages([
                'plan' => 'You already have an active subscription. Change your plan instead.',
            ]);
        }

        $this->agreements->handle($user, $ipAddress);

        return $this->billing->checkout($user, $plan, $successUrl, $cancelUrl);
    }
}
