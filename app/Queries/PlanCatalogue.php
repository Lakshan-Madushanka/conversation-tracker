<?php

declare(strict_types=1);

namespace App\Queries;

use App\Enums\CreditGrantType;
use App\Models\CreditGrant;
use App\Models\PlanFeature;
use App\Models\SubscriptionPlan;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Laravel\Cashier\Subscription;

/**
 * Everything the app needs to know about the plan catalogue.
 *
 * Premium is offered only while at least one plan is active, so the gate the
 * middleware, the trial action and the Plans page share lives here. The
 * subscriber and renewal reads back the admin guards: a plan with paying
 * members cannot be deleted, deactivated, or edited inside the seven-day
 * window before its next renewal.
 */
final readonly class PlanCatalogue
{
    /** Admin plan edits are locked this many days before a subscriber renews. */
    public const int EDIT_WINDOW_DAYS = 7;

    /** Whether Premium may be offered at all: at least one active plan. */
    public function offered(): bool
    {
        return SubscriptionPlan::query()->active()->exists();
    }

    /**
     * The plans a learner may buy, in catalogue order, features included.
     *
     * @return Collection<int, SubscriptionPlan>
     */
    public function activePlans(): Collection
    {
        return SubscriptionPlan::query()
            ->active()
            ->inCatalogueOrder()
            ->with('features')
            ->get();
    }

    /**
     * The shared benefits, in the order the admin saved them.
     *
     * @return list<string>
     */
    public function commonBenefitBodies(): array
    {
        $bodies = PlanFeature::query()
            ->common()
            ->pluck('body')
            ->map(fn (mixed $body): string => (string) $body)
            ->values()
            ->all();

        return array_values($bodies);
    }

    /** Subscriptions that are paying or trialling on this plan right now. */
    public function activeSubscriptionCount(SubscriptionPlan $plan): int
    {
        $query = $this->subscriberQuery($plan);

        return $query?->count() ?? 0;
    }

    /**
     * Whether the admin may edit this plan now: no subscribers with a known
     * period, or the soonest upcoming renewal is beyond the notice window.
     */
    public function isEditable(SubscriptionPlan $plan, ?CarbonImmutable $now = null): bool
    {
        $now ??= CarbonImmutable::now();

        $renewal = $this->earliestPeriodEnd($plan);

        return ! $renewal instanceof CarbonImmutable || $now->addDays(self::EDIT_WINDOW_DAYS)->lessThanOrEqualTo($renewal);
    }

    /**
     * The earliest moment a subscriber's current paid (or trialled) period
     * ends, or null when no subscriber has a knowable end date.
     *
     * Cashier keeps no local period columns, so the end is read from the
     * period's credit grants first and the subscription's own trial/cancel
     * dates as a fallback.
     */
    private function earliestPeriodEnd(SubscriptionPlan $plan): ?CarbonImmutable
    {
        $subscribers = $this->subscriberQuery($plan)?->get();

        if ($subscribers === null || $subscribers->isEmpty()) {
            return null;
        }

        $ends = CreditGrant::query()
            ->whereIn('user_id', $subscribers->pluck('user_id'))
            ->whereIn('type', [CreditGrantType::Plan, CreditGrantType::Trial])
            ->where('expires_at', '>', now())
            ->pluck('expires_at');

        foreach ($subscribers as $subscription) {
            foreach ([$subscription->trial_ends_at, $subscription->ends_at] as $date) {
                if ($date !== null && $date->isFuture()) {
                    $ends->add(CarbonImmutable::parse($date->toDateTimeString()));
                }
            }
        }

        $ends = $ends->filter()->sort()->values();

        return $ends->isEmpty() ? null : $ends->first();
    }

    /**
     * A subscription counts while it is active or trialling and, after a
     * cancellation, until its paid period actually ends.
     *
     * @return Builder<Subscription>|null
     */
    private function subscriberQuery(SubscriptionPlan $plan): ?Builder
    {
        $priceIds = $plan->stripePriceIds();

        if ($priceIds === []) {
            return null;
        }

        return Subscription::query()
            ->whereIn('stripe_price', $priceIds)
            ->whereIn('stripe_status', ['active', 'trialing'])
            ->where(fn ($query) => $query
                ->whereNull('ends_at')
                ->orWhere('ends_at', '>', now()));
    }
}
