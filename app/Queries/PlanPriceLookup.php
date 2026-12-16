<?php

declare(strict_types=1);

namespace App\Queries;

use App\Models\SubscriptionPlan;
use App\Models\SubscriptionPlanPrice;
use Illuminate\Support\Collection;
use Laravel\Cashier\Subscription;

/**
 * One lookup for every place that has to resolve a Stripe price to a plan.
 *
 * A plan keeps every price it has ever been sold at in the ledger, so count,
 * filter, detail, MRR and usage reads all ask this class rather than comparing
 * against the single current pointer. The SQL constant gives raw select
 * subqueries the same mapping without adding bindings.
 */
final readonly class PlanPriceLookup
{
    /**
     * A binding-free derived table mapping every current or ledger price ID
     * to its plan's slug and name.
     *
     * @var literal-string
     */
    public const string PLAN_PRICE_SQL = <<<'SQL'
        select stripe_price_id as price_id, slug, name
        from subscription_plans
        where stripe_price_id is not null and stripe_price_id <> ''
        union
        select p.stripe_price_id as price_id, sp.slug as slug, sp.name as name
        from subscription_plan_prices p
        inner join subscription_plans sp on sp.id = p.subscription_plan_id
        SQL;

    /**
     * Every Stripe price linked to a plan: its current pointer and every
     * ledger row, current or superseded.
     *
     * @return list<string>
     */
    public function priceIdsForPlan(SubscriptionPlan $plan): array
    {
        $plan->loadMissing('prices');

        return $plan->stripePriceIds();
    }

    /**
     * Every Stripe price linked to the plan named by a slug, or an empty list
     * when the slug is unknown.
     *
     * @return list<string>
     */
    public function priceIdsForSlug(string $slug): array
    {
        $plan = SubscriptionPlan::query()->where('slug', $slug)->first();

        return $plan instanceof SubscriptionPlan ? $this->priceIdsForPlan($plan) : [];
    }

    /**
     * Every known Stripe price across the whole catalogue.
     *
     * @return list<string>
     */
    public function allPriceIds(): array
    {
        $priceIds = [];

        $current = SubscriptionPlan::query()
            ->whereNotNull('stripe_price_id')
            ->where('stripe_price_id', '!=', '')
            ->pluck('stripe_price_id');

        foreach ($current as $priceId) {
            if (is_string($priceId) && $priceId !== '' && ! in_array($priceId, $priceIds, true)) {
                $priceIds[] = $priceId;
            }
        }

        $ledger = SubscriptionPlanPrice::query()->pluck('stripe_price_id');

        foreach ($ledger as $priceId) {
            if (is_string($priceId) && $priceId !== '' && ! in_array($priceId, $priceIds, true)) {
                $priceIds[] = $priceId;
            }
        }

        return $priceIds;
    }

    /**
     * Every plan keyed by each Stripe price it has ever been sold at.
     *
     * @return Collection<string, SubscriptionPlan>
     */
    public function plansByPrice(): Collection
    {
        /** @var Collection<string, SubscriptionPlan> $plans */
        $plans = new Collection;

        foreach (SubscriptionPlan::query()->inCatalogueOrder()->with('prices')->get() as $plan) {
            foreach ($plan->stripePriceIds() as $priceId) {
                $plans->put($priceId, $plan);
            }
        }

        return $plans;
    }

    /**
     * Every known price's monthly amount in cents, using the ledger row's
     * amount and falling back to the pointer's plan price for legacy rows.
     *
     * @return array<string, int>
     */
    public function amountsByPrice(): array
    {
        $amounts = [];

        foreach (SubscriptionPlan::query()->with('prices')->get() as $plan) {
            foreach ($plan->prices as $price) {
                $amounts[$price->stripe_price_id] = $price->amount_cents;
            }

            $current = $plan->stripePriceId();

            if ($current !== null && ! array_key_exists($current, $amounts)) {
                $amounts[$current] = $plan->price_cents;
            }
        }

        return $amounts;
    }

    /**
     * Monthly recurring revenue in cents: each subscription is valued at the
     * amount of the price it is currently on.
     *
     * @param  iterable<Subscription>  $subscriptions
     */
    public function mrrCents(iterable $subscriptions): int
    {
        $amounts = $this->amountsByPrice();
        $mrr = 0;

        foreach ($subscriptions as $subscription) {
            $priceId = $subscription->stripe_price;

            if (is_string($priceId) && $priceId !== '') {
                $mrr += $amounts[$priceId] ?? 0;
            }
        }

        return $mrr;
    }
}
