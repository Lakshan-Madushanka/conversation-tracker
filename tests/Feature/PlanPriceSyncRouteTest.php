<?php

declare(strict_types=1);

use App\Enums\CreditGrantType;
use App\Jobs\MovePlanSubscribersToCurrentPrice;
use App\Models\CreditGrant;
use App\Models\SubscriptionPlan;
use App\Models\SubscriptionPlanPrice;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Queue;

/**
 * Point a plan at a new price while keeping the old price row pending.
 */
function syncTestChangePrice(
    SubscriptionPlan $plan,
    string $oldPriceId = 'price_starter',
    string $newPriceId = 'price_starter_v2',
    int $newAmountCents = 600,
): SubscriptionPlan {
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
 * A paying subscriber on a chosen Stripe price, optionally renewing on a
 * specific day.
 */
function syncTestSubscriber(string $priceId, ?Carbon $periodEnd = null): User
{
    $user = User::factory()->create(['stripe_id' => 'cus_'.uniqid()]);

    $user->subscriptions()->create([
        'type' => 'default',
        'stripe_id' => 'sub_'.uniqid(),
        'stripe_status' => 'active',
        'stripe_price' => $priceId,
    ]);

    if ($periodEnd instanceof Carbon) {
        CreditGrant::query()->forceCreate([
            'user_id' => $user->getKey(),
            'type' => CreditGrantType::Plan,
            'credits' => '10',
            'credits_remaining' => '10',
            'credit_value' => '0.01',
            'expires_at' => $periodEnd,
        ]);
    }

    return $user;
}

it('queues a subscriber move from Retry sync even inside the seven-day edit lock', function (): void {
    Queue::fake();

    $plan = syncTestChangePrice(billingPlan('starter'));
    $subscriber = syncTestSubscriber('price_starter', Carbon::now()->addDays(3));
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->post(route('admin.plans.priceSync', $plan))
        ->assertRedirect(route('admin.plans.index'))
        ->assertSessionHas('success');

    Queue::assertPushed(MovePlanSubscribersToCurrentPrice::class, fn (MovePlanSubscribersToCurrentPrice $job): bool => $job->planId === $plan->id);

    expect($plan->refresh()->price_cents)->toBe(600)
        ->and($subscriber->subscriptions()->sole()->stripe_price)->toBe('price_starter');
});

it('re-queues a move from Retry sync while the plan is still pending', function (): void {
    Queue::fake();

    $plan = syncTestChangePrice(billingPlan('starter'));
    syncTestSubscriber('price_starter');
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->post(route('admin.plans.priceSync', $plan))
        ->assertRedirect(route('admin.plans.index'));

    Queue::assertPushed(MovePlanSubscribersToCurrentPrice::class, 1);

    expect($plan->refresh()->stripe_sync_failed_at)->toBeNull();
});

it('re-queues a failed move from Retry sync without calling Stripe in the request', function (): void {
    Queue::fake();

    $plan = syncTestChangePrice(billingPlan('starter'));
    $plan->forceFill([
        'stripe_sync_failed_at' => now()->subMinutes(5),
        'stripe_sync_error' => 'Stripe unavailable',
    ])->save();
    syncTestSubscriber('price_starter');
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->post(route('admin.plans.priceSync', $plan))
        ->assertRedirect(route('admin.plans.index'));

    Queue::assertPushed(MovePlanSubscribersToCurrentPrice::class, 1);

    expect($plan->refresh()->stripe_sync_failed_at)->not->toBeNull();
});

it('schedules only pending plans without a failure marker from the sweep command', function (): void {
    Queue::fake();

    $pending = syncTestChangePrice(billingPlan('starter'));

    $failed = syncTestChangePrice(billingPlan('plus'), 'price_plus', 'price_plus_v2', 1500);
    $failed->forceFill([
        'stripe_sync_failed_at' => now()->subMinutes(5),
        'stripe_sync_error' => 'Stripe unavailable',
    ])->save();

    $this->artisan('plans:sync-pending-prices')->assertSuccessful();

    $pushed = Queue::pushed(MovePlanSubscribersToCurrentPrice::class);

    expect($pushed)->toHaveCount(1)
        ->and($pushed->first()->planId)->toBe($pending->id);
});
