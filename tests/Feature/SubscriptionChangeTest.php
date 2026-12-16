<?php

declare(strict_types=1);

use App\Models\SubscriptionPlan;
use App\Models\SubscriptionPlanPrice;
use App\Models\User;
use App\Support\StripeBilling;
use App\Support\StripeCatalogue;
use Mockery\MockInterface;

/**
 * A learner with one active Stripe subscription on the given plan.
 *
 * @param  array<string, mixed>  $overrides
 */
function billingSubscribedUser(SubscriptionPlan $plan, array $overrides = []): User
{
    $user = User::factory()->create(['stripe_id' => 'cus_'.uniqid()]);

    $user->subscriptions()->create(array_merge([
        'type' => 'default',
        'stripe_id' => 'sub_'.uniqid(),
        'stripe_status' => 'active',
        'stripe_price' => $plan->stripePriceId(),
    ], $overrides));

    return $user->refresh();
}

it('upgrades at once with proration', function (): void {
    $user = billingSubscribedUser(billingPlan('starter'));
    $plus = billingPlan('plus');

    $this->actingAs($user);

    $this->mock(StripeBilling::class, function (MockInterface $mock) use ($user, $plus): void {
        $mock->shouldReceive('change')
            ->once()
            ->withArgs(fn (
                User $given,
                SubscriptionPlan $plan,
                bool $prorate,
            ): bool => $given->is($user) && $plan->is($plus) && $prorate);
    });

    $this->post(route('billing.plan.update'), ['plan' => 'plus'])
        ->assertRedirect(route('plans.index'))
        ->assertSessionHas('success', 'Your plan has been updated.');

    expect($user->refresh()->pending_plan)->toBeNull();
});

it('schedules a downgrade for renewal without touching Stripe yet', function (): void {
    $user = billingSubscribedUser(billingPlan('pro'));

    $this->actingAs($user);

    $this->mock(StripeBilling::class, function (MockInterface $mock): void {
        $mock->shouldNotReceive('change');
    });

    $this->post(route('billing.plan.update'), ['plan' => 'starter'])
        ->assertRedirect(route('plans.index'));

    expect($user->refresh()->pending_plan)->toBe('starter');
});

it('refuses a move to the plan the learner already holds', function (): void {
    $user = billingSubscribedUser(billingPlan('plus'));

    $this->actingAs($user);

    $this->post(route('billing.plan.update'), ['plan' => 'plus'])
        ->assertSessionHasErrors('plan');

    expect($user->refresh()->pending_plan)->toBeNull();
});

it('refuses a plan change without a subscription', function (): void {
    $user = User::factory()->create();

    $this->actingAs($user);

    $this->post(route('billing.plan.update'), ['plan' => 'plus'])
        ->assertSessionHasErrors('plan');

    expect($user->refresh()->pending_plan)->toBeNull();
});

it('refuses a plan change to an unconfigured plan', function (): void {
    unconfigureBillingPlan(billingPlan('pro'));

    $user = billingSubscribedUser(billingPlan('starter'));

    $this->actingAs($user);

    $this->post(route('billing.plan.update'), ['plan' => 'pro'])
        ->assertSessionHasErrors('plan');

    expect($user->refresh()->pending_plan)->toBeNull();
});

it('refuses a plan change to a deactivated plan', function (): void {
    billingPlan('pro')->forceFill(['is_active' => false])->save();

    $user = billingSubscribedUser(billingPlan('starter'));

    $this->actingAs($user);

    $this->post(route('billing.plan.update'), ['plan' => 'pro'])
        ->assertSessionHasErrors('plan');

    expect($user->refresh()->pending_plan)->toBeNull();
});

it('cancels at the end of the period and drops a scheduled downgrade', function (): void {
    $user = billingSubscribedUser(billingPlan('pro'));
    $user->forceFill(['pending_plan' => 'starter'])->save();

    $this->actingAs($user);

    $this->mock(StripeBilling::class, function (MockInterface $mock) use ($user): void {
        $mock->shouldReceive('cancel')->once()->with($user);
    });

    $this->post(route('billing.cancel'))
        ->assertRedirect(route('plans.index'))
        ->assertSessionHas('success', 'Your subscription will end when the current period does.');

    expect($user->refresh()->pending_plan)->toBeNull();
});

it('refuses to cancel when no subscription is active', function (): void {
    $user = User::factory()->create();

    $this->actingAs($user);

    $this->post(route('billing.cancel'))
        ->assertSessionHasErrors('subscription');
});

it('resumes a subscription that is inside its grace period', function (): void {
    $user = billingSubscribedUser(billingPlan('plus'), [
        'ends_at' => now()->addWeek(),
    ]);

    $this->actingAs($user);

    $this->mock(StripeBilling::class, function (MockInterface $mock) use ($user): void {
        $mock->shouldReceive('resume')->once()->with($user);
    });

    $this->mock(StripeCatalogue::class, function (MockInterface $mock): void {
        $mock->shouldNotReceive('moveSubscriptionToPrice');
    });

    $this->post(route('billing.resume'))
        ->assertRedirect(route('plans.index'))
        ->assertSessionHas('success', 'Your subscription will continue.');
});

it('moves a resumed subscription on a superseded price to the current price', function (): void {
    $plan = billingPlan('plus');
    SubscriptionPlanPrice::query()->create([
        'subscription_plan_id' => $plan->id,
        'stripe_price_id' => 'price_plus_v1',
        'amount_cents' => 900,
        'currency' => 'usd',
        'interval' => 'month',
    ]);
    $plan->forceFill(['stripe_price_id' => 'price_plus_v2', 'price_cents' => 1200])->save();

    $user = billingSubscribedUser($plan, [
        'stripe_price' => 'price_plus_v1',
        'ends_at' => now()->addWeek(),
    ]);

    $this->actingAs($user);

    $this->mock(StripeBilling::class, function (MockInterface $mock) use ($user): void {
        $mock->shouldReceive('resume')->once()->with($user);
    });

    $this->mock(StripeCatalogue::class, function (MockInterface $mock) use ($user): void {
        $mock->shouldReceive('moveSubscriptionToPrice')
            ->once()
            ->withArgs(fn ($subscription, string $priceId): bool => $subscription->is($user->subscription('default'))
                && $priceId === 'price_plus_v2');
    });

    $this->post(route('billing.resume'))
        ->assertRedirect(route('plans.index'))
        ->assertSessionHas('success', 'Your subscription will continue.');
});

it('refuses to resume a subscription that was not cancelled', function (): void {
    $user = billingSubscribedUser(billingPlan('plus'));

    $this->actingAs($user);

    $this->post(route('billing.resume'))
        ->assertSessionHasErrors('subscription');
});
