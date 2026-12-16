<?php

declare(strict_types=1);

namespace App\Actions\Admin;

use App\Models\SubscriptionPlan;
use App\Support\StripeCatalogue;

/**
 * Resolves the Stripe product for a plan before its edits are saved.
 *
 * A plan that already carries a product updates it only when its name or
 * description changed. A legacy plan without a product adopts the product of
 * its existing price when Stripe still knows that price, bringing the product
 * in line with the plan; when the price is missing it creates a new product.
 */
final readonly class SyncPlanStripeProduct
{
    public function __construct(private StripeCatalogue $catalogue) {}

    /**
     * The plan passed in already carries the edited name and description.
     */
    public function handle(SubscriptionPlan $plan, bool $detailsChanged): string
    {
        $productId = $plan->stripe_product_id;

        if ($productId !== null && $productId !== '') {
            if ($detailsChanged) {
                $this->catalogue->updateProduct($plan, $productId);
            }

            return $productId;
        }

        $legacyPriceId = $plan->stripePriceId();

        if ($legacyPriceId !== null) {
            $adopted = $this->productIdFrom($this->catalogue->findPrice($legacyPriceId));

            if ($adopted !== null) {
                if ($detailsChanged) {
                    $this->catalogue->updateProduct($plan, $adopted);
                }

                return $adopted;
            }
        }

        return $this->catalogue->createProduct($plan);
    }

    /**
     * @param  array<string, mixed>|null  $price
     */
    private function productIdFrom(?array $price): ?string
    {
        if ($price === null) {
            return null;
        }

        $product = $price['product'] ?? null;

        if (is_string($product) && $product !== '') {
            return $product;
        }

        if (is_array($product)) {
            $id = $product['id'] ?? null;

            if (is_string($id) && $id !== '') {
                return $id;
            }
        }

        return null;
    }
}
