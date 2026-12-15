<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Billing\StartCheckout;
use App\Http\Requests\Billing\StartCheckoutRequest;
use App\Models\SubscriptionPlan;
use App\Models\User;
use Illuminate\Http\RedirectResponse;

/**
 * Hands the chosen plan to Stripe Checkout.
 *
 * The app never sees a card: Stripe owns the payment form and tells the app
 * through the signed webhook when the subscription exists.
 */
final class CheckoutController extends Controller
{
    public function __invoke(
        StartCheckoutRequest $request,
        StartCheckout $startCheckout,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();

        /** @var SubscriptionPlan $plan */
        $plan = SubscriptionPlan::query()
            ->where('slug', (string) $request->validated('plan'))
            ->sole();

        return $startCheckout->handle(
            $user,
            $plan,
            $request->ip(),
            route('plans.index', ['checkout' => 'success']),
            route('plans.index', ['checkout' => 'cancelled']),
        );
    }
}
