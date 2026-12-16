<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Actions\Audit\RecordAudit;
use App\Enums\AuditAction;
use App\Enums\AuditActorType;
use App\Enums\BillingEvent;
use App\Enums\UserRole;
use App\Models\SubscriptionPlan;
use App\Models\SubscriptionPlanPrice;
use App\Models\User;
use App\Notifications\BillingNotice;
use App\Queries\PlanPriceMoves;
use App\Support\StripeCatalogue;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Backoff;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Laravel\Cashier\Subscription;
use RuntimeException;
use Throwable;

/**
 * Moves renewing subscribers off a plan's superseded prices to its current one.
 *
 * The job only stores the plan id and re-reads the plan on every run, so a
 * newer price change arrives on the next retry or batch. Each subscriber is
 * re-read immediately before its no-proration swap, failures are collected so
 * the rest of the batch still proceeds, and the job throws at the end so the
 * queue retries only the subscribers that failed. Once no renewing subscriber
 * remains on any pending old price, the local ledger rows are archived and the
 * old Stripe prices are archived best-effort after commit.
 */
#[Backoff([30, 120, 300, 900, 1800])]
#[Timeout(60)]
#[Tries(6)]
final class MovePlanSubscribersToCurrentPrice implements ShouldQueue
{
    use Queueable;

    /** Swap attempts handled by one run before releasing for the next batch. */
    public const int BATCH_SIZE = 50;

    public function __construct(public readonly int $planId) {}

    /**
     * Serialise runs per plan so overlapping dispatches wait their turn instead
     * of racing over the same subscribers.
     *
     * @return list<object>
     */
    public function middleware(): array
    {
        return [
            (new WithoutOverlapping("plan-price-sync:{$this->planId}"))
                ->releaseAfter(30)
                ->expireAfter(300),
        ];
    }

    public function handle(
        PlanPriceMoves $moves,
        StripeCatalogue $catalogue,
        RecordAudit $recordAudit,
    ): void {
        $plan = $this->freshPlan();

        if (! $plan instanceof SubscriptionPlan) {
            return;
        }

        if ($plan->pendingPriceIds() === []) {
            $this->clearFailureIfSet($plan);

            return;
        }

        $currentPriceId = $plan->stripePriceId();

        if ($currentPriceId === null) {
            return;
        }

        $pendingPriceIds = $plan->pendingPriceIds();
        $subscriptions = $moves->renewingSubscriptions($plan, self::BATCH_SIZE);
        $failures = [];
        $moved = 0;

        foreach ($subscriptions as $subscription) {
            $fresh = Subscription::query()->find($subscription->getKey());

            if (! $fresh instanceof Subscription || ! $this->stillNeedsMove($fresh, $pendingPriceIds)) {
                continue;
            }

            try {
                $catalogue->moveSubscriptionToPrice($fresh, $currentPriceId);
                $moved++;
            } catch (Throwable $exception) {
                $failures[$fresh->getKey()] = $exception->getMessage();
            }
        }

        if ($failures !== []) {
            throw new RuntimeException(
                'Moving subscribers to the current plan price failed for '
                .count($failures).' subscriber(s): '.implode('; ', $failures),
            );
        }

        $plan = $this->freshPlan();

        if (! $plan instanceof SubscriptionPlan) {
            return;
        }

        $pendingPriceIds = $plan->pendingPriceIds();

        if ($pendingPriceIds === []) {
            $this->clearFailureIfSet($plan);

            return;
        }

        if ($moves->pendingCount($plan) > 0) {
            $this->release(0);

            return;
        }

        $this->complete($plan, $pendingPriceIds, $moved, $catalogue, $recordAudit);
    }

    public function failed(Throwable $exception): void
    {
        $plan = $this->freshPlan();

        if (! $plan instanceof SubscriptionPlan) {
            return;
        }

        $remaining = app(PlanPriceMoves::class)->pendingCount($plan);
        $old = [
            'stripe_sync_failed_at' => $plan->stripe_sync_failed_at?->toDateTimeString(),
            'stripe_sync_error' => $plan->stripe_sync_error,
        ];
        $new = [
            'stripe_sync_failed_at' => now()->toDateTimeString(),
            'stripe_sync_error' => $exception->getMessage(),
        ];

        $plan->forceFill($new)->save();

        app(RecordAudit::class)->handle(
            actorType: AuditActorType::System,
            action: AuditAction::AdminPlanSubscribersMoved,
            subject: $plan,
            oldValues: $old,
            newValues: $new,
            properties: [
                'plan' => $plan->slug,
                'failed' => true,
                'remaining' => $remaining,
            ],
        );

        $notice = new BillingNotice(
            event: BillingEvent::PlanPriceSyncFailed,
            planName: $plan->name,
            planId: (int) $plan->getKey(),
            remainingSubscribers: $remaining,
            failure: $exception->getMessage(),
        );

        // The queue is the suspect when retries run out, so the alert telling an
        // admin about it cannot be left to depend on the queue delivering it.
        User::query()
            ->where('role', UserRole::Admin->value)
            ->get()
            ->each(function (User $admin) use ($notice): void {
                Notification::sendNow($admin, $notice);
            });
    }

    private function freshPlan(): ?SubscriptionPlan
    {
        return SubscriptionPlan::query()
            ->with('prices')
            ->find($this->planId);
    }

    /**
     * @param  list<string>  $pendingPriceIds
     */
    private function stillNeedsMove(Subscription $subscription, array $pendingPriceIds): bool
    {
        return in_array($subscription->stripe_price, $pendingPriceIds, true)
            && in_array($subscription->stripe_status, PlanPriceMoves::RENEWING_STATUSES, true)
            && $subscription->ends_at === null;
    }

    private function clearFailureIfSet(SubscriptionPlan $plan): void
    {
        if ($plan->stripe_sync_failed_at === null && $plan->stripe_sync_error === null) {
            return;
        }

        $plan->forceFill([
            'stripe_sync_failed_at' => null,
            'stripe_sync_error' => null,
        ])->save();
    }

    /**
     * @param  list<string>  $pendingPriceIds
     */
    private function complete(
        SubscriptionPlan $plan,
        array $pendingPriceIds,
        int $moved,
        StripeCatalogue $catalogue,
        RecordAudit $recordAudit,
    ): void {
        $old = [
            'stripe_sync_failed_at' => $plan->stripe_sync_failed_at?->toDateTimeString(),
            'stripe_sync_error' => $plan->stripe_sync_error,
        ];

        DB::transaction(function () use ($plan, $pendingPriceIds, $moved, $recordAudit, $old): void {
            SubscriptionPlanPrice::query()
                ->where('subscription_plan_id', $plan->id)
                ->whereIn('stripe_price_id', $pendingPriceIds)
                ->whereNull('archived_at')
                ->update(['archived_at' => now()]);

            $new = [
                'stripe_sync_failed_at' => null,
                'stripe_sync_error' => null,
            ];

            $plan->forceFill($new)->save();

            $recordAudit->handle(
                actorType: AuditActorType::System,
                action: AuditAction::AdminPlanSubscribersMoved,
                subject: $plan,
                oldValues: $old,
                newValues: [
                    ...$new,
                    'archived_prices' => $pendingPriceIds,
                    'moved' => $moved,
                ],
                properties: [
                    'plan' => $plan->slug,
                    'moved' => $moved,
                    'archived_prices' => $pendingPriceIds,
                ],
            );
        });

        foreach ($pendingPriceIds as $priceId) {
            try {
                $catalogue->archivePrice($priceId);
            } catch (Throwable $exception) {
                report($exception);
            }
        }
    }
}
