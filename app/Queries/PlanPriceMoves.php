<?php

declare(strict_types=1);

namespace App\Queries;

use App\Models\SubscriptionPlan;
use Illuminate\Database\Eloquent\Collection;
use Laravel\Cashier\Subscription;

/**
 * Finds the renewing subscriptions still riding a plan's superseded prices.
 *
 * Only a subscription that will renew on its own is a mover: incomplete rows
 * are guarded against swaps by Cashier, and a subscription canceled at period
 * end must keep its cancellation rather than have its ends_at cleared by a
 * swap. The move job re-reads every selected row before swapping so a
 * cancellation that arrives in the meantime is still respected.
 */
final readonly class PlanPriceMoves
{
    /** Subscription statuses that will renew without an admin stepping in. */
    public const array RENEWING_STATUSES = ['active', 'trialing', 'past_due'];

    /**
     * The next bounded batch of renewing subscriptions on superseded prices.
     *
     * @return Collection<int, Subscription>
     */
    public function renewingSubscriptions(SubscriptionPlan $plan, int $limit = 50): Collection
    {
        $priceIds = $this->pendingPriceIds($plan);

        if ($priceIds === []) {
            return new Collection;
        }

        return Subscription::query()
            ->whereIn('stripe_price', $priceIds)
            ->whereIn('stripe_status', self::RENEWING_STATUSES)
            ->whereNull('ends_at')
            ->orderBy('id')
            ->limit($limit)
            ->get();
    }

    /** How many renewing subscriptions still sit on a superseded price. */
    public function pendingCount(SubscriptionPlan $plan): int
    {
        $priceIds = $this->pendingPriceIds($plan);

        if ($priceIds === []) {
            return 0;
        }

        return Subscription::query()
            ->whereIn('stripe_price', $priceIds)
            ->whereIn('stripe_status', self::RENEWING_STATUSES)
            ->whereNull('ends_at')
            ->count();
    }

    /**
     * @return list<string>
     */
    private function pendingPriceIds(SubscriptionPlan $plan): array
    {
        $plan->loadMissing('prices');

        return $plan->pendingPriceIds();
    }
}
