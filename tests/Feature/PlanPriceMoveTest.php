<?php

declare(strict_types=1);

use App\Enums\AuditActorType;
use App\Enums\BillingEvent;
use App\Jobs\MovePlanSubscribersToCurrentPrice;
use App\Models\AuditLog;
use App\Models\SubscriptionPlan;
use App\Models\SubscriptionPlanPrice;
use App\Models\User;
use App\Notifications\BillingNotice;
use App\Support\StripeCatalogue;
use Illuminate\Queue\Attributes\Backoff;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Laravel\Cashier\Subscription;

/**
 * Point a plan at a new monthly price while its old ledger row stays pending.
 */
function moveTestChangePrice(SubscriptionPlan $plan, string $newPriceId = 'price_starter_v2', int $newAmountCents = 600): SubscriptionPlan
{
    SubscriptionPlanPrice::query()->create([
        'subscription_plan_id' => $plan->id,
        'stripe_price_id' => $newPriceId,
        'amount_cents' => $newAmountCents,
        'currency' => 'usd',
        'interval' => 'month',
    ]);

    $plan->forceFill([
        'stripe_price_id' => $newPriceId,
        'price_cents' => $newAmountCents,
    ])->save();

    return $plan->refresh()->load('prices');
}

/**
 * A subscription for a fresh account on a chosen price and status.
 *
 * @param  array<string, mixed>  $attributes
 */
function moveTestSubscription(string $priceId, array $attributes = []): Subscription
{
    $user = User::factory()->create(['stripe_id' => 'cus_'.uniqid()]);

    return $user->subscriptions()->create(array_merge([
        'type' => 'default',
        'stripe_id' => 'sub_'.uniqid(),
        'stripe_status' => 'active',
        'stripe_price' => $priceId,
    ], $attributes));
}

/**
 * Run the move job through the container so test gateway fakes are resolved.
 */
function moveTestRunJob(int $planId, ?MovePlanSubscribersToCurrentPrice $job = null): MovePlanSubscribersToCurrentPrice
{
    $job ??= new MovePlanSubscribersToCurrentPrice($planId);

    app()->call($job->handle(...));

    return $job;
}

/**
 * A gateway fake that records each subscriber it moves and updates the local
 * subscription row the way Cashier's real swap does.
 */
function moveTestGateway(?callable $beforeMove = null): StripeCatalogue
{
    $catalogue = Mockery::mock(StripeCatalogue::class);

    $catalogue->shouldReceive('moveSubscriptionToPrice')
        ->andReturnUsing(function (Subscription $subscription, string $priceId) use ($beforeMove): void {
            if ($beforeMove instanceof Closure) {
                $beforeMove($subscription, $priceId);
            }

            $subscription->forceFill(['stripe_price' => $priceId])->save();
        });

    return $catalogue;
}

it('moves renewing subscriptions and skips canceled, ended, incomplete and other-plan rows', function (): void {
    $plan = moveTestChangePrice(billingPlan('starter'));

    $active = moveTestSubscription('price_starter', ['stripe_status' => 'active']);
    $trialing = moveTestSubscription('price_starter', ['stripe_status' => 'trialing']);
    $pastDue = moveTestSubscription('price_starter', ['stripe_status' => 'past_due']);

    $canceling = moveTestSubscription('price_starter', [
        'stripe_status' => 'active',
        'ends_at' => now()->addDays(4),
    ]);
    $ended = moveTestSubscription('price_starter', [
        'stripe_status' => 'active',
        'ends_at' => now()->subDay(),
    ]);
    $incomplete = moveTestSubscription('price_starter', ['stripe_status' => 'incomplete']);
    $onCurrent = moveTestSubscription('price_starter_v2');
    $otherPlan = moveTestSubscription('price_plus');

    $movedIds = [];
    $catalogue = moveTestGateway(function (Subscription $subscription) use (&$movedIds): void {
        $movedIds[] = $subscription->id;
    });
    $catalogue->shouldReceive('archivePrice')->once()->with('price_starter');
    $this->app->instance(StripeCatalogue::class, $catalogue);

    moveTestRunJob($plan->id);

    expect($movedIds)->toEqualCanonicalizing([$active->id, $trialing->id, $pastDue->id])
        ->and($active->refresh()->stripe_price)->toBe('price_starter_v2')
        ->and($trialing->refresh()->stripe_price)->toBe('price_starter_v2')
        ->and($pastDue->refresh()->stripe_price)->toBe('price_starter_v2')
        ->and($canceling->refresh()->stripe_price)->toBe('price_starter')
        ->and($canceling->ends_at)->not->toBeNull()
        ->and($ended->refresh()->stripe_price)->toBe('price_starter')
        ->and($incomplete->refresh()->stripe_price)->toBe('price_starter')
        ->and($onCurrent->refresh()->stripe_price)->toBe('price_starter_v2')
        ->and($otherPlan->refresh()->stripe_price)->toBe('price_plus');
});

it('skips a subscription canceled after selection but before its swap', function (): void {
    $plan = moveTestChangePrice(billingPlan('starter'));

    $first = moveTestSubscription('price_starter');
    $canceledMeanwhile = moveTestSubscription('price_starter');

    $swapCount = 0;
    $catalogue = moveTestGateway(function () use (&$swapCount, $canceledMeanwhile): void {
        $swapCount++;

        $canceledMeanwhile->refresh()
            ->forceFill(['ends_at' => now()->addDays(2)])
            ->save();
    });
    $catalogue->shouldReceive('archivePrice')->once()->with('price_starter');
    $this->app->instance(StripeCatalogue::class, $catalogue);

    moveTestRunJob($plan->id);

    expect($swapCount)->toBe(1)
        ->and($first->refresh()->stripe_price)->toBe('price_starter_v2')
        ->and($canceledMeanwhile->refresh()->stripe_price)->toBe('price_starter')
        ->and($canceledMeanwhile->ends_at)->not->toBeNull();
});

it('retries only the failed subscriber after a partial failure', function (): void {
    $plan = moveTestChangePrice(billingPlan('starter'));

    $successful = moveTestSubscription('price_starter');
    $failed = moveTestSubscription('price_starter');

    $failedAttempts = 0;
    $movedIds = [];

    $catalogue = Mockery::mock(StripeCatalogue::class);
    $catalogue->shouldReceive('moveSubscriptionToPrice')
        ->andReturnUsing(function (Subscription $subscription, string $priceId) use ($failed, &$failedAttempts, &$movedIds): void {
            if ($subscription->id === $failed->id && $failedAttempts === 0) {
                $failedAttempts++;
                throw new RuntimeException('Stripe unavailable');
            }

            $movedIds[] = $subscription->id;
            $subscription->forceFill(['stripe_price' => $priceId])->save();
        });
    $catalogue->shouldReceive('archivePrice')->once()->with('price_starter');
    $this->app->instance(StripeCatalogue::class, $catalogue);

    expect(fn (): MovePlanSubscribersToCurrentPrice => moveTestRunJob($plan->id))
        ->toThrow(RuntimeException::class, 'failed for 1 subscriber');

    expect($successful->refresh()->stripe_price)->toBe('price_starter_v2')
        ->and($failed->refresh()->stripe_price)->toBe('price_starter')
        ->and(SubscriptionPlanPrice::query()->where('stripe_price_id', 'price_starter')->value('archived_at'))->toBeNull()
        ->and(AuditLog::query()->where('event', 'admin.plan.subscribers_moved')->count())->toBe(0);

    $plan->forceFill([
        'stripe_sync_failed_at' => now(),
        'stripe_sync_error' => 'Stripe unavailable',
    ])->save();

    $movedIds = [];

    moveTestRunJob($plan->id);

    expect($movedIds)->toBe([$failed->id])
        ->and($successful->refresh()->stripe_price)->toBe('price_starter_v2')
        ->and($failed->refresh()->stripe_price)->toBe('price_starter_v2')
        ->and(SubscriptionPlanPrice::query()->where('stripe_price_id', 'price_starter')->value('archived_at'))->not->toBeNull()
        ->and($plan->refresh()->stripe_sync_failed_at)->toBeNull()
        ->and($plan->stripe_sync_error)->toBeNull();
});

it('archives pending ledger rows and audits once no renewing subscriber remains', function (): void {
    $plan = moveTestChangePrice(billingPlan('starter'));

    $plan->forceFill([
        'stripe_sync_failed_at' => now()->subHour(),
        'stripe_sync_error' => 'Previous failure',
    ])->save();

    $catalogue = Mockery::mock(StripeCatalogue::class);
    $catalogue->shouldReceive('moveSubscriptionToPrice')->never();
    $catalogue->shouldReceive('archivePrice')->once()->with('price_starter');
    $this->app->instance(StripeCatalogue::class, $catalogue);

    moveTestRunJob($plan->id);

    $old = SubscriptionPlanPrice::query()->where('stripe_price_id', 'price_starter')->sole();
    $current = SubscriptionPlanPrice::query()->where('stripe_price_id', 'price_starter_v2')->sole();
    $audit = AuditLog::query()->where('event', 'admin.plan.subscribers_moved')->sole();

    expect($old->archived_at)->not->toBeNull()
        ->and($current->archived_at)->toBeNull()
        ->and($plan->refresh()->stripe_sync_failed_at)->toBeNull()
        ->and($plan->stripe_sync_error)->toBeNull()
        ->and($audit->actor_type)->toBe(AuditActorType::System)
        ->and($audit->subject_id)->toBe($plan->id)
        ->and($audit->properties['plan'])->toBe('starter')
        ->and($audit->properties['archived_prices'])->toBe(['price_starter']);
});

it('does not undo the local archive when archiving the Stripe price fails', function (): void {
    $plan = moveTestChangePrice(billingPlan('starter'));

    $catalogue = Mockery::mock(StripeCatalogue::class);
    $catalogue->shouldReceive('moveSubscriptionToPrice')->never();
    $catalogue->shouldReceive('archivePrice')->once()->with('price_starter')
        ->andThrow(new RuntimeException('Stripe unavailable'));
    $this->app->instance(StripeCatalogue::class, $catalogue);

    moveTestRunJob($plan->id);

    expect(SubscriptionPlanPrice::query()->where('stripe_price_id', 'price_starter')->value('archived_at'))->not->toBeNull()
        ->and(AuditLog::query()->where('event', 'admin.plan.subscribers_moved')->count())->toBe(1);
});

it('releases itself for the next batch when more than fifty subscribers remain', function (): void {
    $plan = moveTestChangePrice(billingPlan('starter'));

    $subscriptions = [];

    for ($index = 0; $index < MovePlanSubscribersToCurrentPrice::BATCH_SIZE + 1; $index++) {
        $subscriptions[] = moveTestSubscription('price_starter');
    }

    $swapCount = 0;
    $catalogue = moveTestGateway(function () use (&$swapCount): void {
        $swapCount++;
    });
    $catalogue->shouldReceive('archivePrice')->never();
    $this->app->instance(StripeCatalogue::class, $catalogue);

    $job = (new MovePlanSubscribersToCurrentPrice($plan->id))->withFakeQueueInteractions();

    moveTestRunJob($plan->id, $job);

    $movedCount = Subscription::query()
        ->where('stripe_price', 'price_starter_v2')
        ->whereIn('id', collect($subscriptions)->pluck('id'))
        ->count();
    $remainingCount = Subscription::query()
        ->where('stripe_price', 'price_starter')
        ->whereIn('id', collect($subscriptions)->pluck('id'))
        ->count();

    expect($swapCount)->toBe(MovePlanSubscribersToCurrentPrice::BATCH_SIZE)
        ->and($movedCount)->toBe(MovePlanSubscribersToCurrentPrice::BATCH_SIZE)
        ->and($remainingCount)->toBe(1)
        ->and(SubscriptionPlanPrice::query()->where('stripe_price_id', 'price_starter')->value('archived_at'))->toBeNull()
        ->and(AuditLog::query()->where('event', 'admin.plan.subscribers_moved')->count())->toBe(0);

    $job->assertReleased(0);
});

it('marks the plan failed and notifies admins when retries are exhausted', function (): void {
    Notification::fake();

    $plan = moveTestChangePrice(billingPlan('starter'));
    moveTestSubscription('price_starter');

    $admin = User::factory()->admin()->create();
    $learner = User::factory()->create();

    $job = new MovePlanSubscribersToCurrentPrice($plan->id);
    $job->failed(new RuntimeException('Stripe unavailable'));

    $plan->refresh();
    $audit = AuditLog::query()->where('event', 'admin.plan.subscribers_moved')->sole();

    expect($plan->stripe_sync_failed_at)->not->toBeNull()
        ->and($plan->stripe_sync_error)->toBe('Stripe unavailable')
        ->and($audit->actor_type)->toBe(AuditActorType::System)
        ->and($audit->properties['failed'])->toBeTrue()
        ->and($audit->properties['remaining'])->toBe(1);

    Notification::assertSentTo($admin, BillingNotice::class, fn (BillingNotice $notification): bool => $notification->event === BillingEvent::PlanPriceSyncFailed
        && $notification->planName === $plan->name
        && $notification->remainingSubscribers === 1
        && $notification->failure === 'Stripe unavailable');
    Notification::assertNotSentTo($learner, BillingNotice::class);
});

it('reaches the admin inbox when the queue cannot run', function (): void {
    Queue::fake();

    $plan = moveTestChangePrice(billingPlan('starter'));
    moveTestSubscription('price_starter');

    $admin = User::factory()->admin()->create();

    (new MovePlanSubscribersToCurrentPrice($plan->id))->failed(new RuntimeException('Stripe unavailable'));

    expect($admin->notifications()
        ->where('data->type', BillingEvent::PlanPriceSyncFailed->value)
        ->exists())->toBeTrue();
});

it('serialises per-plan and configures retries, backoff and timeout', function (): void {
    $job = new MovePlanSubscribersToCurrentPrice(42);
    $middleware = $job->middleware();
    $reflection = new ReflectionClass(MovePlanSubscribersToCurrentPrice::class);

    $tries = $reflection->getAttributes(Tries::class)[0]->newInstance();
    $backoff = $reflection->getAttributes(Backoff::class)[0]->newInstance();
    $timeout = $reflection->getAttributes(Timeout::class)[0]->newInstance();

    expect($tries->tries)->toBe(6)
        ->and($backoff->backoff)->toBe([30, 120, 300, 900, 1800])
        ->and($timeout->timeout)->toBe(60)
        ->and($middleware)->toHaveCount(1)
        ->and($middleware[0])->toBeInstanceOf(WithoutOverlapping::class)
        ->and($middleware[0]->key)->toBe('plan-price-sync:42')
        ->and($middleware[0]->releaseAfter)->toBe(30)
        ->and($middleware[0]->expiresAfter)->toBe(300);
});
