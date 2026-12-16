<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Jobs\MovePlanSubscribersToCurrentPrice;
use App\Models\SubscriptionPlan;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;

/**
 * Re-queues price moves that still have subscribers on a superseded price but
 * no failure marker, recovering lost dispatches and queue outages. Plans in a
 * failed state wait for an admin's manual Retry sync instead of looping.
 */
#[Description('Queue pending plan price syncs for plans with subscribers on old prices.')]
#[Signature('plans:sync-pending-prices')]
final class SyncPendingPlanPricesCommand extends Command
{
    public function handle(): int
    {
        $plans = SubscriptionPlan::query()
            ->whereNotNull('stripe_price_id')
            ->where('stripe_price_id', '!=', '')
            ->whereNull('stripe_sync_failed_at')
            ->whereHas('prices', function (Builder $query): void {
                $query->whereNull('archived_at')
                    ->whereColumn('stripe_price_id', '!=', 'subscription_plans.stripe_price_id');
            })
            ->get(['id', 'name']);

        foreach ($plans as $plan) {
            MovePlanSubscribersToCurrentPrice::dispatch($plan->id);
        }

        return self::SUCCESS;
    }
}
