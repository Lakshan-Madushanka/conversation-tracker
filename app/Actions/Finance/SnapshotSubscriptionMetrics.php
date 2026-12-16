<?php

declare(strict_types=1);

namespace App\Actions\Finance;

use App\Models\DailySubscriptionSnapshot;
use App\Models\SubscriptionPlan;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Laravel\Cashier\Subscription;

/**
 * Records one date's subscription figures: end-of-day MRR and subscriber
 * counts, and the cumulative trial counters a range difference needs.
 *
 * Re-running a date replaces its snapshot rather than appending one, so the
 * nightly aggregation stays idempotent.
 */
final readonly class SnapshotSubscriptionMetrics
{
    public function handle(CarbonImmutable $date): DailySubscriptionSnapshot
    {
        $day = $date->startOfDay();
        $asOf = $day->endOfDay();

        $active = Subscription::query()
            ->where('created_at', '<=', $asOf)
            ->whereIn('stripe_status', ['active', 'trialing'])
            ->where(fn ($query) => $query
                ->whereNull('ends_at')
                ->orWhere('ends_at', '>', $asOf))
            ->get();

        $plansByPrice = SubscriptionPlan::query()
            ->whereNotNull('stripe_price_id')
            ->get()
            ->keyBy('stripe_price_id');

        $mrr = 0;

        foreach ($active as $subscription) {
            $plan = $plansByPrice->get((string) $subscription->stripe_price);
            $mrr += $plan instanceof SubscriptionPlan ? $plan->price_cents : 0;
        }

        $trialled = fn () => User::query()
            ->where('created_at', '<=', $asOf)
            ->where(fn ($query) => $query
                ->whereNotNull('trial_used_at')
                ->orWhereNotNull('trial_ends_at'));

        $trialsStarted = $trialled()->count();

        $trialsConverted = $trialled()
            ->whereHas('subscriptions', fn ($query) => $query->where('created_at', '<=', $asOf))
            ->count();

        $onTrial = User::query()
            ->where('created_at', '<=', $asOf)
            ->where('trial_ends_at', '>', $asOf)
            ->count();

        $figures = [
            'mrr_cents' => $mrr,
            'active_subscribers' => $active->pluck('user_id')->unique()->count(),
            'on_trial' => $onTrial,
            'trials_started' => $trialsStarted,
            'trials_converted' => $trialsConverted,
        ];

        return DB::transaction(fn (): DailySubscriptionSnapshot => DailySubscriptionSnapshot::query()
            ->updateOrCreate(
                ['date' => $day],
                array_merge(['date' => $day], $figures),
            ));
    }
}
