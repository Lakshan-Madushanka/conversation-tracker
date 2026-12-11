<?php

declare(strict_types=1);

use App\Enums\Plan;
use App\Models\User;
use App\Support\StripeBilling;
use Mockery\MockInterface;

beforeEach(function (): void {
    config([
        'billing.plans.starter.stripe_price_id' => 'price_starter',
        'billing.plans.plus.stripe_price_id' => 'price_plus',
        'billing.plans.pro.stripe_price_id' => 'price_pro',
    ]);
});

/**
 * A learner with one active Stripe subscription on the given plan.
 *
 * @param  array<string, mixed>  $overrides
 */
function billingSubscribedUser(Plan $plan, array $overrides = []): User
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
    $user = billingSubscribedUser(Plan::Starter);

    $this->actingAs($user);

    $this->mock(StripeBilling::class, function (MockInterface $mock) use ($user): void {
        $mock->shouldReceive('change')
            ->once()
            ->with($user, Plan::Plus, true);
    });

    $this->post(route('billing.plan.update'), ['plan' => 'plus'])
        ->assertRedirect(route('plans.index'))
        ->assertSessionHas('success', 'Your plan has been updated.');

    expect($user->refresh()->pending_plan)->toBeNull();
});

it('schedules a downgrade for renewal without touching Stripe yet', function (): void {
    $user = billingSubscribedUser(Plan::Pro);

    $this->actingAs($user);

    $this->mock(StripeBilling::class, function (MockInterface $mock): void {
        $mock->shouldNotReceive('change');
    });

    $this->post(route('billing.plan.update'), ['plan' => 'starter'])
        ->assertRedirect(route('plans.index'));

    expect($user->refresh()->pending_plan)->toBe(Plan::Starter);
});

it('refuses a move to the plan the learner already holds', function (): void {
    $user = billingSubscribedUser(Plan::Plus);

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
    config(['billing.plans.pro.stripe_price_id' => null]);

    $user = billingSubscribedUser(Plan::Starter);

    $this->actingAs($user);

    $this->post(route('billing.plan.update'), ['plan' => 'pro'])
        ->assertSessionHasErrors('plan');

    expect($user->refresh()->pending_plan)->toBeNull();
});

it('cancels at the end of the period and drops a scheduled downgrade', function (): void {
    $user = billingSubscribedUser(Plan::Pro);
    $user->forceFill(['pending_plan' => Plan::Starter])->save();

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
    $user = billingSubscribedUser(Plan::Plus, [
        'ends_at' => now()->addWeek(),
    ]);

    $this->actingAs($user);

    $this->mock(StripeBilling::class, function (MockInterface $mock) use ($user): void {
        $mock->shouldReceive('resume')->once()->with($user);
    });

    $this->post(route('billing.resume'))
        ->assertRedirect(route('plans.index'))
        ->assertSessionHas('success', 'Your subscription will continue.');
});

it('refuses to resume a subscription that was not cancelled', function (): void {
    $user = billingSubscribedUser(Plan::Plus);

    $this->actingAs($user);

    $this->post(route('billing.resume'))
        ->assertSessionHasErrors('subscription');
});
