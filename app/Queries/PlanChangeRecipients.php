<?php

declare(strict_types=1);

namespace App\Queries;

use App\Models\SubscriptionPlan;
use App\Models\SubscriptionPlanPrice;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Laravel\Cashier\Subscription;

/**
 * The accounts a plan edit has to disclose to.
 *
 * Only an account that will renew on the changed plan is told: one whose live
 * subscription sits on any price the plan has used, current or superseded, and
 * one whose scheduled downgrade lands here at renewal. An account that is
 * already heading for its end, stuck incomplete, or on the card-free trial has
 * no renewal of this plan coming, so a notice would describe a charge that
 * never arrives.
 */
final readonly class PlanChangeRecipients
{
    /**
     * @return Collection<int, User>
     */
    public function for(SubscriptionPlan $plan): Collection
    {
        $renewingIds = $this->renewingSubscriberIds($plan);
        $downgradeIds = $this->scheduledDowngradeIds($plan);

        $userIds = array_values(array_unique([...$renewingIds, ...$downgradeIds]));

        if ($userIds === []) {
            return new Collection;
        }

        return User::query()->whereKey($userIds)->with('subscriptions')->get();
    }

    /**
     * Accounts whose next payment renews on this plan.
     *
     * @return list<int>
     */
    private function renewingSubscriberIds(SubscriptionPlan $plan): array
    {
        $priceIds = $this->priceIds($plan);

        if ($priceIds === []) {
            return [];
        }

        return array_values(Subscription::query()
            ->whereIn('stripe_price', $priceIds)
            ->whereIn('stripe_status', PlanPriceMoves::RENEWING_STATUSES)
            ->whereNull('ends_at')
            ->pluck('user_id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all());
    }

    /**
     * Accounts that will move to this plan at their next renewal.
     *
     * @return list<int>
     */
    private function scheduledDowngradeIds(SubscriptionPlan $plan): array
    {
        return array_values(User::query()
            ->where('pending_plan', $plan->slug)
            ->whereHas('subscriptions', fn ($query) => $query
                ->whereIn('stripe_status', PlanPriceMoves::RENEWING_STATUSES)
                ->whereNull('ends_at'))
            ->pluck('id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all());
    }

    /**
     * Every price that has belonged to this plan, read fresh because the edit
     * has already written the new pointer and ledger row.
     *
     * @return list<string>
     */
    private function priceIds(SubscriptionPlan $plan): array
    {
        $priceIds = SubscriptionPlanPrice::query()
            ->where('subscription_plan_id', $plan->getKey())
            ->pluck('stripe_price_id')
            ->all();

        $current = $plan->stripePriceId();

        if ($current !== null) {
            $priceIds[] = $current;
        }

        return array_values(array_unique(array_filter(
            array_map(static fn (mixed $priceId): ?string => is_string($priceId) && $priceId !== '' ? $priceId : null, $priceIds),
        )));
    }
}
