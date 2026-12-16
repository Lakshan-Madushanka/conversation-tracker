<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\SubscriptionPlan;
use Laravel\Cashier\Cashier;
use Laravel\Cashier\Subscription;
use RuntimeException;
use Stripe\Exception\InvalidRequestException;

/**
 * The one place the app talks to Cashier about the Stripe plan catalogue.
 *
 * Products and monthly prices are created from the admin-managed plan, and
 * subscriber price moves go through Cashier's swap with no proration so a
 * current paid period is never charged or credited. The class stays thin so a
 * test can fake it and never reach Stripe.
 */
class StripeCatalogue
{
    /** Create the Stripe product for a plan and return its ID. */
    public function createProduct(SubscriptionPlan $plan): string
    {
        $product = Cashier::stripe()->products->create([
            'name' => $plan->name,
            'description' => $plan->description ?? '',
            'metadata' => $this->planMetadata($plan),
        ], [
            'idempotency_key' => "plan-{$plan->id}-product",
        ]);

        return (string) $product->id;
    }

    /** Bring the Stripe product's name, description and metadata in line with a plan. */
    public function updateProduct(SubscriptionPlan $plan, string $productId): void
    {
        Cashier::stripe()->products->update($productId, [
            'name' => $plan->name,
            'description' => $plan->description ?? '',
            'metadata' => $this->planMetadata($plan),
        ]);
    }

    /**
     * Fetch a Stripe price, or null when Stripe says it does not exist.
     *
     * @return array<string, mixed>|null
     */
    public function findPrice(string $priceId): ?array
    {
        try {
            $price = Cashier::stripe()->prices->retrieve($priceId);
        } catch (InvalidRequestException $exception) {
            if ($exception->getStripeCode() === 'resource_missing' || $exception->getHttpStatus() === 404) {
                return null;
            }

            throw $exception;
        }

        return $price->toArray();
    }

    /**
     * Create a monthly price for a plan and return its ID.
     *
     * The idempotency key includes the previous price ID so changing a price
     * and reverting it later creates a new price instead of replaying an
     * archived one.
     */
    public function createPrice(SubscriptionPlan $plan, int $amountCents, ?string $previousPriceId = null): string
    {
        $productId = $plan->stripe_product_id;

        if ($productId === null || $productId === '') {
            throw new RuntimeException('The plan has no Stripe product configured.');
        }

        $price = Cashier::stripe()->prices->create([
            'product' => $productId,
            'unit_amount' => $amountCents,
            'currency' => (string) config('billing.currency'),
            'recurring' => ['interval' => 'month'],
            'metadata' => $this->planMetadata($plan),
        ], [
            'idempotency_key' => $this->priceIdempotencyKey($plan, $amountCents, $previousPriceId),
        ]);

        return (string) $price->id;
    }

    /** Archive a Stripe price. Archiving is irreversible in Stripe. */
    public function archivePrice(string $priceId): void
    {
        Cashier::stripe()->prices->update($priceId, ['active' => false]);
    }

    /** Archive a Stripe product. Archiving is irreversible in Stripe. */
    public function archiveProduct(string $productId): void
    {
        Cashier::stripe()->products->update($productId, ['active' => false]);
    }

    /** Move a subscription to another price without charging or crediting. */
    public function moveSubscriptionToPrice(Subscription $subscription, string $priceId): void
    {
        $subscription->swap($priceId, ['proration_behavior' => 'none']);
    }

    /**
     * @return array<string, string>
     */
    private function planMetadata(SubscriptionPlan $plan): array
    {
        return [
            'plan' => $plan->slug,
            'plan_id' => (string) $plan->id,
        ];
    }

    private function priceIdempotencyKey(
        SubscriptionPlan $plan,
        int $amountCents,
        ?string $previousPriceId,
    ): string {
        return "plan-{$plan->id}-price-{$amountCents}-".($previousPriceId ?? 'initial');
    }
}
