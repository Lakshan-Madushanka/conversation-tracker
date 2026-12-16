<?php

declare(strict_types=1);

namespace App\Actions\Admin;

use App\Models\SubscriptionPlan;
use App\Support\StripeCatalogue;

/**
 * Resolves the active monthly Stripe price for a plan before its edits are
 * saved.
 *
 * A legacy price is adopted when it is active, monthly, in the billing
 * currency and for the plan's amount. A missing, archived or incompatible
 * price is replaced with a new one on the plan's product; the old price stays
 * linked to the plan through the ledger so subscribers still resolve to it.
 */
final readonly class ResolvePlanStripePrice
{
    public function __construct(private StripeCatalogue $catalogue) {}

    /**
     * The plan passed in already carries the edited product ID and amount.
     */
    public function handle(SubscriptionPlan $plan, int $amountCents): string
    {
        $currentPriceId = $plan->stripePriceId();

        if ($currentPriceId !== null) {
            $current = $this->catalogue->findPrice($currentPriceId);

            if ($this->canAdopt($current, $amountCents)) {
                return $currentPriceId;
            }
        }

        return $this->catalogue->createPrice($plan, $amountCents, $currentPriceId);
    }

    /**
     * @param  array<string, mixed>|null  $price
     */
    private function canAdopt(?array $price, int $amountCents): bool
    {
        if ($price === null) {
            return false;
        }

        if (($price['active'] ?? false) !== true) {
            return false;
        }

        $currency = $price['currency'] ?? null;
        $billingCurrency = strtolower((string) config('billing.currency'));

        if (! is_string($currency) || strtolower($currency) !== $billingCurrency) {
            return false;
        }

        if (($price['unit_amount'] ?? null) !== $amountCents) {
            return false;
        }

        $recurring = $price['recurring'] ?? null;

        if (! is_array($recurring)) {
            return false;
        }

        $interval = $recurring['interval'] ?? null;
        $intervalCount = $recurring['interval_count'] ?? 1;

        return $interval === 'month' && $intervalCount === 1;
    }
}
